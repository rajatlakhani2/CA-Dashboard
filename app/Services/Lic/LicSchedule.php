<?php

namespace App\Services\Lic;

use App\Models\LicBill;
use App\Models\LicPolicy;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Every instalment of every policy: the ones LIC has billed (paid), and the ones
 * the payment mode says should have fallen due but no bill shows (not paid till date),
 * plus the next few that are coming up.
 */
class LicSchedule
{
    public const PAID = 'Paid';
    public const DUE = 'Due – in grace';
    public const NOT_PAID = 'Not paid till date';
    public const NO_MAIL = 'No bill mail that month';
    public const UPCOMING = 'Upcoming';
    public const BEFORE = 'Before records';

    public const STATUSES = [self::PAID, self::DUE, self::NOT_PAID, self::NO_MAIL, self::UPCOMING, self::BEFORE];

    private ?Carbon $firstBill = null;

    private ?Carbon $lastProcessed = null;

    private ?Carbon $lastBillMonth = null;

    /** @var array<string, true> months (Y-m) that have at least one bill */
    private array $billMonths = [];

    public function __construct(private ?Carbon $asOf = null, private int $aheadMonths = 3)
    {
        $this->asOf ??= Carbon::today();
        $bills = LicBill::query()->get(['bill_month', 'processed_on']);
        $this->firstBill = $bills->min('bill_month') ? Carbon::parse($bills->min('bill_month'))->startOfMonth() : null;
        $this->lastProcessed = $bills->max('processed_on') ? Carbon::parse($bills->max('processed_on')) : null;
        $this->lastBillMonth = $bills->max('bill_month') ? Carbon::parse($bills->max('bill_month'))->startOfMonth() : null;
        foreach ($bills as $b) {
            $this->billMonths[$b->bill_month->format('Y-m')] = true;
        }
    }

    public function asOf(): Carbon
    {
        return $this->asOf->copy();
    }

