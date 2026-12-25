<?php

namespace App\Http\Controllers;

use App\Exports\LicArrayExport;
use App\Models\LicBill;
use App\Models\LicClientPayment;
use App\Models\LicHolderMerge;
use App\Models\LicImport;
use App\Models\LicPolicy;
use App\Models\LicPolicyholder;
use App\Models\LicReminderLog;
use App\Models\Setting;
use App\Services\Lic\LicControls;
use App\Services\Lic\LicGmailSync;
use App\Services\Lic\LicMerge;
use App\Services\Lic\LicImporter;
use App\Services\Lic\LicPolicyholderName;
use App\Services\Lic\LicReminders;
use App\Services\Lic\LicSchedule;
use App\Services\Lic\LicSettings;
use App\Services\WhatsApp\PersonalWhatsApp;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

/**
 * LIC agency: commission bills read from Gmail, a policyholder master, every
 * instalment of every policy (paid within grace / late / not paid till date),
 * commission % year-wise, and WhatsApp premium reminders.
 */
class LicController extends Controller
{
    public const FILTERS = ['holder', 'policy', 'plan', 'fy', 'quarter', 'fy_ren', 'policy_year', 'mode', 'status', 'timing', 'from', 'to'];

    private function allRows(): Collection
    {
        $policies = LicPolicy::query()->with(['holder', 'lines.bill'])->get();

        return (new LicSchedule)->forPolicies($policies);
    }

