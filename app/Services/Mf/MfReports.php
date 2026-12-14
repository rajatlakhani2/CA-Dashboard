<?php

namespace App\Services\Mf;

use App\Models\MfBill;
use App\Models\MfClawback;
use App\Models\MfClient;
use App\Models\MfTrailLine;
use App\Services\Lic\LicSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Mutual fund commission figures. "Month" is the bill's pay month (trail for the previous month);
 * financial year follows the pay month. AUM = sum of average assets on the trail lines of that month.
 */
class MfReports
{
    public static function fy(Carbon|string $d): string
    {
        return LicSchedule::fy($d instanceof Carbon ? $d : Carbon::parse($d));
    }

    /** All bills, oldest first. */
    public static function bills(): Collection
    {
        return MfBill::query()->orderBy('pay_month')->orderBy('id')->get();
    }

    /** Month rows: pay month → bills, trail, clawback, net, bill amount, AUM, clients. */
    public static function months(): Collection
    {
        $aum = MfTrailLine::query()->selectRaw('pay_month, SUM(avg_assets) aum, COUNT(DISTINCT mf_client_id) clients, COUNT(DISTINCT folio) folios')
            ->groupBy('pay_month')->get()->keyBy(fn ($r) => Carbon::parse($r->pay_month)->format('Y-m'));

        return self::bills()->groupBy(fn ($b) => $b->pay_month->format('Y-m'))->map(function ($g, $k) use ($aum) {
            $a = $aum[$k] ?? null;
            $trail = round($g->sum('trail_total'), 2);
            $claw = round($g->sum('clawback_total'), 2);

            return ['month' => Carbon::parse($k.'-01'), 'bills' => $g->count(), 'trail' => $trail, 'clawback' => $claw, 'net' => round($trail - $claw, 2),
                'amount' => $g->every(fn ($b) => $b->amount !== null) ? round($g->sum('amount'), 2) : null,
                'aum' => $a ? round((float) $a->aum, 2) : 0.0, 'clients' => $a ? (int) $a->clients : 0, 'folios' => $a ? (int) $a->folios : 0];
        })->values();
    }

    /** Financial-year summary with average AUM and trail yield. */
    public static function years(): Collection
    {
        return self::months()->groupBy(fn ($m) => self::fy($m['month']))->map(function ($g, $fy) {
            $aum = $g->where('aum', '>', 0)->avg('aum') ?: 0;
            $net = $g->sum('net');

            return ['fy' => $fy, 'months' => $g->count(), 'trail' => round($g->sum('trail'), 2), 'clawback' => round($g->sum('clawback'), 2),
                'net' => round($net, 2), 'amount' => $g->every(fn ($m) => $m['amount'] !== null) ? round($g->sum('amount'), 2) : null,
                'avg_aum' => round($aum, 2), 'yield' => $aum > 0 ? round($net / $g->count() * 12 / $aum * 100, 3) : null,
                'end_aum' => $g->last()['aum']];
        })->values();
    }

    public static function latestMonth(): ?Carbon
    {
        $m = MfTrailLine::query()->max('pay_month');

        return $m ? Carbon::parse($m) : null;
    }

