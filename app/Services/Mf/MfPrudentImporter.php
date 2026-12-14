<?php

namespace App\Services\Mf;

use App\Models\MfBill;
use App\Models\MfClawback;
use App\Models\MfClient;
use App\Models\MfTrailLine;
use App\Services\Lic\LicImporter;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads Prudent Partner Desk "Commission Deal Slip" exports (transaction-wise CSV):
 *  - one month's Export CSV, or
 *  - the combined file of many bills (blocks headed "#BILL,billId,MON-YY,amount,brokerCode,payee,bank,chequeNo,…"),
 *  - plain or gzip-compressed (.csv.gz).
 * Each bill is saved once (by Prudent's bill id, or by content for a single CSV).
 */
class MfPrudentImporter
{
    private const AMCS = ['Aditya Birla Sun Life', 'ICICI Prudential', 'Nippon India', 'Motilal Oswal', 'Mirae Asset', 'Franklin India', 'Franklin',
        'Canara Robeco', 'Parag Parikh', 'Invesco India', 'PGIM India', 'Mahindra Manulife', 'Baroda BNP Paribas', 'Bank of India', 'WhiteOak Capital',
        'Bajaj Finserv', 'Old Bridge', 'Union', 'LIC MF', 'HDFC', 'SBI', 'UTI', 'Axis', 'Tata', 'DSP', 'Kotak', 'Bandhan', 'IDFC', 'Quant', 'Edelweiss',
        'Sundaram', 'HSBC', 'JM', 'ITI', 'Quantum', 'Navi', 'Groww', 'Zerodha', 'Samco', 'Helios', 'NJ', '360 ONE', 'Shriram', 'Taurus', 'Trust'];

    /** @var array<string,int> name key → client id */
    private array $clients = [];

    private ?int $org;

    public function __construct()
    {
        $this->org = OrganizationContext::id();
    }

    /** @return array{bills:int, skipped:int, lines:int, clawbacks:int, months:array, messages:array} */
    public function import(string $raw, string $fileName = 'upload.csv', ?int $userId = null): array
    {
        @set_time_limit(600);
        @ini_set('memory_limit', '512M');
        if (str_starts_with($raw, "\x1f\x8b")) {
            $raw = (string) @gzdecode($raw);
        }
        $raw = str_replace("\r", '', ltrim($raw, "\xEF\xBB\xBF"));
        $out = ['bills' => 0, 'skipped' => 0, 'lines' => 0, 'clawbacks' => 0, 'months' => [], 'messages' => []];
        if (trim($raw) === '') {
            $out['messages'][] = 'The file is empty or could not be read.';

            return $out;
        }
        $this->loadClients();

        foreach ($this->blocks($raw) as [$meta, $body]) {
            $res = $this->importBlock($meta, $body, $fileName, $userId);
            if ($res === null) {
                $out['skipped']++;

                continue;
            }
            if (is_string($res)) {
                $out['messages'][] = $res;

                continue;
            }
            $out['bills']++;
            $out['lines'] += $res['lines'];
            $out['clawbacks'] += $res['clawbacks'];
            $out['months'][] = $res['month'];
        }

        return $out;
    }

    /** Yields [meta|null, body] per bill without copying the whole file. */
    private function blocks(string &$raw): \Generator
    {
        if (! str_contains($raw, "\n#BILL,") && ! str_starts_with($raw, '#BILL,')) {
            yield [null, $raw];

            return;
        }
        $pos = str_starts_with($raw, '#BILL,') ? 0 : strpos($raw, "\n#BILL,") + 1;
        while ($pos !== false && $pos < strlen($raw)) {
            $next = strpos($raw, "\n#BILL,", $pos + 6);
            $chunk = substr($raw, $pos + 6, ($next === false ? strlen($raw) : $next) - $pos - 6);
            [$head, $body] = array_pad(explode("\n", $chunk, 2), 2, '');
            unset($chunk);
            $c = str_getcsv($head);
            $body = preg_replace('/^#END\s*$/m', '', $body);
            yield [['bill_ref' => trim($c[0] ?? ''), 'month' => trim($c[1] ?? ''), 'amount' => isset($c[2]) && $c[2] !== '' ? (float) $c[2] : null,
                'broker_code' => $c[3] ?? null, 'payee' => $c[4] ?? null, 'bank' => $c[5] ?? null, 'cheque' => $c[6] ?? null], $body];
            $pos = $next === false ? false : $next + 1;
        }
    }

    /** Parse the sections of one deal slip. @return array{trail:list<array>, claw:list<array>} */
    public static function parseDealSlip(string $body): array
    {
        $trail = $claw = [];
        $section = null;
        $cols = null;
        foreach (explode("\n", $body) as $line) {
            $t = trim($line);
            if ($t === '') {
                continue;
            }
            if (preg_match('/^Trail Details/i', $t)) {
                [$section, $cols] = ['trail', null];

                continue;
            }
            if (preg_match('/^Claw\s*Back/i', $t)) {
                [$section, $cols] = ['claw', null];

                continue;
            }
            $r = str_getcsv($line);
            if (strcasecmp(trim($r[0] ?? ''), 'Folio No') === 0) {
                $cols = array_map(fn ($h) => strtolower(trim($h)), $r);
                $section ??= in_array('claw back', $cols, true) ? 'claw' : 'trail';

                continue;
            }
            if (! $cols || count($r) < count($cols) - 1) {
                continue;
            }
            $row = array_combine($cols, array_slice(array_pad($r, count($cols), ''), 0, count($cols)));
            $get = fn (string $k) => trim((string) ($row[$k] ?? ''));
            if ($section === 'claw') {
                $claw[] = ['folio' => $get('folio no'), 'tran_date' => self::date($get('tran date')), 'redeemed_on' => self::date($get('red. tran date')),
                    'client_name' => self::clean($get('client')), 'scheme' => self::clean($get('scheme')), 'units' => self::num($get('red units')),
                    'tran_type' => $get('tran type'), 'amount' => self::num($get('claw back'))];
            } else {
                $trail[] = ['folio' => $get('folio no'), 'family' => self::clean(preg_replace('/\s+Family$/i', '', $get('sub group'))),
                    'client_name' => self::clean($get('client')), 'scheme' => self::clean($get('scheme')), 'tran_type' => $get('tran type'),
                    'tran_date' => self::date($get('tran date')), 'tran_amount' => self::num($get('amount')), 'date_from' => self::date($get('date from')),
                    'date_to' => self::date($get('date to')), 'days' => (int) $get('days') ?: null, 'avg_assets' => self::num($get('avgassets')),
                    'rate' => self::num($get('net brokerage rate %')), 'brokerage' => self::num($get('brok amt')), 'pay_type' => $get('pay. type') ?: null];
            }
        }

        return ['trail' => $trail, 'claw' => $claw];
    }

    /** @return array|string|null  array on success, string = message, null = already saved */
    private function importBlock(?array $meta, string $body, string $fileName, ?int $userId)
    {
        $hash = hash('sha256', trim($body));
        $parsed = self::parseDealSlip($body);
        $trail = $parsed['trail'];
        $claw = $parsed['claw'];

        if ($meta && preg_match('/^([A-Z]{3})-(\d{2})$/i', $meta['month'], $m)) {
            $month = Carbon::createFromFormat('M-y-d', ucfirst(strtolower($m[1])).'-'.$m[2].'-01')->startOfMonth();
        } else {
            $to = collect($trail)->pluck('date_to')->filter()->max();
            if (! $to) {
                return 'A file had no trail lines that could be read – is it the transaction-wise Commission Deal Slip CSV?';
            }
            $month = Carbon::parse($to)->addMonthNoOverflow()->startOfMonth();
        }
        $ref = $meta['bill_ref'] ?? '' ?: 'csv-'.substr($hash, 0, 20);

        if (MfBill::query()->where('bill_ref', $ref)->exists() || MfBill::query()->where('content_hash', $hash)->where('line_count', '>', 0)->exists()) {
            return null;
        }
        // a single month's CSV for a month already loaded from Prudent's full history
        if (! $meta && MfBill::query()->whereDate('pay_month', $month)->where('trail_total', round(array_sum(array_column($trail, 'brokerage')), 2))->exists()) {
            return null;
        }

        return DB::transaction(function () use ($meta, $trail, $claw, $month, $ref, $hash, $fileName, $userId) {
            $bill = MfBill::create([
                'source' => 'prudent', 'bill_ref' => $ref, 'pay_month' => $month->toDateString(), 'amount' => $meta['amount'] ?? null,
                'broker_code' => $meta['broker_code'] ?? null, 'payee' => $meta['payee'] ?? null, 'bank_name' => $meta['bank'] ?? null,
                'cheque_no' => $meta['cheque'] ?? null, 'trail_total' => round(array_sum(array_column($trail, 'brokerage')), 2),
                'clawback_total' => round(array_sum(array_column($claw, 'amount')), 2),
                'avg_assets_total' => round(array_sum(array_column($trail, 'avg_assets')), 2), 'line_count' => count($trail),
                'period_from' => collect($trail)->pluck('date_from')->filter()->min(), 'period_to' => collect($trail)->pluck('date_to')->filter()->max(),
                'content_hash' => $hash, 'file_name' => mb_substr($fileName, 0, 250), 'imported_by' => $userId,
            ]);
            $base = ['organization_id' => $this->org, 'mf_bill_id' => $bill->id, 'pay_month' => $month->toDateString()];
            foreach (array_chunk($trail, 500) as $chunk) {
                MfTrailLine::insert(array_map(fn ($r) => $base + $r + ['amc' => self::amc($r['scheme']),
                    'mf_client_id' => $this->clientId($r['client_name'], $r['family'])], $chunk));
            }
            foreach (array_chunk($claw, 500) as $chunk) {
                MfClawback::insert(array_map(fn ($r) => $base + $r + ['mf_client_id' => $this->clientId($r['client_name'], null)], $chunk));
            }

            return ['lines' => count($trail), 'clawbacks' => count($claw), 'month' => $month->format('M Y')];
        });
    }

    private function loadClients(): void
    {
        foreach (MfClient::query()->get(['id', 'name', 'other_names']) as $c) {
            $this->clients[LicImporter::nameKey($c->name)] = $c->id;
            foreach ($c->other_names ?? [] as $n) {
                $this->clients[LicImporter::nameKey($n)] ??= $c->id;
            }
        }
    }

    private function clientId(string $name, ?string $family): ?int
    {
        if ($name === '') {
            return null;
        }
        $key = LicImporter::nameKey($name);
        if (! isset($this->clients[$key])) {
            $this->clients[$key] = MfClient::create(['name' => $name, 'family' => $family])->id;
        }

        return $this->clients[$key];
    }

    public static function amc(string $scheme): string
    {
        foreach (self::AMCS as $a) {
            if (stripos($scheme, $a) === 0) {
                return $a === 'IDFC' ? 'Bandhan' : $a;
            }
        }

        return strtok($scheme, ' ') ?: $scheme;
    }

    private static function clean(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    private static function num(string $s): float
    {
        return (float) str_replace([',', ' '], '', $s);
    }

    private static function date(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        foreach (['d M y', 'd M Y', 'd-m-Y', 'd/m/Y', 'Y-m-d'] as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $s);
                if ($d && $d->format($f) === $s) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }
}