    private function filter(Collection $rows, Request $r): Collection
    {
        $f = array_filter($r->only(self::FILTERS), fn ($v) => $v !== null && $v !== '');

        return $rows->filter(function ($x) use ($f) {
            foreach ($f as $k => $v) {
                $ok = match ($k) {
                    'holder' => (string) $x['holder_id'] === (string) $v,
                    'policy' => $x['policy_no'] === $v,
                    'plan' => $x['plan_name'] === $v,
                    'policy_year' => (string) $x['policy_year'] === (string) $v,
                    'from' => $x['due']->toDateString() >= $v,
                    'to' => $x['due']->toDateString() <= $v,
                    default => (string) ($x[$k] ?? '') === (string) $v,
                };
                if (! $ok) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    private function options(Collection $rows): array
    {
        $holders = LicPolicyholder::query()->orderBy('name')->get(['id', 'name']);

        return [
            'holder' => $holders->mapWithKeys(fn ($h) => [$h->id => LicPolicyholderName::readable($h->name)])->all(),
            'policy' => $rows->pluck('holder', 'policy_no')->sortKeys()->map(fn ($h, $p) => $p.' · '.LicPolicyholderName::readable($h))->all(),
            'plan' => $rows->pluck('plan_name')->filter()->unique()->sort()->mapWithKeys(fn ($v) => [$v => $v])->all(),
            'fy' => $rows->pluck('fy')->unique()->sort()->mapWithKeys(fn ($v) => [$v => $v])->all(),
            'quarter' => $rows->pluck('quarter')->unique()->sort()->mapWithKeys(fn ($v) => [$v => $v])->all(),
            'fy_ren' => ['First Year' => 'First year', 'Renewal' => 'Renewal'],
            'policy_year' => $rows->pluck('policy_year')->unique()->sort()->mapWithKeys(fn ($v) => [$v => 'Year '.$v])->all(),
            'mode' => collect(array_keys(LicPolicy::MODES))->mapWithKeys(fn ($v) => [$v => $v])->all(),
            'status' => collect(LicSchedule::STATUSES)->mapWithKeys(fn ($v) => [$v => $v])->all(),
            'timing' => ['Within grace' => 'Paid within grace', 'Late' => 'Paid late'],
        ];
    }

    public function index(Request $request)
    {
        $all = $this->allRows();
        $rows = $this->filter($all, $request);
        $sum = LicSchedule::summarise($rows);

        $byHolder = $rows->groupBy('holder_id')->map(function ($g) {
            $s = LicSchedule::summarise($g);

            return $s + ['holder_id' => $g->first()['holder_id'], 'holder' => $g->first()['holder'], 'policies' => $g->pluck('policy_no')->unique()->count()];
        })->sortBy('holder')->values();

        $byFy = $rows->groupBy('fy')->map(fn ($g, $fy) => LicSchedule::summarise($g) + ['fy' => $fy])->sortKeys()->values();

        $bills = LicBill::query()->get();
        $billFy = $bills->groupBy(fn ($b) => LicSchedule::fy($b->bill_month))->map(fn ($g) => [
            'tds' => round($g->sum('tds'), 2), 'bonus' => round($g->sum('bonus'), 2), 'commission' => round($g->sum('total_commission'), 2),
        ]);

        if ($request->query('export') === 'xlsx') {
            return $this->exportRows($rows);
        }

        return view('lic.index', [
            'rows' => $rows, 'sum' => $sum, 'byHolder' => $byHolder, 'byFy' => $byFy, 'billFy' => $billFy,
            'options' => $this->options($all), 'filters' => $request->only(self::FILTERS),
            'totals' => ['holders' => LicPolicyholder::count(), 'policies' => LicPolicy::count(), 'active' => LicPolicy::where('status', 'active')->count(),
                'bills' => $bills->count(), 'tds' => round($bills->sum('tds'), 2), 'bonus' => round($bills->sum('bonus'), 2),
                'bonus_unallocated' => round($bills->sum('bonus_unallocated'), 2),
                'first_bill' => $bills->min('bill_month'), 'last_bill' => $bills->max('bill_month')],
            'asOf' => Carbon::today(),
            'monthly' => $bills->groupBy(fn ($b) => Carbon::parse($b->bill_month)->format('Y-m'))->sortKeys()->take(-24)
                ->map(fn ($g, $k) => ['label' => Carbon::parse($k.'-01')->format('M y'), 'value' => round((float) $g->sum('total_commission'), 2)])->values()->all(),
        ]);
    }

    private function exportRows(Collection $rows)
    {
        $data = [['Policyholder', 'Policy no.', 'Plan', 'Mode', 'Instalment no.', 'Due date', 'Financial year', 'Policy year', 'First-year / Renewal',
            'Status', 'Paid on (adjusted)', 'Days from due', 'Paid', 'Premium', 'Commission', 'Commission %', 'Bonus', 'Commission + bonus', 'Commission + bonus %', 'Bill']];
        foreach ($rows as $r) {
            $data[] = [$r['holder'], $r['policy_no'], $r['plan'], $r['mode'], $r['inst'], $r['due']->format('d-m-Y'), $r['fy'], $r['policy_year'],
                $r['fy_ren'], $r['status'], $r['paid_on']?->format('d-m-Y'), $r['delay'], $r['timing'], $r['premium'], $r['commission'], $r['pct'], $r['bonus'],
                $r['commission'] === null ? null : round($r['commission'] + ($r['bonus'] ?? 0), 2), $r['pct_total'], $r['bill']];
        }

        return Excel::download(new LicArrayExport($data, 'Instalments'), 'lic-instalments-'.now()->format('Ymd').'.xlsx');
    }

    /* ---------- policyholder master ---------- */

    public function holders(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $rows = $this->allRows()->groupBy('holder_id');
        $holders = LicPolicyholder::query()->withCount('policies')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('mobile', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")
                ->orWhereHas('policies', fn ($p) => $p->where('policy_no', 'like', "%{$q}%"))))
            ->orderBy('name')->get()
            ->map(function ($h) use ($rows) {
                $h->stats = LicSchedule::summarise($rows[$h->id] ?? collect());

                return $h;
            });

        if ($request->query('export') === 'xlsx') {
            $data = [['id', 'name', 'greet_as', 'mobile', 'email', 'dob (dd-mm-yyyy)', 'address', 'city', 'pan', 'language (en/gu)', 'reminders (yes/no)', 'notes', 'policies (do not edit)']];
            foreach (LicPolicyholder::query()->with('policies')->orderBy('name')->get() as $h) {
                $data[] = [$h->id, $h->name, $h->greet_as, $h->mobile, $h->email, $h->dob?->format('d-m-Y'), $h->address, $h->city, $h->pan,
                    $h->language, $h->reminders_enabled ? 'yes' : 'no', $h->notes, $h->policies->pluck('policy_no')->implode(', ')];
            }

            return Excel::download(new LicArrayExport($data, 'Policyholders'), 'lic-policyholders.xlsx');
        }

        return view('lic.holders', ['holders' => $holders, 'q' => $q]);
    }

    public function importHolders(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120']]);
        $sheet = Excel::toArray([], $request->file('file'))[0] ?? [];
        $head = array_map(fn ($h) => strtolower(trim(explode(' ', (string) $h)[0])), array_shift($sheet) ?? []);
        $col = fn ($name) => array_search($name, $head, true);
        $updated = 0;
        $created = 0;
        foreach ($sheet as $row) {
            $get = fn ($name) => ($i = $col($name)) !== false ? trim((string) ($row[$i] ?? '')) : null;
            $name = $get('name');
            if (! $name) {
                continue;
            }
            $dob = $get('dob');
            $dobDate = null;
            if ($dob) {
                try {
                    $dobDate = is_numeric($dob) ? Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $dob)) : Carbon::parse(str_replace('/', '-', $dob));
                } catch (\Throwable) {
                }
            }
            $data = array_filter([
                'name' => $name, 'greet_as' => $get('greet_as'), 'mobile' => $get('mobile'), 'email' => $get('email'), 'dob' => $dobDate,
                'address' => $get('address'), 'city' => $get('city'), 'pan' => $get('pan') ? strtoupper($get('pan')) : null,
                'language' => in_array(strtolower((string) $get('language')), ['gu', 'gujarati'], true) ? 'gu' : ($get('language') ? 'en' : null),
                'notes' => $get('notes'),
            ], fn ($v) => $v !== null && $v !== '');
            if (($rem = strtolower((string) $get('reminders'))) !== '') {
                $data['reminders_enabled'] = ! in_array($rem, ['no', 'n', '0', 'off'], true);
            }
            $id = $get('id');
            $holder = $id ? LicPolicyholder::query()->find($id) : null;
            if ($holder) {
                $holder->update($data);
                $updated++;
            } else {
                LicPolicyholder::create($data);
                $created++;
            }
        }

        return back()->with('success', "Policyholder master: {$updated} updated, {$created} added.");
    }

    public function createHolder()
    {
        return view('lic.holder-form', ['holder' => new LicPolicyholder(['language' => 'en', 'reminders_enabled' => true])]);
    }

    public function storeHolder(Request $request)
    {
        $holder = LicPolicyholder::create($this->holderData($request));

        return redirect()->route('lic.holders.show', $holder)->with('success', 'Policyholder added.');
    }

    public function editHolder(LicPolicyholder $holder)
    {
        return view('lic.holder-form', ['holder' => $holder]);
    }

    public function updateHolder(Request $request, LicPolicyholder $holder)
    {
        $holder->update($this->holderData($request));

        return redirect()->route('lic.holders.show', $holder)->with('success', 'Saved.');
    }

    public function destroyHolder(LicPolicyholder $holder)
    {
        if ($holder->policies()->exists()) {
            return back()->with('error', 'Move this person’s policies to another policyholder first.');
        }
        $holder->delete();

        return redirect()->route('lic.holders')->with('success', 'Policyholder removed.');
    }

    private function holderData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'greet_as' => ['nullable', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:190'], 'dob' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:500'], 'city' => ['nullable', 'string', 'max:100'], 'pan' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'in:en,gu'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $d['reminders_enabled'] = $request->boolean('reminders_enabled');
        $d['language'] ??= 'en';
        $d['pan'] = isset($d['pan']) ? strtoupper($d['pan']) : null;

        return $d;
    }

