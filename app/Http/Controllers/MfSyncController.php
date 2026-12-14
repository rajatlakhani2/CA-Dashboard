<?php

namespace App\Http\Controllers;

use App\Models\MfBill;
use App\Services\Mf\MfPrudentImporter;
use App\Services\Mf\MfSettings;
use App\Support\OrganizationContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives bills from the "Sync from Prudent" bookmark, which runs inside the Prudent Partner Desk
 * while you are logged in there. Authenticated by the firm's sync token (sent in the POST body).
 */
class MfSyncController extends Controller
{
    private const ORIGIN = 'https://www.prudentcorporate.com';

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->withHeaders([
            'Access-Control-Allow-Origin' => self::ORIGIN, 'Vary' => 'Origin', 'Cache-Control' => 'no-store',
        ]);
    }

    private function org(Request $request): ?int
    {
        $org = MfSettings::orgForToken((string) $request->input('token'));
        if ($org) {
            OrganizationContext::set($org);
        }

        return $org;
    }

    /** Bill ids already saved, so the bookmark only sends new ones. */
    public function known(Request $request): JsonResponse
    {
        if (! $this->org($request)) {
            return $this->json(['ok' => false, 'error' => 'Sync bookmark not recognised – create a new one in Mutual Funds → Settings.'], 401);
        }

        return $this->json(['ok' => true, 'bills' => MfBill::query()->pluck('bill_ref')->all()]);
    }

    public function push(Request $request): JsonResponse
    {
        if (! $this->org($request)) {
            return $this->json(['ok' => false, 'error' => 'Sync bookmark not recognised.'], 401);
        }
        $meta = json_decode((string) $request->input('meta'), true);
        $csv = (string) $request->input('csv');
        if (! is_array($meta) || empty($meta['BillId']) || empty($meta['BMonth']) || strlen($csv) > 30_000_000) {
            return $this->json(['ok' => false, 'error' => 'Bill details missing.'], 422);
        }
        $clean = fn ($v) => str_replace([',', "\n", "\r"], ' ', (string) $v);
        $block = '#BILL,'.implode(',', array_map($clean, [$meta['BillId'], $meta['BMonth'], $meta['FAmt'] ?? '', $meta['ExistCode'] ?? '',
            $meta['Payee'] ?? '', $meta['BankName'] ?? '', $meta['ChqNo'] ?? '']))."\n".$csv;
        $res = (new MfPrudentImporter)->import($block, 'Prudent sync '.$meta['BMonth']);

        return $this->json(['ok' => true] + $res);
    }
}
