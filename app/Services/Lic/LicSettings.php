<?php

namespace App\Services\Lic;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/** The firm's LIC agency settings (stored per firm in the settings table). */
class LicSettings
{
    public const DEFAULTS = [
        'lic_agent_codes' => '',
        'lic_agent_name' => '',
        'lic_sender_name' => '',
        'lic_gmail_user' => '',
        'lic_grace_days' => '30',
        'lic_grace_days_monthly' => '15',
        'lic_remind_days_before' => '7',
        'lic_digest_enabled' => '1',
        'lic_digest_hour' => '8',
        'lic_sync_enabled' => '1',
        'lic_sync_hour' => '7',
    ];

    public static function get(string $key): string
    {
        return (string) (Setting::get($key, self::DEFAULTS[$key] ?? '') ?? '');
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function set(string $key, ?string $value): void
    {
        Setting::set($key, (string) $value);
    }

    public static function appPassword(): string
    {
        $raw = (string) Setting::get('lic_gmail_app_password', '');
        if ($raw === '') {
            return '';
        }
        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return '';
        }
    }

    public static function setAppPassword(string $plain): void
    {
        Setting::set('lic_gmail_app_password', $plain === '' ? '' : Crypt::encryptString($plain));
    }

    public static function gmailReady(): bool
    {
        return self::get('lic_gmail_user') !== '' && self::appPassword() !== '';
    }

    public static function graceDays(?string $mode): int
    {
        return $mode === 'Monthly' ? self::int('lic_grace_days_monthly') : self::int('lic_grace_days');
    }

    /** @return list<string> */
    public static function agentCodes(): array
    {
        return array_values(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', self::get('lic_agent_codes')))));
    }

    public static function senderName(): string
    {
        return self::get('lic_sender_name') ?: (self::get('lic_agent_name') ?: (string) (auth()->user()?->name ?? ''));
    }
}