    /** Per client: commission per period (FY or month), clawback, latest AUM. */
    public static function clientGrid(string $view, ?string $fy = null): array
    {
        $rows = MfTrailLine::query()->selectRaw('mf_client_id, pay_month, SUM(brokerage) comm, SUM(avg_assets) aum')
            ->groupBy('mf_client_id', 'pay_month')->get();
        $claws = MfClawback::query()->selectRaw('mf_client_id, pay_month, SUM(amount) amt')->groupBy('mf_client_id', 'pay_month')->get();
        $latest = self::latestMonth();
        $key = fn ($pm) => $view === 'month' ? Carbon::parse($pm)->format('Y-m') : self::fy(Carbon::parse($pm));
        $keep = fn ($pm) => $view !== 'month' || self::fy(Carbon::parse($pm)) === $fy;

        if ($view === 'month') {
            $start = (int) substr((string) $fy, 3, 4);
            $cols = collect(range(0, 11))->mapWithKeys(fn ($i) => [($d = Carbon::create($start, 4, 1)->addMonthsNoOverflow($i))->format('Y-m') => $d->format('M y')])->all();
        } else {
            $cols = $rows->map(fn ($r) => $key($r->pay_month))->unique()->sort()->values()->mapWithKeys(fn ($y) => [$y => $y])->all();
        }

        $clients = MfClient::query()->get()->keyBy('id');
        $grid = [];
        foreach ($rows as $r) {
            if (! $keep($r->pay_month)) {
                continue;
            }
            $c = &$grid[$r->mf_client_id];
            $c['cells'][$key($r->pay_month)]['comm'] = ($c['cells'][$key($r->pay_month)]['comm'] ?? 0) + (float) $r->comm;
            $c['total'] = ($c['total'] ?? 0) + (float) $r->comm;
            if ($latest && Carbon::parse($r->pay_month)->equalTo($latest)) {
                $c['aum'] = (float) $r->aum;
            }
            unset($c);
        }
        foreach ($claws as $r) {
            if (! $keep($r->pay_month) || ! isset($grid[$r->mf_client_id])) {
                continue;
            }
            $grid[$r->mf_client_id]['cells'][$key($r->pay_month)]['claw'] = ($grid[$r->mf_client_id]['cells'][$key($r->pay_month)]['claw'] ?? 0) + (float) $r->amt;
            $grid[$r->mf_client_id]['claw'] = ($grid[$r->mf_client_id]['claw'] ?? 0) + (float) $r->amt;
        }
        $out = collect($grid)->map(fn ($c, $id) => ['id' => $id, 'name' => $clients[$id]?->displayName() ?? '–', 'family' => $clients[$id]->family ?? null,
            'cells' => $c['cells'] ?? [], 'total' => round($c['total'] ?? 0, 2), 'claw' => round($c['claw'] ?? 0, 2), 'aum' => round($c['aum'] ?? 0, 2)])
            ->sortByDesc('total')->values()->all();
        $totals = [];
        foreach ($out as $c) {
            foreach ($c['cells'] as $k => $v) {
                $totals[$k]['comm'] = ($totals[$k]['comm'] ?? 0) + ($v['comm'] ?? 0);
                $totals[$k]['claw'] = ($totals[$k]['claw'] ?? 0) + ($v['claw'] ?? 0);
            }
        }

        return ['cols' => $cols, 'clients' => $out, 'totals' => $totals, 'grand' => round(array_sum(array_column($out, 'total')), 2),
            'grand_claw' => round(array_sum(array_column($out, 'claw')), 2), 'grand_aum' => round(array_sum(array_column($out, 'aum')), 2)];
    }

    /** One client's holdings: per folio + scheme, latest AUM / rate, commission per FY, first purchase. */
    public static function holdings(MfClient $client): array
    {
        $latest = self::latestMonth();
        $rows = MfTrailLine::query()->where('mf_client_id', $client->id)
            ->selectRaw('folio, scheme, amc, pay_month, SUM(brokerage) comm, SUM(avg_assets) aum, MAX(rate) rate, MIN(tran_date) first_tran, COUNT(*) n')
            ->groupBy('folio', 'scheme', 'amc', 'pay_month')->get();
        $years = $rows->map(fn ($r) => self::fy(Carbon::parse($r->pay_month)))->unique()->sort()->values()->all();
        $holdings = $rows->groupBy(fn ($r) => $r->folio.'|'.$r->scheme)->map(function ($g) use ($latest) {
            $last = $g->sortBy('pay_month')->last();
            $byFy = $g->groupBy(fn ($r) => self::fy(Carbon::parse($r->pay_month)))->map(fn ($x) => round($x->sum('comm'), 2))->all();

            return ['folio' => $g->first()->folio, 'scheme' => $g->first()->scheme, 'amc' => $g->first()->amc,
                'first_tran' => $g->min('first_tran'), 'last_month' => Carbon::parse($last->pay_month),
                'active' => $latest && Carbon::parse($last->pay_month)->equalTo($latest),
                'aum' => round((float) $last->aum, 2), 'rate' => (float) $last->rate, 'by_fy' => $byFy, 'total' => round($g->sum('comm'), 2)];
        })->sortByDesc(fn ($h) => [$h['active'], $h['aum']])->values()->all();
        $monthly = $rows->groupBy(fn ($r) => Carbon::parse($r->pay_month)->format('Y-m'))->map(fn ($g, $k) => [
            'month' => Carbon::parse($k.'-01'), 'aum' => round($g->sum('aum'), 2), 'comm' => round($g->sum('comm'), 2)])->sortKeys()->values()->all();
        $claws = MfClawback::query()->where('mf_client_id', $client->id)->orderBy('pay_month')->get();

        return ['years' => $years, 'holdings' => $holdings, 'monthly' => $monthly, 'clawbacks' => $claws,
            'total' => round($rows->sum('comm'), 2), 'clawback' => round($claws->sum('amount'), 2),
            'aum' => round($rows->filter(fn ($r) => $latest && Carbon::parse($r->pay_month)->equalTo($latest))->sum('aum'), 2)];
    }
}
