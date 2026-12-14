<?php

namespace App\Services\Mf;

use App\Models\MfBill;
use App\Models\MfClawback;
use App\Models\MfClient;
use App\Models\MfTrailLine;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Control checks on mutual fund commission received through Prudent. */
class MfControls
{
    public const GST = 0.18;

    /** Pay months between the first and the latest bill with no bill at all. */
    public static function missingMonths(): array
    {
        $months = MfBill::query()->pluck('pay_month')->map(fn ($d) => Carbon::parse($d)->format('Y-m'))->unique()->sort()->values();
        if ($months->isEmpty()) {
            return [];
        }
        $have = $months->flip();
        $out = [];
        for ($m = Carbon::parse($months->first().'-01'); $m->format('Y-m') <= $months->last(); $m->addMonthNoOverflow()) {
            if (! isset($have[$m->format('Y-m')])) {
                $out[] = $m->copy();
            }
        }

        return $out;
    }

    /**
     * Each bill's amount v. its lines: (trail − clawback), plus 18% GST where charged.
     * Two flagged bills next to each other that together match are shown as one payment split in two.
     */
    public static function billCheck(): Collection
    {
        $rows = MfBill::query()->orderBy('pay_month')->orderBy('id')->get()->map(function (MfBill $b) {
            $net = $b->net();
            $status = 'unknown';
            $diff = null;
            if ($b->amount !== null) {
                if (abs($b->amount - $net * (1 + self::GST)) <= max(1, $net * 0.002)) {
                    $status = 'gst';
                } elseif (abs($b->amount - $net) <= 1) {
                    $status = 'nogst';
                } else {
                    $status = 'flag';
                    $diff = round($b->amount - $net * (1 + self::GST), 2);
                }
            }

            return ['bill' => $b, 'net' => $net, 'expected' => round($net * (1 + self::GST), 2), 'status' => $status, 'diff' => $diff, 'pair' => null];
        })->values();

        for ($i = 0; $i < $rows->count() - 1; $i++) {
            $a = $rows[$i];
            $b = $rows[$i + 1];
            if ($a['status'] === 'flag' && $b['status'] === 'flag'
                && abs(($a['bill']->amount + $b['bill']->amount) - ($a['net'] + $b['net']) * (1 + self::GST)) <= 2) {
                $rows[$i] = array_merge($a, ['status' => 'split', 'pair' => $b['bill']->label()]);
                $rows[$i + 1] = array_merge($b, ['status' => 'split', 'pair' => $a['bill']->label()]);
            }
        }

        return $rows;
    }

    /**
     * Holdings (folio + scheme) that earned trail and then stopped before the latest month:
     * redeemed, switched, or moved to another distributor (change of broker).
     */
    public static function trailStopped(int $months = 24): Collection
    {
        $latest = MfReports::latestMonth();
        if (! $latest) {
            return collect();
        }
        $since = $latest->copy()->subMonthsNoOverflow($months)->toDateString();
        $last = MfTrailLine::query()->selectRaw('mf_client_id, folio, scheme, MAX(pay_month) last_month')
            ->groupBy('mf_client_id', 'folio', 'scheme')->get()
            ->filter(fn ($r) => Carbon::parse($r->last_month)->lt($latest) && Carbon::parse($r->last_month)->toDateString() >= $since);
        if ($last->isEmpty()) {
            return collect();
        }
        $clients = MfClient::query()->get()->keyBy('id');
        $lastRows = MfTrailLine::query()->whereIn('pay_month', $last->pluck('last_month')->unique()->values())
            ->selectRaw('mf_client_id, folio, scheme, pay_month, SUM(avg_assets) aum, SUM(brokerage) comm')
            ->groupBy('mf_client_id', 'folio', 'scheme', 'pay_month')->get()
            ->keyBy(fn ($r) => $r->mf_client_id.'|'.$r->folio.'|'.$r->scheme.'|'.Carbon::parse($r->pay_month)->format('Y-m'));
        $claw = MfClawback::query()->selectRaw('folio, scheme, MAX(redeemed_on) red')->groupBy('folio', 'scheme')->get()->keyBy(fn ($r) => $r->folio.'|'.$r->scheme);

        return $last->map(function ($r) use ($clients, $lastRows, $claw, $latest) {
            $lm = Carbon::parse($r->last_month);
            $x = $lastRows[$r->mf_client_id.'|'.$r->folio.'|'.$r->scheme.'|'.$lm->format('Y-m')] ?? null;

            return ['client_id' => $r->mf_client_id, 'client' => $clients[$r->mf_client_id]?->displayName() ?? '–', 'folio' => $r->folio, 'scheme' => $r->scheme,
                'last_month' => $lm, 'aum' => round((float) ($x->aum ?? 0), 2), 'comm' => round((float) ($x->comm ?? 0), 2),
                'months_gone' => (int) $lm->diffInMonths($latest), 'redeemed' => isset($claw[$r->folio.'|'.$r->scheme])];
        })->sortByDesc('aum')->values();
    }

    /**
     * Trail rate cuts: the rate on a scheme (regular trail, not B30) lower than the month before.
     * Annual impact = current AUM in the scheme × the cut.
     */
    public static function rateChanges(): Collection
    {
        $rows = MfTrailLine::query()->where(fn ($q) => $q->whereNull('pay_type')->orWhere('pay_type', 'Normal'))
            ->selectRaw('scheme, pay_month, MAX(rate) rate, SUM(avg_assets) aum')->groupBy('scheme', 'pay_month')->get()
            ->groupBy('scheme');
        $out = collect();
        foreach ($rows as $scheme => $g) {
            $prev = null;
            foreach ($g->sortBy('pay_month') as $r) {
                if ($prev && (float) $r->rate < (float) $prev->rate - 0.009) {
                    $out->push(['scheme' => $scheme, 'month' => Carbon::parse($r->pay_month), 'from' => (float) $prev->rate, 'to' => (float) $r->rate,
                        'aum' => round((float) $r->aum, 2), 'impact' => round((float) $r->aum * ((float) $prev->rate - (float) $r->rate) / 100, 2)]);
                }
                $prev = $r;
            }
        }

        return $out->sortByDesc(fn ($x) => $x['month']->format('Ymd'))->values();
    }

    public static function clawbacks(): Collection
    {
        return MfClawback::query()->with('client')->orderByDesc('pay_month')->orderBy('client_name')->get();
    }

    /** Holdings earning no trail in the latest month (rate 0) — e.g. a scheme paying nothing. */
    public static function zeroTrail(): Collection
    {
        $latest = MfReports::latestMonth();
        if (! $latest) {
            return collect();
        }

        return MfTrailLine::query()->whereDate('pay_month', $latest)->where('rate', '<=', 0)
            ->selectRaw('client_name, folio, scheme, SUM(avg_assets) aum')->groupBy('client_name', 'folio', 'scheme')->get();
    }
}
