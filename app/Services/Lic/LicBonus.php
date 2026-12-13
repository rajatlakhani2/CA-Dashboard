<?php

namespace App\Services\Lic;

use App\Models\LicBill;
use App\Models\LicBillLine;
use App\Models\LicPolicy;

/**
 * LIC pays bonus commission as one amount per bill: 40% of the first-year commission
 * on participating plans. Non-participating plans (Bima Jyoti, Jeevan Azad, term plans …)
 * earn none. This credits each first-year line its share, so a client's or policy's
 * bonus can be shown. If a bill does not fit the 40% rule, its bonus is shared in
 * proportion to first-year commission; a bill with no first-year line keeps it unallocated.
 */
class LicBonus
{
    public const RATE = 0.40;

    /** Non-participating plan numbers (no bonus commission). */
    public const NON_PAR = ['760', '860', '768', '771', '774', '883', '859', '854', '855', '875', '876', '877', '878', '954', '955'];

    public static function allocate(LicBill $bill): void
    {
        $lines = LicBillLine::query()->withoutGlobalScopes()->where('lic_bill_id', $bill->id)->get();
        $planOf = LicPolicy::query()->withoutGlobalScopes()->whereIn('id', $lines->pluck('lic_policy_id'))->pluck('plan_no', 'id');
        $fy = $lines->filter(fn ($l) => $l->fy_ren === 'First Year' && $l->commission > 0);
        $eligible = $fy->reject(fn ($l) => in_array((string) ($planOf[$l->lic_policy_id] ?? ''), self::NON_PAR, true));
        $bonus = round((float) $bill->bonus, 2);

        $shares = [];
        if ($bonus > 0 && $eligible->isNotEmpty() && abs(round($eligible->sum('commission') * self::RATE, 2) - $bonus) <= 0.05) {
            foreach ($eligible as $l) {
                $shares[$l->id] = round($l->commission * self::RATE, 2);
            }
        } elseif ($bonus > 0) {
            $base = $eligible->isNotEmpty() ? $eligible : $fy;
            $sum = $base->sum('commission');
            foreach ($base as $l) {
                $shares[$l->id] = $sum > 0 ? round($bonus * $l->commission / $sum, 2) : 0.0;
            }
        }
        // put any rounding paisa on the largest share so lines add up to the bill
        if ($shares) {
            $diff = round($bonus - array_sum($shares), 2);
            if (abs($diff) > 0 && abs($diff) < 1) {
                $k = array_search(max($shares), $shares, true);
                $shares[$k] = round($shares[$k] + $diff, 2);
            }
        }
        foreach ($lines as $l) {
            $v = $shares[$l->id] ?? 0.0;
            if ((float) $l->bonus !== $v) {
                $l->bonus = $v;
                $l->saveQuietly();
            }
        }
        $left = round($bonus - array_sum($shares), 2);
        if ((float) $bill->bonus_unallocated !== $left) {
            $bill->bonus_unallocated = $left;
            $bill->saveQuietly();
        }
    }

    public static function allocateAll(): void
    {
        LicBill::query()->withoutGlobalScopes()->orderBy('id')->each(fn ($b) => self::allocate($b));
    }
}
