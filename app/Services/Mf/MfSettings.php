<?php

namespace App\Services\Mf;

use App\Models\Setting;
use Illuminate\Support\Str;

/** Per-firm token that lets the "Sync from Prudent" bookmark send bills to this dashboard. */
class MfSettings
{
    public static function newSyncToken(): string
    {
        $token = 'mfp_'.Str::random(40);
        Setting::set('mf_sync_token_hash', hash('sha256', $token));
        Setting::set('mf_sync_token_hint', substr($token, -4));

        return $token;
    }

    public static function hasToken(): bool
    {
        return (string) Setting::get('mf_sync_token_hash', '') !== '';
    }

    public static function revoke(): void
    {
        Setting::set('mf_sync_token_hash', '');
        Setting::set('mf_sync_token_hint', '');
    }

    /** Organization id owning this token, or null. */
    public static function orgForToken(string $token): ?int
    {
        if (! str_starts_with($token, 'mfp_') || strlen($token) < 30) {
            return null;
        }
        $row = Setting::withoutGlobalScopes()->where('key', 'mf_sync_token_hash')->where('value', hash('sha256', $token))->first();

        return $row?->organization_id ? (int) $row->organization_id : null;
    }
}
