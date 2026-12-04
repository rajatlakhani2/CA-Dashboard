<?php

namespace App\Support\Compliance;

use Illuminate\Support\Carbon;

/**
 * Statutory due dates by registration (India, checked Dec 2026 for FY 2026-27).
 *
 * Each item lists its due dates for one financial year (April–March), as
 * [period label, due date]. Dates that fall on a holiday are kept as the law states them.
 *
 * Sources: GST (GSTR-1 11th / QRMP 13th; GSTR-3B 20th / QRMP 22nd (Category X, incl. Gujarat)
 * or 24th (Category Y); PMT-06 25th; CMP-08 18th; GSTR-4 30 Apr; GSTR-9 31 Dec),
 * TDS deposit 7th (March: 30 Apr), TDS statements 31 Jul / 31 Oct / 31 Jan / 31 May,
 * PF & ESI 15th, advance tax 15 Jun / 15 Sep / 15 Dec / 15 Mar, ITR 31 Jul (ITR-1/2),
 * 31 Aug (non-audit business, Finance Act 2026), tax audit report 30 Sep, audit ITR 31 Oct,
 * transfer pricing 30 Nov, company ROC (AGM by 30 Sep: ADT-1 14 Oct, AOC-4 30 Oct,
 * MGT-7 29 Nov; DPT-3 30 Jun; MSME-1 30 Apr & 31 Oct), LLP Form 11 30 May, Form 8 30 Oct.
 */
class ComplianceCatalog
{
    public const CODE_PREFIX = 'CC_';

    /** Registration groups shown on the client's compliance form. */
    public const GROUPS = [
        'gst' => [
            'label' => 'GST',
            'type' => 'radio',
            'options' => [
                '' => 'Not registered',
                'gst_monthly' => 'Monthly (GSTR-1 on 11th, GSTR-3B on 20th)',
                'gst_qrmp' => 'Quarterly – QRMP (GSTR-1 on 13th, 3B on 22nd/24th, PMT-06 on 25th)',
                'gst_composition' => 'Composition (CMP-08 quarterly, GSTR-4 yearly)',
            ],
        ],
        'gst_extra' => [
            'label' => 'GST yearly',
            'type' => 'check',
            'options' => ['gst_annual' => 'GSTR-9 annual return (31 Dec)'],
        ],
        'tds' => [
            'label' => 'TDS / payroll',
            'type' => 'check',
            'options' => [
                'tds' => 'TDS (deposit on 7th, quarterly returns)',
                'pf' => 'PF (ECR on 15th)',
                'esi' => 'ESI (15th)',
            ],
        ],
        'it' => [
            'label' => 'Income tax',
            'type' => 'check',
            'options' => ['advance_tax' => 'Advance tax (15 Jun, Sep, Dec, Mar)'],
        ],
        'itr' => [
            'label' => 'Income-tax return',
            'type' => 'radio',
            'options' => [
                '' => 'Not handled',
                'itr_individual' => 'ITR-1 / ITR-2 (31 Jul)',
                'itr_business' => 'Business, no audit (31 Aug)',
                'itr_audit' => 'Tax audit (report 30 Sep, ITR 31 Oct)',
                'itr_tp' => 'Transfer pricing (30 Nov)',
            ],
        ],
        'roc' => [
            'label' => 'ROC',
            'type' => 'radio',
            'options' => [
                '' => 'Not handled',
                'roc_company' => 'Company (ADT-1, AOC-4, MGT-7, DPT-3)',
                'roc_llp' => 'LLP (Form 11, Form 8)',
            ],
        ],
        'roc_extra' => [
            'label' => 'ROC extra',
            'type' => 'check',
            'options' => ['msme1' => 'MSME-1 half-yearly (30 Apr, 31 Oct)'],
        ],
    ];

