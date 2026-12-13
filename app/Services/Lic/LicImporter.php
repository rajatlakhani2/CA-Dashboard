<?php

namespace App\Services\Lic;

use App\Models\LicBill;
use App\Models\LicBillLine;
use App\Models\LicImport;
use App\Models\LicPolicy;
use App\Models\LicPolicyholder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saves commission bills (from Gmail or uploaded PDFs / ZIPs) into the LIC tables,
 * creates policies and policyholders it has not seen, and keeps each policy's
 * plan, term, premium and payment mode up to date.
 */
class LicImporter
{
    /** LIC plan (table) numbers → names. A "Policy Number … allotted for <plan>" mail overrides this per policy. */
    public const PLAN_NAMES = [
        '714' => 'New Endowment', '914' => 'New Endowment', '715' => 'New Jeevan Anand', '915' => 'New Jeevan Anand',
        '720' => 'New Money Back - 20 yrs', '920' => 'New Money Back - 20 yrs', '721' => 'New Money Back - 25 yrs', '921' => 'New Money Back - 25 yrs',
        '732' => "New Children's Money Back", '932' => "New Children's Money Back", '733' => 'Jeevan Lakshya', '933' => 'Jeevan Lakshya',
        '734' => 'Jeevan Tarun', '934' => 'Jeevan Tarun', '736' => 'Jeevan Labh', '936' => 'Jeevan Labh',
        '745' => 'Jeevan Umang', '945' => 'Jeevan Umang', '748' => 'Bima Shree', '948' => 'Bima Shree',
        '760' => 'Bima Jyoti', '860' => 'Bima Jyoti', '771' => 'Jeevan Utsav', '774' => 'Amritbaal', '768' => 'Jeevan Azad',
        '943' => 'Aadhaar Stambh', '944' => 'Aadhaar Shila', '947' => 'Jeevan Shiromani', '955' => 'New Jeevan Amar', '954' => 'New Tech-Term',
    ];

    /** @var array<int, true> policy ids touched in this run */
    private array $touched = [];

    /**
     * @return array{status: string, message: string, bill: ?LicBill}
     *   status: imported | duplicate | failed
     */
    public function importPdf(string $bytes, string $fileName, string $source = 'upload', ?string $ref = null): array
    {
        $ref ??= 'sha1:'.sha1($bytes);
        try {
            $parsed = LicBillParser::parse(LicPdfText::lines($bytes));
        } catch (\Throwable $e) {
            $this->log($source, $ref, $fileName, 'failed', $e->getMessage());

            return ['status' => 'failed', 'message' => $fileName.': '.$e->getMessage(), 'bill' => null];
        }

        $month = Carbon::create($parsed['year'], $parsed['month'], 1)->startOfDay();
        $existing = LicBill::query()
            ->where('agent_code', $parsed['agent_code'])
            ->whereDate('bill_month', $month)
            ->where('batch', $parsed['batch'])
            ->first();
        if ($existing) {
            $same = abs($existing->total_commission - $parsed['total_commission']) < 0.01 && $existing->lines()->count() === count($parsed['lines']);
            $msg = $same ? 'Already saved ('.$existing->label().').' : 'A different bill for '.$existing->label().' is already saved – kept the first one.';
            $this->log($source, $ref, $fileName, 'duplicate', $msg, $existing->id);

            return ['status' => 'duplicate', 'message' => $fileName.': '.$msg, 'bill' => $existing];
        }

        $bill = DB::transaction(function () use ($parsed, $month, $source, $fileName, $bytes) {
            $bill = LicBill::create([
                'agent_code' => $parsed['agent_code'], 'bill_month' => $month, 'batch' => $parsed['batch'],
                'processed_on' => $parsed['processed_on'], 'total_premium' => $parsed['total_premium'],
                'total_commission' => $parsed['total_commission'], 'bonus' => $parsed['bonus'], 'tds' => $parsed['tds'],
                'net_payable' => $parsed['net_payable'], 'source' => $source, 'file_name' => $fileName,
                'file_hash' => sha1($bytes), 'issues' => $parsed['issues'] ?: null,
            ]);
            foreach ($parsed['lines'] as $l) {
                $policy = LicPolicy::query()->firstOrCreate(['policy_no' => $l['policy_no']], [
                    'holder_name' => $l['holder_name'], 'plan_no' => $l['plan_no'], 'term' => $l['term'],
                    'commencement_date' => $l['risk_date'], 'premium' => $l['premium'], 'agent_code' => $parsed['agent_code'],
                    'plan_name' => self::PLAN_NAMES[$l['plan_no']] ?? null,
                ]);
                LicBillLine::create([
                    'lic_bill_id' => $bill->id, 'lic_policy_id' => $policy->id, 'holder_name' => $l['holder_name'],
                    'due_date' => $l['due_date'], 'risk_date' => $l['risk_date'], 'adj_date' => $l['adj_date'],
                    'premium' => $l['premium'], 'commission' => $l['commission'], 'policy_year' => $l['policy_year'],
                    'premium_type' => $l['premium_type'], 'fy_ren' => $l['fy_ren'],
                ]);
                $this->touched[$policy->id] = true;
            }

            return $bill;
        });
        LicBonus::allocate($bill);

        $note = $bill->issues ? ' Check: '.implode(' ', $bill->issues) : '';
        $this->log($source, $ref, $fileName, 'imported', count($parsed['lines']).' policy line(s) from '.$bill->label().'.'.$note, $bill->id);

        return ['status' => 'imported', 'message' => $fileName.': '.$bill->label().', '.count($parsed['lines']).' line(s).'.$note, 'bill' => $bill];
    }

