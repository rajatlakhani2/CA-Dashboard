<?php

namespace App\Http\Controllers;

use App\Exports\LicArrayExport;
use App\Models\LicPolicyholder;
use App\Models\MfBill;
use App\Models\MfClient;
use App\Models\MfClientMerge;
use App\Models\MfTrailLine;
use App\Services\Lic\LicImporter;
use App\Services\Mf\MfControls;
use App\Services\Mf\MfMerge;
use App\Services\Mf\MfPrudentImporter;
use App\Services\Mf\MfReports;
use App\Services\Mf\MfSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class MfController extends Controller
{
    public function index()
    {
        $months = MfReports::months();
        $years = MfReports::years();
        $latest = $months->last();
        $grid = MfReports::clientGrid('year');

        return view('mf.index', [
            'months' => $months, 'years' => $years, 'latest' => $latest,
            'top' => collect($grid['clients'])->sortByDesc('aum')->take(10)->values(),
            'clientCount' => MfClient::query()->count(), 'billCount' => MfBill::query()->count(),
            'missing' => MfControls::missingMonths(),
        ]);
    }

    /* ---------- clients ---------- */

    public function clients(Request $request)
    {
        $grid = MfReports::clientGrid('year');
        $byId = collect($grid['clients'])->keyBy('id');
        $q = trim((string) $request->query('q'));
        $clients = MfClient::query()->with('licHolder')->orderBy('name')->get()
            ->filter(fn ($c) => $q === '' || stripos($c->name.' '.$c->family.' '.implode(' ', $c->other_names ?? []), $q) !== false)
            ->map(fn ($c) => ['c' => $c, 'g' => $byId[$c->id] ?? null])->sortByDesc(fn ($x) => $x['g']['aum'] ?? 0)->values();

        return view('mf.clients', compact('clients', 'q'));
    }

    public function showClient(MfClient $client)
    {
        $data = MfReports::holdings($client);
        $merges = $client->merges()->with('merger')->get();
        $others = MfClient::query()->whereKeyNot($client->id)->orderBy('name')->get(['id', 'name']);
        $holders = LicPolicyholder::query()->orderBy('name')->get(['id', 'name']);
        $suggestHolder = $client->lic_policyholder_id ? null
            : $holders->first(fn ($h) => LicImporter::nameKey($h->name) === LicImporter::nameKey($client->name));

        return view('mf.client', compact('client', 'data', 'merges', 'others', 'holders', 'suggestHolder'));
    }

    public function updateClient(Request $request, MfClient $client)
    {
        $d = $request->validate(['mobile' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:190'],
            'pan' => ['nullable', 'string', 'max:10'], 'family' => ['nullable', 'string', 'max:190'], 'notes' => ['nullable', 'string', 'max:2000'],
            'lic_policyholder_id' => ['nullable', 'integer']]);
        if (! empty($d['lic_policyholder_id'])) {
            LicPolicyholder::query()->findOrFail($d['lic_policyholder_id']);
        }
        $client->update($d);

        return back()->with('success', 'Client details saved.');
    }

    public function mergeClient(Request $request, MfClient $client)
    {
        $d = $request->validate(['other_id' => ['required', 'integer']]);
        $other = MfClient::query()->findOrFail($d['other_id']);
        $name = $other->displayName();
        MfMerge::merge($client, $other, $request->user()->id);

        return redirect()->route('mf.clients.show', $client)->with('success', '“'.$name.'” was merged into this client. You can undo it below.');
    }

    public function undoMerge(Request $request, MfClientMerge $merge)
    {
        $restored = MfMerge::undo($merge, $request->user()->id);

        return redirect()->route('mf.clients.show', $merge->kept_client_id)->with('success', 'Merge undone: “'.$restored->displayName().'” is separate again.');
    }

    /* ---------- reports ---------- */

    public function reports(Request $request)
    {
        $view = $request->query('view') === 'month' ? 'month' : 'year';
        $years = MfReports::years()->pluck('fy')->all();
        $fy = in_array($request->query('fy'), $years, true) ? $request->query('fy') : (end($years) ?: MfReports::fy(Carbon::today()));
        $grid = MfReports::clientGrid($view, $fy);
        if ($request->query('export') === 'xlsx') {
            $out = [array_merge(['Client', 'Family'], array_values($grid['cols']), ['Total commission', 'Clawback', 'Net', 'AUM (latest month)'])];
            foreach ($grid['clients'] as $c) {
                $out[] = array_merge([$c['name'], $c['family']], array_map(fn ($k) => isset($c['cells'][$k]['comm']) ? round($c['cells'][$k]['comm'], 2) : null, array_keys($grid['cols'])),
                    [$c['total'], $c['claw'] ?: null, round($c['total'] - $c['claw'], 2), $c['aum'] ?: null]);
            }
            $out[] = array_merge(['TOTAL', ''], array_map(fn ($k) => isset($grid['totals'][$k]) ? round($grid['totals'][$k]['comm'], 2) : null, array_keys($grid['cols'])),
                [$grid['grand'], $grid['grand_claw'], round($grid['grand'] - $grid['grand_claw'], 2), $grid['grand_aum']]);

            return Excel::download(new LicArrayExport($out, $view === 'month' ? 'MF '.$fy : 'MF year-wise'),
                $view === 'month' ? 'mf-commission-'.str_replace(' ', '-', $fy).'.xlsx' : 'mf-commission-year-wise.xlsx');
        }

        return view('mf.reports', compact('view', 'years', 'fy', 'grid'));
    }

    /** Every trail line, filterable; CSV for the filtered set. */
    public function register(Request $request)
    {
        $f = $request->only(['client', 'scheme', 'folio', 'fy', 'month', 'pay_type', 'tran_type']);
        $q = MfTrailLine::query()->with('client:id,name');
        if (! empty($f['client'])) {
            $q->where('mf_client_id', (int) $f['client']);
        }
        if (! empty($f['scheme'])) {
            $q->where('scheme', $f['scheme']);
        }
        if (! empty($f['folio'])) {
            $q->where('folio', $f['folio']);
        }
        if (! empty($f['month']) && preg_match('/^\d{4}-\d{2}$/', $f['month'])) {
            $q->whereDate('pay_month', $f['month'].'-01');
        } elseif (! empty($f['fy']) && preg_match('/^FY (\d{4})-/', $f['fy'], $m)) {
            $q->whereBetween('pay_month', [$m[1].'-04-01', ($m[1] + 1).'-03-31']);
        }
        foreach (['pay_type', 'tran_type'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        $q->orderByDesc('pay_month')->orderBy('client_name')->orderBy('scheme')->orderBy('tran_date');

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($q) {
                $h = fopen('php://output', 'w');
                fputcsv($h, ['Pay month', 'Client', 'Family', 'Folio', 'Scheme', 'AMC', 'Tran type', 'Tran date', 'Amount', 'From', 'To', 'Days', 'Avg assets', 'Rate %', 'Brokerage', 'Pay type']);
                $q->chunk(2000, function ($rows) use ($h) {
                    foreach ($rows as $r) {
                        fputcsv($h, [$r->pay_month->format('M Y'), $r->client_name, $r->family, $r->folio, $r->scheme, $r->amc, $r->tran_type, $r->tran_date?->format('d-m-Y'),
                            $r->tran_amount, $r->date_from?->format('d-m-Y'), $r->date_to?->format('d-m-Y'), $r->days, $r->avg_assets, $r->rate, $r->brokerage, $r->pay_type]);
                    }
                });
                fclose($h);
            }, 'mf-trail-register.csv', ['Content-Type' => 'text/csv']);
        }

        $totals = (clone $q)->reorder()->selectRaw('COUNT(*) n, SUM(brokerage) comm, SUM(avg_assets) aum')->first();
        $lines = $q->paginate(100)->withQueryString();

        return view('mf.register', [
            'lines' => $lines, 'f' => $f, 'totals' => $totals,
            'clients' => MfClient::query()->orderBy('name')->get(['id', 'name']),
            'schemes' => MfTrailLine::query()->select('scheme')->distinct()->orderBy('scheme')->pluck('scheme'),
            'years' => MfReports::years()->pluck('fy'),
        ]);
    }

    public function controls()
    {
        $bills = MfControls::billCheck();
        $stopped = MfControls::trailStopped();
        $rates = MfControls::rateChanges();
        $claws = MfControls::clawbacks();
        $missing = MfControls::missingMonths();

        return view('mf.controls', [
            'bills' => $bills, 'stopped' => $stopped, 'rates' => $rates, 'claws' => $claws, 'missing' => $missing, 'zero' => MfControls::zeroTrail(),
            'counts' => ['missing' => count($missing), 'bills' => $bills->where('status', 'flag')->count(),
                'stopped' => $stopped->where('months_gone', '<=', 3)->count(), 'rates' => $rates->filter(fn ($r) => $r['month']->gt(now()->subYear()))->count(),
                'claws' => $claws->count()],
        ]);
    }

    /* ---------- settings & import ---------- */

    public function settings(Request $request)
    {
        return view('mf.settings', [
            'bills' => MfBill::query()->orderByDesc('pay_month')->orderByDesc('id')->get(),
            'hasToken' => MfSettings::hasToken(), 'token' => session('mf_new_token'),
            'hint' => (string) \App\Models\Setting::get('mf_sync_token_hint', ''),
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate(['files' => ['required', 'array', 'max:24'], 'files.*' => ['file', 'max:51200']]);
        $imp = new MfPrudentImporter;
        $sum = ['bills' => 0, 'skipped' => 0, 'lines' => 0, 'clawbacks' => 0, 'messages' => []];
        foreach ($request->file('files') as $file) {
            $name = $file->getClientOriginalName();
            if (! preg_match('/\.(csv|gz|txt)$/i', $name)) {
                $sum['messages'][] = $name.': please upload the CSV export (or the .csv.gz file).';

                continue;
            }
            $raw = (string) file_get_contents($file->getRealPath());
            $r = $imp->import($raw, $name, $request->user()->id);
            unset($raw);
            foreach (['bills', 'skipped', 'lines', 'clawbacks'] as $k) {
                $sum[$k] += $r[$k];
            }
            $sum['messages'] = array_merge($sum['messages'], $r['messages']);
        }
        $msg = $sum['bills'].' new bill(s) saved ('.number_format($sum['lines']).' trail lines, '.$sum['clawbacks'].' clawbacks), '.$sum['skipped'].' already saved.';

        return redirect()->route('mf.settings')->with($sum['bills'] || $sum['skipped'] ? 'success' : 'error', trim($msg.' '.implode(' ', $sum['messages'])));
    }

    public function destroyBill(MfBill $bill)
    {
        $label = $bill->label();
        $bill->lines()->delete();
        $bill->clawbacks()->delete();
        $bill->delete();

        return back()->with('success', 'Bill '.$label.' and its lines were removed. Upload it again if needed.');
    }

    public function syncToken(Request $request)
    {
        if ($request->input('action') === 'revoke') {
            MfSettings::revoke();

            return back()->with('success', 'The Prudent sync bookmark was switched off.');
        }

        return back()->with('mf_new_token', MfSettings::newSyncToken())->with('success', 'New sync bookmark created – drag it to your bookmarks bar now.');
    }
}