    /**
     * Filing items each registration creates: code => [name, rule].
     * The name is the Service name; the rule turns a financial year into due dates.
     */
    public static function itemsFor(string $registration, array $opts = []): array
    {
        $qrmp3b = ($opts['gst_state_group'] ?? 'X') === 'Y' ? 24 : 22;

        return match ($registration) {
            'gst_monthly' => ['GSTR1_M' => 'GSTR-1 (monthly)', 'GSTR3B_M' => 'GSTR-3B (monthly)'],
            'gst_qrmp' => ['GSTR1_Q' => 'GSTR-1 (QRMP quarterly)', 'GSTR3B_Q'.$qrmp3b => 'GSTR-3B (QRMP quarterly)', 'PMT06' => 'PMT-06 GST payment (QRMP)'],
            'gst_composition' => ['CMP08' => 'CMP-08 (composition)', 'GSTR4' => 'GSTR-4 (composition annual)'],
            'gst_annual' => ['GSTR9' => 'GSTR-9 annual return'],
            'tds' => ['TDS_PAY' => 'TDS deposit', 'TDS_RET' => 'TDS return (24Q/26Q)'],
            'pf' => ['PF' => 'PF ECR'],
            'esi' => ['ESI' => 'ESI contribution'],
            'advance_tax' => ['ADV_TAX' => 'Advance tax'],
            'itr_individual' => ['ITR_JUL' => 'Income-tax return (ITR-1/2)'],
            'itr_business' => ['ITR_AUG' => 'Income-tax return (business, no audit)'],
            'itr_audit' => ['TAR' => 'Tax audit report', 'ITR_OCT' => 'Income-tax return (audit)'],
            'itr_tp' => ['TAR' => 'Tax audit report', 'TP_REPORT' => 'Transfer pricing report (3CEB)', 'ITR_NOV' => 'Income-tax return (transfer pricing)'],
            'roc_company' => ['ADT1' => 'ADT-1 auditor appointment', 'AOC4' => 'AOC-4 financial statements', 'MGT7' => 'MGT-7 annual return', 'DPT3' => 'DPT-3 return of deposits'],
            'roc_llp' => ['LLP11' => 'LLP Form 11 annual return', 'LLP8' => 'LLP Form 8 accounts'],
            'msme1' => ['MSME1' => 'MSME-1 half-yearly return'],
            default => [],
        };
    }

    /** Service code for an item in one workspace (codes are unique across workspaces). */
    public static function serviceCode(string $item, ?int $orgId): string
    {
        return self::CODE_PREFIX.$item.'_'.($orgId ?? 0);
    }

    /** Frequency label stored on the Service (for display). */
    public static function frequency(string $item): string
    {
        return match (true) {
            in_array($item, ['GSTR1_M', 'GSTR3B_M', 'TDS_PAY', 'PF', 'ESI', 'PMT06'], true) => 'Monthly',
            in_array($item, ['GSTR1_Q', 'GSTR3B_Q22', 'GSTR3B_Q24', 'CMP08', 'TDS_RET', 'ADV_TAX'], true) => 'Quarterly',
            in_array($item, ['MSME1'], true) => 'Half-Yearly',
            default => 'Annually',
        };
    }