    public function showHolder(LicPolicyholder $holder)
    {
        $holder->load(['policies.lines.bill', 'policies.holder']);
        $schedule = new LicSchedule;
        $rows = $schedule->forPolicies($holder->policies);
        $sum = LicSchedule::summarise($rows);
        $paid = $rows->where('status', LicSchedule::PAID);
        $byFy = $rows->groupBy('fy')->map(fn ($g, $fy) => LicSchedule::summarise($g) + ['fy' => $fy])->sortKeys()->values();
        $byPy = $paid->groupBy('policy_year')->map(fn ($g, $py) => LicSchedule::summarise($g) + ['py' => $py])->sortKeys()->values();
        $byPolicy = $rows->groupBy('policy_id')->map(fn ($g) => LicSchedule::summarise($g));
        $reminders = LicReminders::forView(LicReminders::candidates()->where('holder_id', $holder->id));
        $logs = LicReminderLog::query()->with('sender')->whereIn('lic_policy_id', $holder->policies->pluck('id'))->latest('sent_at')->limit(20)->get();

        $merges = $holder->merges()->with('merger')->get();
        $others = LicPolicyholder::query()->whereKeyNot($holder->id)->orderBy('name')->get(['id', 'name']);

        return view('lic.holder', compact('holder', 'rows', 'sum', 'byFy', 'byPy', 'byPolicy', 'reminders', 'logs', 'merges', 'others'));
    }