    /** @return list<array{status: string, message: string}> */
    public function importZip(string $path, string $source = 'upload'): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return [['status' => 'failed', 'message' => 'The ZIP file could not be opened.']];
        }
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_ends_with(strtolower($name), '.pdf') && ! str_contains($name, '__MACOSX')) {
                $files[$name] = $zip->getFromIndex($i);
            }
        }
        $zip->close();
        ksort($files);

        return array_map(fn ($name) => $this->importPdf($files[$name], basename($name), $source), array_keys($files));
    }

    /** Plan names taken from "Policy Number 837195167 allotted for LIC's Bima Jyoti, …" mails. */
    public function applyAllotmentSubject(string $subject): bool
    {
        if (! preg_match("/Policy Number\s+(\d{8,10})\s+allotted\s*for\s*(?:LIC'?s\s*)?(.+?),\s*ACCESS/i", $subject, $m)) {
            return false;
        }
        $policy = LicPolicy::query()->where('policy_no', $m[1])->first();
        if ($policy && $policy->plan_name !== trim($m[2])) {
            $policy->update(['plan_name' => trim($m[2])]);
        }

        return (bool) $policy;
    }

    /** Re-work every policy this run touched (or all), then tidy auto-made policyholders. */
    public function finish(bool $all = false): void
    {
        $ids = $all ? LicPolicy::query()->pluck('id')->all() : array_keys($this->touched);
        $lastProcessed = LicBill::query()->max('processed_on');
        $lastProcessed = $lastProcessed ? Carbon::parse($lastProcessed) : Carbon::today();
        foreach (LicPolicy::query()->whereIn('id', $ids)->with('lines')->get() as $policy) {
            $this->refreshPolicy($policy, $lastProcessed);
        }
        $this->consolidateHolders();
        if ($all) {
            LicBill::query()->each(fn ($b) => LicBonus::allocate($b));
        }
        $this->touched = [];
    }

    public function refreshPolicy(LicPolicy $policy, Carbon $lastProcessed): void
    {
        $lines = $policy->lines->sortBy('due_date')->values();
        if ($lines->isEmpty()) {
            return;
        }
        $names = $lines->pluck('holder_name')->filter()->unique();
        $best = $names->sortByDesc(fn ($n) => [count(preg_split('/\s+/', str_replace(['/LA', '/LP'], '', $n))), strlen($n)])->first();
        $last = $lines->last();

        $updates = [
            'holder_name' => $best,
            'premium' => $last->premium,
            'commencement_date' => $last->risk_date ?? $policy->commencement_date,
        ];
        if ($policy->mode_source !== 'manual') {
            [$mode, $source] = self::inferMode($lines->pluck('due_date')->all(), $updates['commencement_date'], $lastProcessed);
            $updates['mode'] = $mode;
            $updates['mode_source'] = $source;
        }
        $oldName = $policy->holder_name;
        $policy->update($updates);

        if (! $policy->lic_policyholder_id) {
            $holder = self::findHolder($best) ?? LicPolicyholder::create(['name' => self::displayName($best)]);
            $policy->update(['lic_policyholder_id' => $holder->id]);
        } elseif ($oldName !== $best && ($holder = $policy->holder) && $holder->name === self::displayName($oldName) && ! self::holderHasDetails($holder)) {
            // the holder was named from an abbreviated bill line ("A P ABHANI") – use the fuller name now known
            $holder->update(['name' => self::displayName($best)]);
        }
    }

    /**
     * Payment mode from the gap between billed due dates. With only one instalment billed,
     * the shortest mode whose second due date would already have been billed is ruled out.
     *
     * @param  list<Carbon>  $dues
     * @return array{0: string, 1: string}
     */
    public static function inferMode(array $dues, ?Carbon $doc, Carbon $lastProcessed): array
    {
        $dues = collect($dues)->map(fn ($d) => Carbon::parse($d)->startOfMonth())->unique(fn ($d) => $d->format('Y-m'))->sort()->values();
        $gaps = [];
        for ($i = 1; $i < $dues->count(); $i++) {
            $gaps[] = $dues[$i - 1]->diffInMonths($dues[$i]);
        }
        $gaps = array_filter(array_map('intval', array_map('round', $gaps)), fn ($g) => $g > 0);
        if ($gaps) {
            $g = min($gaps);
            $mode = array_search($g, LicPolicy::MODES, true);

            return [$mode ?: 'Yearly', 'bills'];
        }
        $doc ??= $dues->first();
        foreach (LicPolicy::MODES as $mode => $months) {
            if ($doc->copy()->addMonthsNoOverflow($months)->gt($lastProcessed->copy()->subDays(10))) {
                return [$mode, 'assumed'];
            }
        }

        return ['Yearly', 'assumed'];
    }

    public static function nameKey(?string $name): string
    {
        $n = strtoupper(preg_replace('/\/L[AP]\b/i', ' ', (string) $name));
        $words = preg_split('/[\s\/.]+/', $n, -1, PREG_SPLIT_NO_EMPTY);
        sort($words);

        return implode(' ', $words);
    }

    public static function displayName(?string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $name));
    }

    private static function findHolder(string $name): ?LicPolicyholder
    {
        $key = self::nameKey($name);

        // also match names a merged policyholder was known by, so new policies go to the merged record
        return LicPolicyholder::query()->get()->first(fn ($h) => self::nameKey($h->name) === $key
            || collect($h->other_names ?? [])->contains(fn ($n) => self::nameKey((string) $n) === $key));
    }

    private static function holderHasDetails(LicPolicyholder $h): bool
    {
        return filled($h->mobile) || filled($h->email) || filled($h->dob) || filled($h->address) || filled($h->notes);
    }

    /** Merge auto-made policyholders whose names are the same words (e.g. "LAKHANI RAJAT VINOD" and "RAJAT VINOD LAKHANI"). */
    public function consolidateHolders(): void
    {
        $groups = LicPolicyholder::query()->orderBy('id')->get()->groupBy(fn ($h) => self::nameKey($h->name));
        foreach ($groups as $holders) {
            if ($holders->count() < 2) {
                continue;
            }
            $keep = $holders->first(fn ($h) => self::holderHasDetails($h)) ?? $holders->first();
            foreach ($holders as $h) {
                if ($h->id === $keep->id || self::holderHasDetails($h)) {
                    continue;
                }
                LicPolicy::query()->where('lic_policyholder_id', $h->id)->update(['lic_policyholder_id' => $keep->id]);
                $h->delete();
            }
        }
    }

    /** Whether a Gmail message (by UID) was already read. */
    public static function seen(string $source, string $ref): bool
    {
        return LicImport::query()->where('source', $source)->where('ref', $ref)->whereIn('status', ['imported', 'duplicate', 'skipped'])->exists();
    }

    private function log(string $source, string $ref, ?string $file, string $status, string $message, ?int $billId = null): void
    {
        LicImport::create(['source' => $source, 'ref' => $ref, 'file_name' => $file, 'status' => $status,
            'message' => mb_substr($message, 0, 500), 'lic_bill_id' => $billId]);
    }
}