    /** @param Collection<int, LicPolicy> $policies (with lines.bill and holder loaded) */
    public function forPolicies(Collection $policies): Collection
    {
        return $policies->flatMap(fn (LicPolicy $p) => $this->forPolicy($p))->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function forPolicy(LicPolicy $p): Collection
    {
        $rows = collect();
        $lines = $p->lines->sortBy('due_date')->values();
        $months = $p->modeMonths();
        $doc = $p->commencement_date ?? $lines->first()?->risk_date;
        $grace = LicSettings::graceDays($p->mode);

        $byMonth = $lines->groupBy(fn ($l) => $l->due_date->format('Y-m'));
        $used = [];

        if ($doc && $months) {
            $end = $doc->copy()->addYearsNoOverflow(max(1, (int) $p->term));
            $horizon = $this->asOf->copy()->addMonthsNoOverflow($this->aheadMonths);
            for ($k = 0; ; $k++) {
                $due = $doc->copy()->addMonthsNoOverflow($k * $months);
                if ($due->gte($end) || $due->gt($horizon)) {
                    break;
                }
                $key = $due->format('Y-m');
                if (isset($byMonth[$key])) {
                    foreach ($byMonth[$key] as $line) {
                        $rows->push($this->paidRow($p, $line, $k + 1, $grace));
                    }
                    $used[$key] = true;

                    continue;
                }
                $rows->push($this->unpaidRow($p, $due, $k + 1, $grace));
            }
            if ($p->status !== 'active') {
                $rows = $rows->reject(fn ($r) => in_array($r['status'], [self::UPCOMING, self::DUE], true))->values();
            }
        }
        // billed instalments that do not fit the payment mode (mode changed, revival, …)
        foreach ($byMonth as $key => $group) {
            if (! isset($used[$key])) {
                foreach ($group as $line) {
                    $rows->push($this->paidRow($p, $line, null, $grace));
                }
            }
        }

        return $rows->sortBy(fn ($r) => $r['due']->format('Ymd'))->values();
    }

    private function base(LicPolicy $p, Carbon $due, ?int $inst): array
    {
        $doc = $p->commencement_date ?? $due;
        [$py, $type, $fyRen] = LicBillParser::classify($due, $doc);

        return [
            'policy_id' => $p->id, 'policy_no' => $p->policy_no, 'holder_id' => $p->lic_policyholder_id,
            'holder' => $p->holder?->name ?? $p->holder_name, 'plan' => $p->planLabel(), 'plan_name' => $p->plan_name,
            'mode' => $p->mode, 'inst' => $inst, 'due' => $due->copy(), 'fy' => self::fy($due), 'quarter' => self::quarter($due),
            'policy_year' => $py, 'fy_ren' => $fyRen, 'premium_type' => $type,
        ];
    }

    private function paidRow(LicPolicy $p, $line, ?int $inst, int $grace): array
    {
        $row = $this->base($p, $line->due_date, $inst);
        $delay = $line->adj_date ? (int) $line->due_date->diffInDays($line->adj_date, false) : null;

        return $row + [
            'status' => self::PAID,
            'timing' => $delay === null ? null : ($delay <= $grace ? 'Within grace' : 'Late'),
            'paid_on' => $line->adj_date, 'delay' => $delay,
            'premium' => $line->premium, 'commission' => $line->commission, 'bonus' => (float) $line->bonus,
            'pct' => $line->premium > 0 ? round($line->commission / $line->premium * 100, 2) : null,
            'pct_total' => $line->premium > 0 ? round(($line->commission + $line->bonus) / $line->premium * 100, 2) : null,
            'premium_type' => $line->premium_type ?: $row['premium_type'], 'fy_ren' => $line->fy_ren ?: $row['fy_ren'],
            'policy_year' => $line->policy_year ?: $row['policy_year'],
            'bill' => $line->bill?->label(), 'bill_id' => $line->lic_bill_id, 'processed_on' => $line->bill?->processed_on,
            'off_schedule' => $inst === null,
        ];
    }

    private function unpaidRow(LicPolicy $p, Carbon $due, int $inst, int $grace): array
    {
        $row = $this->base($p, $due, $inst);
        $graceEnd = $due->copy()->addDays($grace);
        if ($this->firstBill && $due->lt($this->firstBill)) {
            $status = self::BEFORE;
        } elseif ($due->gt($this->asOf)) {
            $status = self::UPCOMING;
        } elseif ($this->asOf->lte($graceEnd)) {
            $status = self::DUE;
        } else {
            // grace period is over and no bill carries it. If no bill mail at all reached us for
            // that month or the next (a gap in the records), say so instead of "not paid".
            $m0 = $due->copy()->startOfMonth();
            $m1 = $m0->copy()->addMonthNoOverflow();
            $gap = ! isset($this->billMonths[$m0->format('Y-m')]) && ! isset($this->billMonths[$m1->format('Y-m')])
                && $this->lastBillMonth && $m1->lt($this->lastBillMonth);
            $status = $gap ? self::NO_MAIL : self::NOT_PAID;
        }

        return $row + [
            'status' => $status, 'timing' => null, 'paid_on' => null,
            'delay' => $status === self::NOT_PAID || $status === self::DUE ? (int) $due->diffInDays($this->asOf, false) : null,
            'premium' => $p->premium, 'commission' => null, 'bonus' => null, 'pct' => null, 'pct_total' => null, 'grace_end' => $graceEnd,
            'bill' => null, 'bill_id' => null, 'processed_on' => null, 'off_schedule' => false,
        ];
    }

    public static function fy(Carbon $d): string
    {
        $y = $d->month >= 4 ? $d->year : $d->year - 1;

        return 'FY '.$y.'-'.substr((string) ($y + 1), 2);
    }

    public static function quarter(Carbon $d): string
    {
        return self::fy($d).' Q'.(intdiv(($d->month + 8) % 12, 3) + 1);
    }

    /**
     * Totals for a set of instalment rows: premium paid, commission, commission %,
     * on-time count, late count, not-paid count.
     */
    public static function summarise(Collection $rows): array
    {
        $paid = $rows->where('status', self::PAID);
        $prem = round($paid->sum('premium'), 2);
        $comm = round($paid->sum('commission'), 2);
        $bonus = round($paid->sum('bonus'), 2);

        return [
            'instalments' => $rows->count(),
            'paid' => $paid->count(),
            'within_grace' => $paid->where('timing', 'Within grace')->count(),
            'late' => $paid->where('timing', 'Late')->count(),
            'not_paid' => $rows->where('status', self::NOT_PAID)->count(),
            'no_mail' => $rows->where('status', self::NO_MAIL)->count(),
            'due' => $rows->where('status', self::DUE)->count(),
            'upcoming' => $rows->where('status', self::UPCOMING)->count(),
            'not_paid_premium' => round($rows->where('status', self::NOT_PAID)->sum('premium'), 2),
            'premium' => $prem,
            'commission' => $comm,
            'fy_commission' => round($paid->where('fy_ren', 'First Year')->sum('commission'), 2),
            'renewal_commission' => round($paid->where('fy_ren', 'Renewal')->sum('commission'), 2),
            'pct' => $prem > 0 ? round($comm / $prem * 100, 2) : null,
            'bonus' => $bonus,
            'total' => round($comm + $bonus, 2),
            'pct_total' => $prem > 0 ? round(($comm + $bonus) / $prem * 100, 2) : null,
            'on_time_pct' => $paid->count() ? round($paid->where('timing', 'Within grace')->count() / $paid->count() * 100) : null,
        ];
    }
}