    /* ---------- policy ---------- */

    public function editPolicy(LicPolicy $policy)
    {
        return view('lic.policy-form', ['policy' => $policy, 'holders' => LicPolicyholder::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function updatePolicy(Request $request, LicPolicy $policy)
    {
        $d = $request->validate([
            'lic_policyholder_id' => ['nullable', 'integer'], 'new_holder' => ['nullable', 'string', 'max:190'],
            'plan_name' => ['nullable', 'string', 'max:120'], 'mode' => ['nullable', 'in:auto,Monthly,Quarterly,Half-yearly,Yearly'],
            'term' => ['nullable', 'integer', 'min:1', 'max:100'], 'status' => ['required', 'in:active,lapsed,surrendered,matured,claimed'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $holderId = $d['lic_policyholder_id'] ?? null;
        if (filled($d['new_holder'] ?? null)) {
            $holderId = LicPolicyholder::create(['name' => $d['new_holder']])->id;
        } elseif ($holderId) {
            abort_unless(LicPolicyholder::query()->whereKey($holderId)->exists(), 422);
        }
        $update = ['lic_policyholder_id' => $holderId, 'plan_name' => $d['plan_name'] ?? null, 'status' => $d['status'],
            'notes' => $d['notes'] ?? null, 'reminders_enabled' => $request->boolean('reminders_enabled')];
        if (! empty($d['term'])) {
            $update['term'] = $d['term'];
        }
        if (($d['mode'] ?? 'auto') !== 'auto') {
            $update['mode'] = $d['mode'];
            $update['mode_source'] = 'manual';
        } elseif ($policy->mode_source === 'manual') {
            $update['mode_source'] = 'bills';
        }
        $policy->update($update);
        if (($d['mode'] ?? 'auto') === 'auto') {
            app(LicImporter::class)->refreshPolicy($policy->fresh('lines'), Carbon::parse(LicBill::max('processed_on') ?? now()));
        }

        return redirect()->route('lic.holders.show', $policy->lic_policyholder_id ?: $holderId)->with('success', 'Policy '.$policy->policy_no.' saved.');
    }

    /* ---------- reports & controls ---------- */

    public function reports(Request $request)
    {
        $rows = $this->allRows();
        $view = in_array($request->query('view'), ['year', 'month', 'register'], true) ? $request->query('view') : 'year';
        $years = LicControls::years($rows);
        $fy = in_array($request->query('fy'), $years, true) ? $request->query('fy') : (end($years) ?: LicSchedule::fy(Carbon::today()));
        $holder = $request->query('holder');
        if (filled($holder)) {
            $rows = $rows->where('holder_id', (int) $holder)->values();
        }
        $data = match ($view) {
            'month' => LicControls::monthGrid($rows, $fy),
            'register' => LicControls::register($rows),
            default => LicControls::yearGrid($rows),
        };
        if ($request->query('export') === 'xlsx') {
            return $this->exportReport($view, $data);
        }

        return view('lic.reports', ['view' => $view, 'data' => $data, 'years' => $years, 'fy' => $fy, 'holder' => $holder,
            'holders' => LicPolicyholder::query()->orderBy('name')->get(['id', 'name'])]);
    }

    private function exportReport(string $view, $data)
    {
        $out = [];
        if ($view === 'register') {
            $out[] = ['Policyholder', 'Policy no.', 'Plan', 'Mode', 'Instalment', 'Policy year', 'First-year / Renewal', 'Due date', 'Paid on', 'Status',
                'Premium', 'Commission', 'Commission %', 'Bonus expected (40% FY, par plans)', 'Bonus received', 'Bonus difference', 'Bill'];
            foreach ($data as $r) {
                $out[] = [LicPolicyholderName::readable($r['holder']), $r['policy_no'], $r['plan_name'], $r['mode'], $r['inst'], $r['policy_year'], $r['fy_ren'],
                    $r['due']->format('d-m-Y'), $r['paid_on']?->format('d-m-Y'), $r['status'], $r['premium'], $r['commission'], $r['pct'],
                    $r['bonus_expected'], $r['status'] === LicSchedule::PAID ? (float) $r['bonus'] : null, $r['bonus_diff'], $r['bill']];
            }

            return Excel::download(new LicArrayExport($out, 'Register'), 'lic-commission-register.xlsx');
        }
        $cols = $view === 'month' ? collect($data['months'])->pluck('label', 'key')->all() : array_combine($data['years'], $data['years']);
        $head = ['Policyholder', 'Policy no.', 'Plan'];
        foreach ($cols as $label) {
            array_push($head, $label.' premium', $label.' commission', $label.' bonus');
        }
        $out[] = array_merge($head, ['Total premium', 'Total commission', 'Total bonus', 'Commission + bonus']);
        $key = $view === 'month' ? 'months' : 'years';
        $line = function (string $name, string $no, ?string $plan, array $cells, array $t) use ($cols) {
            $r = [$name, $no, $plan];
            foreach (array_keys($cols) as $k) {
                array_push($r, $cells[$k]['premium'] ?: null, $cells[$k]['commission'] ?: null, $cells[$k]['bonus'] ?: null);
            }

            return array_merge($r, [$t['premium'], $t['commission'], $t['bonus'], round($t['commission'] + $t['bonus'], 2)]);
        };
        foreach ($data['clients'] as $c) {
            $out[] = $line($c['holder'], 'All policies', null, $c[$key], $c['total']);
            foreach ($c['policies'] as $p) {
                $out[] = $line('   '.$c['holder'], $p['policy_no'], $p['plan'], $p[$key], $p['total']);
            }
        }
        $out[] = $line('TOTAL', '', null, $data['totals'], $data['grand']);

        return Excel::download(new LicArrayExport($out, $view === 'month' ? 'Month-wise '.$data['fy'] : 'Year-wise'),
            $view === 'month' ? 'lic-month-wise-'.str_replace(' ', '-', $data['fy']).'.xlsx' : 'lic-year-wise.xlsx');
    }

    public function controls()
    {
        $rows = $this->allRows();
        $commission = $rows->whereIn('status', [LicSchedule::NO_COMM, LicSchedule::AWAITED, LicSchedule::NOT_PAID])
            ->sortBy(fn ($r) => $r['due']->format('Ymd'))->values();
        $bonus = LicControls::bonusCheck();
        $rates = LicControls::rateCheck($rows);
        $missing = LicControls::missingMonths();
        $noMail = $rows->where('status', LicSchedule::NO_MAIL)->values();
        $tds = LicControls::tdsCheck();

        return view('lic.controls', [
            'commission' => $commission, 'bonus' => $bonus, 'rates' => $rates, 'missing' => $missing, 'noMail' => $noMail, 'tds' => $tds,
            'counts' => [
                'commission' => $commission->whereIn('status', [LicSchedule::NO_COMM, LicSchedule::NOT_PAID])->count(),
                'bonus' => $bonus->where('flag', true)->count(), 'rates' => $rates['flags']->count(),
                'missing' => count($missing), 'tds' => $tds->where('flag', true)->count(),
            ],
            'waitDays' => LicSchedule::COMMISSION_WAIT_DAYS,
        ]);
    }

    public function clientPaid(Request $request)
    {
        $d = $request->validate(['policy_id' => ['required', 'integer'], 'due' => ['required', 'date'], 'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['nullable', 'numeric', 'min:0'], 'note' => ['nullable', 'string', 'max:300']]);
        $policy = LicPolicy::query()->findOrFail($d['policy_id']);
        LicClientPayment::updateOrCreate(['lic_policy_id' => $policy->id, 'due_date' => Carbon::parse($d['due'])->toDateString()],
            ['paid_on' => $d['paid_on'], 'amount' => $d['amount'] ?? null, 'note' => $d['note'] ?? null, 'marked_by' => $request->user()->id]);

        return back()->with('success', 'Marked as paid by the client: policy '.$policy->policy_no.', due '.Carbon::parse($d['due'])->format('d M Y')
            .'. It will be flagged if no commission arrives within '.LicSchedule::COMMISSION_WAIT_DAYS.' days.');
    }

    public function clientPaidUndo(LicClientPayment $payment)
    {
        $payment->delete();

        return back()->with('success', 'The “client paid” mark was removed.');
    }

    public function mergeHolder(Request $request, LicPolicyholder $holder)
    {
        $d = $request->validate(['other_id' => ['required', 'integer']]);
        $other = LicPolicyholder::query()->findOrFail($d['other_id']);
        $name = $other->displayName();
        LicMerge::merge($holder, $other, $request->user()->id);

        return redirect()->route('lic.holders.show', $holder)->with('success', '“'.$name.'” was merged into this policyholder. You can undo it below.');
    }

    public function undoMerge(Request $request, LicHolderMerge $merge)
    {
        $restored = LicMerge::undo($merge, $request->user()->id);

        return redirect()->route('lic.holders.show', $merge->kept_holder_id)->with('success', 'Merge undone: “'.$restored->displayName().'” is a separate policyholder again.');
    }

    /* ---------- reminders ---------- */

    public function reminders()
    {
        $rows = LicReminders::forView(LicReminders::candidates());

        return view('lic.reminders', ['rows' => $rows, 'daysBefore' => LicSettings::int('lic_remind_days_before'),
            'digestReady' => PersonalWhatsApp::connected(OrganizationContext::id())]);
    }

    public function markReminder(Request $request)
    {
        $d = $request->validate(['policy_id' => ['required', 'integer'], 'due' => ['required', 'date'], 'kind' => ['required', 'in:before,grace,overdue'],
            'lang' => ['nullable', 'in:en,gu'], 'undo' => ['nullable', 'boolean']]);
        $policy = LicPolicy::query()->findOrFail($d['policy_id']);
        if ($request->boolean('undo')) {
            LicReminderLog::query()->where('lic_policy_id', $policy->id)->whereDate('due_date', $d['due'])->latest('sent_at')->first()?->delete();

            return response()->json(['ok' => true, 'sent' => null, 'sent_by' => null]);
        }
        $log = LicReminderLog::create(['lic_policy_id' => $policy->id, 'due_date' => $d['due'], 'kind' => $d['kind'],
            'lang' => $d['lang'] ?? 'en', 'sent_by' => $request->user()->id, 'sent_at' => now()]);

        return response()->json(['ok' => true, 'sent' => $log->sent_at->timezone('Asia/Kolkata')->format('j M, g:i A'), 'sent_by' => $request->user()->name]);
    }

    public function sendDigest()
    {
        $res = LicReminders::sendDigest();

        return back()->with($res['sent'] ? 'success' : 'error', $res['sent'] ? 'Today’s LIC list was sent to your WhatsApp.' : 'Not sent: '.$res['message']);
    }

    /* ---------- settings, Gmail, uploads ---------- */

    public function settings()
    {
        return view('lic.settings', [
            's' => collect(array_keys(LicSettings::DEFAULTS))->mapWithKeys(fn ($k) => [$k => LicSettings::get($k)])->all(),
            'hasPassword' => LicSettings::appPassword() !== '',
            'lastSync' => Setting::get('lic_last_sync_at'), 'lastSyncMessage' => Setting::get('lic_last_sync_message'),
            'imports' => LicImport::query()->latest('id')->limit(60)->get(),
            'failed' => LicImport::query()->where('status', 'failed')->latest('id')->get(),
            'bills' => LicBill::query()->orderByDesc('bill_month')->orderByDesc('batch')->get(),
            'digestReady' => PersonalWhatsApp::connected(OrganizationContext::id()),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $d = $request->validate([
            'lic_agent_codes' => ['nullable', 'string', 'max:200'], 'lic_agent_name' => ['nullable', 'string', 'max:120'],
            'lic_sender_name' => ['nullable', 'string', 'max:120'], 'lic_gmail_user' => ['nullable', 'email', 'max:190'],
            'lic_gmail_app_password' => ['nullable', 'string', 'max:40'],
            'lic_grace_days' => ['required', 'integer', 'min:0', 'max:90'], 'lic_grace_days_monthly' => ['required', 'integer', 'min:0', 'max:60'],
            'lic_remind_days_before' => ['required', 'integer', 'min:0', 'max:60'],
            'lic_digest_hour' => ['required', 'integer', 'min:0', 'max:23'], 'lic_sync_hour' => ['required', 'integer', 'min:0', 'max:23'],
        ]);
        foreach (['lic_agent_codes', 'lic_agent_name', 'lic_sender_name', 'lic_gmail_user', 'lic_grace_days', 'lic_grace_days_monthly',
            'lic_remind_days_before', 'lic_digest_hour', 'lic_sync_hour'] as $k) {
            LicSettings::set($k, $d[$k] ?? '');
        }
        LicSettings::set('lic_digest_enabled', $request->boolean('lic_digest_enabled') ? '1' : '0');
        LicSettings::set('lic_sync_enabled', $request->boolean('lic_sync_enabled') ? '1' : '0');
        if (filled($d['lic_gmail_app_password'] ?? null)) {
            LicSettings::setAppPassword(preg_replace('/\s+/', '', $d['lic_gmail_app_password']));
        }
        if ($request->boolean('forget_password')) {
            LicSettings::setAppPassword('');
        }

        return back()->with('success', 'LIC settings saved.');
    }

    public function syncGmail(LicGmailSync $sync)
    {
        @set_time_limit(300);
        $res = $sync->run();

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function upload(Request $request, LicImporter $importer)
    {
        $request->validate(['files' => ['required', 'array', 'max:200'], 'files.*' => ['file', 'mimes:pdf,zip', 'max:51200']]);
        @set_time_limit(300);
        $results = [];
        foreach ($request->file('files') as $file) {
            if (strtolower($file->getClientOriginalExtension()) === 'zip') {
                $results = array_merge($results, $importer->importZip($file->getRealPath()));
            } else {
                $results[] = $importer->importPdf(file_get_contents($file->getRealPath()), $file->getClientOriginalName());
            }
        }
        $importer->finish();
        $count = collect($results)->countBy('status');
        $failed = collect($results)->where('status', 'failed')->pluck('message')->take(5)->implode(' · ');
        $msg = sprintf('%d new bill(s) saved, %d already saved, %d could not be read.', $count['imported'] ?? 0, $count['duplicate'] ?? 0, $count['failed'] ?? 0);

        return back()->with(($count['failed'] ?? 0) ? 'error' : 'success', $msg.($failed ? ' '.$failed : ''));
    }

    public function rebuild(LicImporter $importer)
    {
        $importer->finish(true);

        return back()->with('success', 'Payment modes, premiums and policyholders were worked out again from all bills.');
    }
}
