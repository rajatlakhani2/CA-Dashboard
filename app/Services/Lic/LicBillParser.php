<?php

namespace App\Services\Lic;

use Carbon\Carbon;

/**
 * Reads one LIC "Agency Commission Bill" (both the 2021 iText layout and the
 * current FPDF layout): month, batch, processed date, summary totals, bonus,
 * income-tax (TDS) recovery, net payable and every policy line of annexure-A.
 */
class LicBillParser
{
    private const NUM = '-?[\d,]*\.?\d+';

    private const SUMMARY = [
        'First Premium' => 'first_premium',
        'First Year Premium' => 'first_year',
        'Second Year Premium' => 'second_year',
        'Subsequent Year Premium' => 'subsequent',
        'Bonus Commission' => 'bonus',
        'Total Premium' => 'total',
    ];

    /** @param list<string> $lines */
    public static function parse(array $lines): array
    {
        $text = implode("\n", $lines);
        if (! preg_match('/Commission of (\d\d)\/(\d{4})\s*\((\d+)\w*\s*batch\)/', $text, $m)) {
            throw new \RuntimeException('This is not an LIC commission bill (bill month / batch not found).');
        }
        $bill = [
            'month' => (int) $m[1], 'year' => (int) $m[2], 'batch' => (int) $m[3],
            'agent_code' => preg_match('/LIC0\d{7}/', $text, $am) ? $am[0] : null,
            'processed_on' => null, 'summary' => [], 'tds' => 0.0, 'net_payable' => null, 'bonus' => 0.0,
            'total_premium' => 0.0, 'total_commission' => 0.0, 'lines' => [], 'issues' => [],
        ];
        if (preg_match('/Processed on (\d\d\/\d\d\/\d{4})/', $text, $p)) {
            $bill['processed_on'] = self::date($p[1]);
        }

        $lineRe = '/^\s*(?:\d+\s+)?(?<name>[A-Za-z][A-Za-z0-9 .\/&\'-]*?)\s+(?<pol>\d{8,10})\s+(?<plan>\d{2,4})-(?<term>\d{1,3})\s+'
            .'(?<due>\d\d\/\d\d\/\d{4})\s+(?<risk>\d\d\/\d\d\/\d{4})\s+(?<cbo>\S+)\s+(?<adj>\d\d\/\d\d\/\d{4})\s+'
            .'(?<prem>'.self::NUM.')\s+(?<comm>'.self::NUM.')\s*$/';

        foreach ($lines as $line) {
            $s = trim($line);
            foreach (self::SUMMARY as $label => $key) {
                if (preg_match('/^\d+\.?\s+'.$label.'/', $s)) {
                    preg_match_all('/'.self::NUM.'(?=\s|$)/', explode($label, $s, 2)[1], $nm);
                    $vals = array_values(array_filter($nm[0], fn ($v) => preg_match('/\d/', $v)));
                    if (count($vals) >= 2) {
                        $bill['summary'][$key] = [self::num($vals[count($vals) - 2]), self::num($vals[count($vals) - 1])];
                    }
                }
            }
            if (preg_match('/^\d+\.?\s+Income Tax(.*)$/', $s, $tm)) {
                preg_match_all('/'.self::NUM.'/', $tm[1], $nm);
                $bill['tds'] = self::num((string) end($nm[0]));
            }
            if (preg_match('/^\d+\.?\s+Net Payable/', $s)) {
                $tail = str_contains($s, ')') ? substr($s, strrpos($s, ')') + 1) : $s;
                preg_match_all('/'.self::NUM.'/', $tail, $nm);
                $bill['net_payable'] = self::num((string) end($nm[0]));
            }
            if (preg_match($lineRe, $line, $g)) {
                $due = self::date($g['due']);
                $risk = self::date($g['risk']);
                [$py, $type, $fyRen] = self::classify($due, $risk);
                $bill['lines'][] = [
                    'holder_name' => preg_replace('/\s+/', ' ', trim($g['name'])),
                    'policy_no' => $g['pol'], 'plan_no' => $g['plan'], 'term' => (int) $g['term'],
                    'due_date' => $due, 'risk_date' => $risk, 'adj_date' => self::date($g['adj']), 'cbo' => $g['cbo'],
                    'premium' => self::num($g['prem']), 'commission' => self::num($g['comm']),
                    'policy_year' => $py, 'premium_type' => $type, 'fy_ren' => $fyRen,
                ];
            }
        }

        $bill['bonus'] = $bill['summary']['bonus'][1] ?? 0.0;
        $bill['total_premium'] = $bill['summary']['total'][0] ?? 0.0;
        $bill['total_commission'] = $bill['summary']['total'][1] ?? 0.0;

        // checks: lines vs the bill's own grand total and category totals
        $lp = round(array_sum(array_column($bill['lines'], 'premium')), 2);
        $lc = round(array_sum(array_column($bill['lines'], 'commission')), 2);
        if (! $bill['lines']) {
            $bill['issues'][] = 'No policy lines could be read.';
        }
        if (preg_match('/Grand Totals?:?\s*Premium\s*:\s*('.self::NUM.'),?\s*Commission\s*:\s*('.self::NUM.')/', $text, $gt)) {
            if (abs($lp - self::num($gt[1])) > 0.5 || abs($lc - self::num($gt[2])) > 0.5) {
                $bill['issues'][] = "Policy lines add to {$lp} / {$lc}, the bill says {$gt[1]} / {$gt[2]}.";
            }
        } else {
            $bill['issues'][] = 'Grand total not found.';
        }
        if (abs($lc + $bill['bonus'] - $bill['total_commission']) > 0.5) {
            $bill['issues'][] = 'Policy commission plus bonus does not equal the bill total.';
        }

        return $bill;
    }

    /** Policy year from the risk date, and LIC's commission category. */
    public static function classify(Carbon $due, Carbon $risk): array
    {
        $months = ($due->year - $risk->year) * 12 + ($due->month - $risk->month) - ($due->day < $risk->day ? 1 : 0);
        $py = intdiv(max(0, $months), 12) + 1;
        if ($due->isSameDay($risk)) {
            return [$py, 'First Premium', 'First Year'];
        }
        if ($py === 1) {
            return [$py, 'First Year', 'First Year'];
        }
        if ($py <= 3) {
            return [$py, 'Second/Third Year', 'Renewal'];
        }

        return [$py, 'Subsequent Year', 'Renewal'];
    }

    private static function num(string $s): float
    {
        $s = str_replace(',', '', trim($s));

        return $s === '' || $s === '-' ? 0.0 : (float) $s;
    }

    private static function date(string $dmy): Carbon
    {
        return Carbon::createFromFormat('d/m/Y', $dmy)->startOfDay();
    }
}
