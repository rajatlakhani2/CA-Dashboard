<?php

namespace App\Services\Lic;

use App\Models\LicBill;
use App\Models\LicBillLine;
use App\Models\LicPolicy;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Reports and control checks on LIC commission:
 *  - client-wise premium paid and commission + bonus earned, year-wise and month-wise;
 *  - an instalment register (expected v. received bonus);
 *  - exceptions: commission not received, bonus short, commission rate lower than before,
 *    months with no bill, and TDS (sec. 194D) v. the rate in force.
 */
class LicControls
{
    /** The date a paid instalment counts in: the date LIC adjusted the premium (paid on), else the due date. */
    public static function paidDate(array $r): Carbon
    {
        return ($r['paid_on'] ?? null) ?: $r['due'];
    }

    /** Year-wise grid: client → policy, per financial year of payment. */
    public static function yearGrid(Collection $rows): array
    {
        $paid = $rows->where('status', LicSchedule::PAID)->values();
        $years = $paid->map(fn ($r) => LicSchedule::fy(self::paidDate($r)))->unique()->sort()->values()->all();
        $cell = fn (Collection $g) => ['premium' => round($g->sum('premium'), 2), 'commission' => round($g->sum('commission'), 2),
            'bonus' => round($g->sum('bonus'), 2), 'count' => $g->count()];
        $byYear = fn (Collection $g) => collect($years)->mapWithKeys(fn ($y) => [$y => $cell($g->filter(fn ($r) => LicSchedule::fy(self::paidDate($r)) === $y))])->all();

        $clients = $paid->groupBy('holder_id')->map(function ($g) use ($byYear, $cell) {
            return [
                'holder_id' => $g->first()['holder_id'], 'holder' => LicPolicyholderName::readable($g->first()['holder']),
                'years' => $byYear($g), 'total' => $cell($g),
                'policies' => $g->groupBy('policy_no')->map(fn ($pg, $no) => [
                    'policy_no' => $no, 'plan' => $pg->first()['plan_name'], 'mode' => $pg->first()['mode'],
                    'years' => $byYear($pg), 'total' => $cell($pg),
                ])->sortKeys()->values()->all(),
            ];
        })->sortBy('holder')->values()->all();

        return ['years' => $years, 'clients' => $clients, 'totals' => $byYear($paid), 'grand' => $cell($paid)];
    }

    /** Month-wise grid for one financial year (Apr … Mar), by month of payment. */
    public static function monthGrid(Collection $rows, string $fy): array
    {
        $start = (int) substr($fy, 3, 4);
        $months = collect(range(0, 11))->map(fn ($i) => Carbon::create($start, 4, 1)->addMonthsNoOverflow($i));
        $paid = $rows->where('status', LicSchedule::PAID)->filter(fn ($r) => LicSchedule::fy(self::paidDate($r)) === $fy)->values();
        $cell = fn (Collection $g) => ['premium' => round($g->sum('premium'), 2), 'commission' => round($g->sum('commission'), 2),
            'bonus' => round($g->sum('bonus'), 2), 'count' => $g->count()];
        $byMonth = fn (Collection $g) => $months->mapWithKeys(fn ($m) => [$m->format('Y-m') => $cell($g->filter(fn ($r) => self::paidDate($r)->format('Y-m') === $m->format('Y-m')))])->all();

        $clients = $paid->groupBy('holder_id')->map(fn ($g) => [
            'holder_id' => $g->first()['holder_id'], 'holder' => LicPolicyholderName::readable($g->first()['holder']),
            'months' => $byMonth($g), 'total' => $cell($g),
            'policies' => $g->groupBy('policy_no')->map(fn ($pg, $no) => [
                'policy_no' => $no, 'plan' => $pg->first()['plan_name'], 'months' => $byMonth($pg), 'total' => $cell($pg),
            ])->sortKeys()->values()->all(),
        ])->sortBy('holder')->values()->all();

        return ['fy' => $fy, 'months' => $months->map(fn ($m) => ['key' => $m->format('Y-m'), 'label' => $m->format('M y')])->all(),
            'clients' => $clients, 'totals' => $byMonth($paid), 'grand' => $cell($paid)];
    }

    /** Financial years that have any payment, newest last. */
    public static function years(Collection $rows): array
    {
        return $rows->where('status', LicSchedule::PAID)->map(fn ($r) => LicSchedule::fy(self::paidDate($r)))->unique()->sort()->values()->all();
    }

    /** Expected bonus on one paid instalment: 40% of first-year commission on participating plans. */
    public static function expectedBonus(array $r, ?string $planNo): float
    {
        if (($r['fy_ren'] ?? null) !== 'First Year' || in_array((string) $planNo, LicBonus::NON_PAR, true)) {
            return 0.0;
        }

        return round((float) $r['commission'] * LicBonus::RATE, 2);
    }

    /** One line per instalment that has fallen due: premium, commission, expected v. received bonus. */
    public static function register(Collection $rows): Collection
    {
        $plans = LicPolicy::query()->pluck('plan_no', 'id');

        return $rows->reject(fn ($r) => in_array($r['status'], [LicSchedule::UPCOMING, LicSchedule::BEFORE], true))
            ->map(function ($r) use ($plans) {
                $paid = $r['status'] === LicSchedule::PAID;
                $exp = $paid ? self::expectedBonus($r, $plans[$r['policy_id']] ?? null) : null;

                return $r + ['bonus_expected' => $exp, 'bonus_diff' => $paid ? round((float) $r['bonus'] - $exp, 2) : null];
            })->sortBy(fn ($r) => LicPolicyholderName::readable($r['holder']).'|'.$r['policy_no'].'|'.$r['due']->format('Ymd'))->values();
    }