    /**
     * Due dates for one item in the financial year starting 1 April $fyStart.
     *
     * @return list<array{0: string, 1: Carbon}>
     */
    public static function datesFor(string $item, int $fyStart): array
    {
        $tz = 'Asia/Kolkata';
        $d = fn (int $y, int $m, int $day) => Carbon::create($y, $m, 1, 0, 0, 0, $tz)->day(min($day, Carbon::create($y, $m, 1, 0, 0, 0, $tz)->daysInMonth));
        $months = []; // the 12 months of the FY: [year, month]
        for ($i = 0; $i < 12; $i++) {
            $c = Carbon::create($fyStart, 4, 1, 0, 0, 0, $tz)->addMonths($i);
            $months[] = [$c->year, $c->month];
        }
        $label = fn (int $y, int $m) => Carbon::create($y, $m, 1, 0, 0, 0, $tz)->format('M Y');
        $next = fn (int $y, int $m, int $day) => $m === 12 ? $d($y + 1, 1, $day) : $d($y, $m + 1, $day);
        $quarters = [ // [label, last month year, last month]
            ['Q1 (Apr–Jun '.$fyStart.')', $fyStart, 6], ['Q2 (Jul–Sep '.$fyStart.')', $fyStart, 9],
            ['Q3 (Oct–Dec '.$fyStart.')', $fyStart, 12], ['Q4 (Jan–Mar '.($fyStart + 1).')', $fyStart + 1, 3],
        ];
        $fy = 'FY '.$fyStart.'-'.substr((string) ($fyStart + 1), 2);
        $prevFy = 'FY '.($fyStart - 1).'-'.substr((string) $fyStart, 2);
        $monthly = fn (int $day) => array_map(fn ($ym) => [$label(...$ym), $next($ym[0], $ym[1], $day)], $months);
        $quarterly = fn (int $day) => array_map(fn ($q) => [$q[0], $next($q[1], $q[2], $day)], $quarters);

        return match ($item) {
            'GSTR1_M' => $monthly(11),
            'GSTR3B_M' => $monthly(20),
            'GSTR1_Q' => $quarterly(13),
            'GSTR3B_Q22' => $quarterly(22),
            'GSTR3B_Q24' => $quarterly(24),
            'PMT06' => array_values(array_map(fn ($ym) => [$label(...$ym), $next($ym[0], $ym[1], 25)],
                array_filter($months, fn ($ym) => ! in_array($ym[1], [6, 9, 12, 3], true)))),
            'CMP08' => $quarterly(18),
            'GSTR4' => [[$prevFy, $d($fyStart, 4, 30)]],
            'GSTR9' => [[$prevFy, $d($fyStart, 12, 31)]],
            'TDS_PAY' => array_map(fn ($ym) => [$label(...$ym), $ym[1] === 3 ? $d($ym[0], 4, 30) : $next($ym[0], $ym[1], 7)], $months),
            'TDS_RET' => [
                [$quarters[0][0], $d($fyStart, 7, 31)], [$quarters[1][0], $d($fyStart, 10, 31)],
                [$quarters[2][0], $d($fyStart + 1, 1, 31)], [$quarters[3][0], $d($fyStart + 1, 5, 31)],
            ],
            'PF', 'ESI' => $monthly(15),
            'ADV_TAX' => [
                ['1st instalment (15%) '.$fy, $d($fyStart, 6, 15)], ['2nd instalment (45%) '.$fy, $d($fyStart, 9, 15)],
                ['3rd instalment (75%) '.$fy, $d($fyStart, 12, 15)], ['4th instalment (100%) '.$fy, $d($fyStart + 1, 3, 15)],
            ],
            'ITR_JUL' => [[$prevFy, $d($fyStart, 7, 31)]],
            'ITR_AUG' => [[$prevFy, $d($fyStart, 8, 31)]],
            'TAR' => [[$prevFy, $d($fyStart, 9, 30)]],
            'ITR_OCT' => [[$prevFy, $d($fyStart, 10, 31)]],
            'TP_REPORT', 'ITR_NOV' => [[$prevFy, $d($fyStart, 11, 30)]],
            'ADT1' => [[$prevFy.' AGM', $d($fyStart, 10, 14)]],
            'AOC4' => [[$prevFy, $d($fyStart, 10, 30)]],
            'MGT7' => [[$prevFy, $d($fyStart, 11, 29)]],
            'DPT3' => [[$prevFy, $d($fyStart, 6, 30)]],
            'LLP11' => [[$prevFy, $d($fyStart, 5, 30)]],
            'LLP8' => [[$prevFy, $d($fyStart, 10, 30)]],
            'MSME1' => [['Oct '.($fyStart - 1).'–Mar '.$fyStart, $d($fyStart, 4, 30)], ['Apr–Sep '.$fyStart, $d($fyStart, 10, 31)]],
            default => [],
        };
    }

    /**
     * Monthly WhatsApp "send us your data" reminders that go with each registration:
     * key => [title, send day, deadline day, months (null = every month), message EN, message GU].
     */
    public static function dataReminders(): array
    {
        return [
            'gst_monthly' => ['GST data (sales & purchase)', 1, 5, null],
            'gst_qrmp' => ['GST data for quarterly return (QRMP)', 1, 7, [4, 7, 10, 1]],
            'gst_qrmp_pmt' => ['GST monthly tax payment (PMT-06)', 15, 22, [5, 6, 8, 9, 11, 12, 2, 3]],
            'gst_composition' => ['GST composition data (CMP-08)', 1, 10, [4, 7, 10, 1]],
            'tds' => ['TDS details for deposit', 1, 4, null],
            'pf_esi' => ['Salary & attendance data for PF/ESI', 1, 8, null],
            'advance_tax' => ['Advance tax estimate', 1, 8, [6, 9, 12, 3]],
        ];
    }

    /** Which data-reminder keys a set of registrations needs. */
    public static function reminderKeysFor(array $regs): array
    {
        $keys = [];
        foreach ($regs as $r) {
            match ($r) {
                'gst_monthly' => $keys[] = 'gst_monthly',
                'gst_qrmp' => array_push($keys, 'gst_qrmp', 'gst_qrmp_pmt'),
                'gst_composition' => $keys[] = 'gst_composition',
                'tds' => $keys[] = 'tds',
                'pf', 'esi' => $keys[] = 'pf_esi',
                'advance_tax' => $keys[] = 'advance_tax',
                default => null,
            };
        }

        return array_values(array_unique($keys));
    }

    public static function allRegistrationKeys(): array
    {
        $keys = [];
        foreach (self::GROUPS as $g) {
            foreach (array_keys($g['options']) as $k) {
                if ($k !== '') {
                    $keys[] = $k;
                }
            }
        }

        return $keys;
    }

    /** Financial year that contains a date (start year). */
    public static function fyStartOf(Carbon $date): int
    {
        return $date->month >= 4 ? $date->year : $date->year - 1;
    }
}