    /* ---------------- controls ---------------- */

    /** Bonus on every bill v. 40% of first-year commission on participating plans in it. */
    public static function bonusCheck(): Collection
    {
        $bills = LicBill::query()->orderBy('bill_month')->orderBy('batch')->get();
        $lines = LicBillLine::query()->get()->groupBy('lic_bill_id');
        $plans = LicPolicy::query()->pluck('plan_no', 'id');

        return $bills->map(function (LicBill $b) use ($lines, $plans) {
            $ls = $lines[$b->id] ?? collect();
            $fy = $ls->filter(fn ($l) => $l->fy_ren === 'First Year');
            $par = $fy->reject(fn ($l) => in_array((string) ($plans[$l->lic_policy_id] ?? ''), LicBonus::NON_PAR, true));
            $expected = round($par->sum('commission') * LicBonus::RATE, 2);
            $diff = round($b->bonus - $expected, 2);

            return ['bill' => $b->label(), 'bill_id' => $b->id, 'processed_on' => $b->processed_on, 'fy_commission' => round($fy->sum('commission'), 2),
                'par_commission' => round($par->sum('commission'), 2), 'expected' => $expected, 'received' => round($b->bonus, 2), 'diff' => $diff,
                'policies' => $par->count(), 'flag' => abs($diff) > 1.0];
        })->filter(fn ($x) => $x['expected'] > 0 || $x['received'] > 0)->values();
    }

    /**
     * Commission % lower than an earlier instalment of the same policy in the same policy year,
     * and a table of every rate seen per plan and policy year.
     */
    public static function rateCheck(Collection $rows): array
    {
        $paid = $rows->where('status', LicSchedule::PAID)->filter(fn ($r) => $r['pct'] !== null)->sortBy(fn ($r) => $r['due']->format('Ymd'))->values();
        $flags = collect();
        foreach ($paid->groupBy(fn ($r) => $r['policy_id'].'|'.$r['policy_year']) as $g) {
            $best = null;
            foreach ($g as $r) {
                if ($best !== null && $r['pct'] < $best['pct'] - 0.01) {
                    $flags->push($r + ['earlier_pct' => $best['pct'], 'earlier_due' => $best['due'],
                        'short' => round($r['premium'] * ($best['pct'] - $r['pct']) / 100, 2)]);
                }
                if ($best === null || $r['pct'] > $best['pct']) {
                    $best = $r;
                }
            }
        }
        $table = $paid->groupBy(fn ($r) => ($r['plan_name'] ?: '–').'|'.$r['policy_year'])->map(function ($g, $k) {
            [$plan, $py] = explode('|', $k);

            return ['plan' => $plan, 'policy_year' => (int) $py, 'fy_ren' => $g->first()['fy_ren'],
                'rates' => $g->groupBy(fn ($r) => number_format($r['pct'], 2))->map(fn ($x) => $x->count())->sortKeys()->all(), 'count' => $g->count()];
        })->sortBy(fn ($x) => $x['plan'].'|'.str_pad((string) $x['policy_year'], 3, '0', STR_PAD_LEFT))->values();

        return ['flags' => $flags->values(), 'table' => $table];
    }

    /** Months between the first and the last bill with no commission bill at all. */
    public static function missingMonths(): array
    {
        $months = LicBill::query()->pluck('bill_month')->map(fn ($d) => Carbon::parse($d)->format('Y-m'))->unique()->sort()->values();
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

    /** TDS rate under sec. 194D for an individual agent on the credit date. */
    public static function tdsRate(Carbon $d): float
    {
        return $d->lt(Carbon::create(2025, 4, 1)) ? 5.0 : 2.0;
    }

    /** No TDS while a year's commission stays within this limit. */
    public static function tdsThreshold(string $fy): int
    {
        return (int) substr($fy, 3, 4) >= 2025 ? 20000 : 15000;
    }

    /** TDS per financial year (by bill processed date) v. the 194D rate in force. */
    public static function tdsCheck(): Collection
    {
        return LicBill::query()->get()->groupBy(fn ($b) => LicSchedule::fy($b->processed_on ?? $b->bill_month))
            ->map(function ($g, $fy) {
                $comm = round($g->sum('total_commission'), 2);
                $tds = round($g->sum('tds'), 2);
                $over = $comm > self::tdsThreshold($fy);
                $expected = $over ? round($g->sum(fn ($b) => $b->total_commission * self::tdsRate($b->processed_on ?? $b->bill_month) / 100), 0) : 0.0;
                $diff = round($tds - $expected, 2);

                return ['fy' => $fy, 'bills' => $g->count(), 'commission' => $comm, 'tds' => $tds,
                    'pct' => $comm > 0 ? round($tds / $comm * 100, 2) : null, 'rate' => implode(' / ', $g->map(fn ($b) => self::tdsRate($b->processed_on ?? $b->bill_month).'%')->unique()->sort()->values()->all()),
                    'threshold' => self::tdsThreshold($fy), 'expected' => $expected, 'diff' => $diff,
                    'flag' => abs($diff) > max(100, $expected * 0.05)];
            })->sortKeys()->values();
    }
}
