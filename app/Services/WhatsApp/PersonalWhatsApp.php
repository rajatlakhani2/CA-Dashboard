<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use App\Services\Meetings\MeetingReminderService;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsApp to the firm owner's own number ("Your WhatsApp number" in Settings → Automations):
 * the daily summary and meeting reminders.
 *
 * If a GREEN-API instance is saved (a WhatsApp number linked by QR code, like WhatsApp Web),
 * messages go through it: ordinary messages, no Meta templates or 24-hour window, free
 * Developer plan (up to 3 chats). Otherwise the Meta WhatsApp API is used.
 */
class PersonalWhatsApp
{
    public const DEFAULT_URL = 'https://api.green-api.com';

    /** @return array{url: string, instance: string, token: string}|null */
    public static function gateway(?int $orgId): ?array
    {
        $vals = Setting::withoutGlobalScopes()->where('organization_id', $orgId)
            ->whereIn('key', ['greenapi_url', 'greenapi_instance', 'greenapi_token'])->pluck('value', 'key');
        $instance = trim((string) ($vals['greenapi_instance'] ?? ''));
        $token = trim((string) ($vals['greenapi_token'] ?? ''));
        if ($instance === '' || $token === '') {
            return null;
        }
        $url = rtrim(trim((string) ($vals['greenapi_url'] ?? '')) ?: self::DEFAULT_URL, '/');

        return compact('url', 'instance', 'token');
    }

    public static function connected(?int $orgId): bool
    {
        return self::gateway($orgId) !== null && MeetingReminderService::whatsappNumberFor($orgId) !== null;
    }

    /** GREEN-API link status: "authorized", "notAuthorized", "blocked", "starting"… or null if it cannot be read. */
    public static function state(array $gw): ?string
    {
        try {
            $res = Http::timeout(10)->acceptJson()->get("{$gw['url']}/waInstance{$gw['instance']}/getStateInstance/{$gw['token']}");

            return $res->successful() ? ((string) $res->json('stateInstance') ?: null) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Send to any WhatsApp chat through the firm's GREEN-API link (used by the bot to reply). */
    public static function sendTo(?int $orgId, string $chatId, string $text): array
    {
        $gw = self::gateway($orgId);
        if (! $gw) {
            return ['success' => false, 'message' => 'GREEN-API is not set up.'];
        }
        try {
            $res = Http::timeout(25)->acceptJson()->post("{$gw['url']}/waInstance{$gw['instance']}/sendMessage/{$gw['token']}",
                ['chatId' => $chatId, 'message' => Str::limit($text, 4000, "\n…")]);

            return ['success' => $res->successful() && filled($res->json('idMessage')), 'message' => $res->successful() ? 'Sent' : 'HTTP '.$res->status()];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** @return array{success: bool, message: string} */
    public static function send(?int $orgId, string $text): array
    {
        $number = MeetingReminderService::whatsappNumberFor($orgId);
        if (! $number) {
            return ['success' => false, 'message' => 'No WhatsApp number saved in Settings → Automations.'];
        }

        $gw = self::gateway($orgId);
        if (! $gw) {
            return app(WhatsAppService::class)->sendMessage($number, $text, true);
        }

        // GREEN-API accepts and queues messages even when its WhatsApp is logged out, so the
        // message would show as "sent" but never arrive. Check the link first.
        $state = self::state($gw);
        if ($state !== null && $state !== 'authorized') {
            $why = 'WhatsApp is not linked to GREEN-API (status: '.$state.'). Open console.green-api.com → your instance → scan the QR code from WhatsApp → Linked devices.';
            Log::warning('GREEN-API WhatsApp not sent: '.$why);

            return ['success' => false, 'message' => 'GREEN-API: '.$why];
        }

        try {
            $res = Http::timeout(25)->acceptJson()->post(
                "{$gw['url']}/waInstance{$gw['instance']}/sendMessage/{$gw['token']}",
                ['chatId' => $number.'@c.us', 'message' => Str::limit($text, 4000, "\n…")]
            );
            if ($res->successful() && filled($res->json('idMessage'))) {
                return ['success' => true, 'message' => 'Sent via GREEN-API'];
            }
            $why = $res->json('message') ?: Str::limit(trim(strip_tags((string) $res->body())), 200) ?: 'HTTP '.$res->status();
            if ($res->status() === 401 || $res->status() === 403) {
                $why = 'Instance ID or token is wrong, or the instance is not authorised (scan the QR code in the GREEN-API console).';
            }
            Log::warning('GREEN-API WhatsApp failed: '.$why);

            return ['success' => false, 'message' => 'GREEN-API: '.$why];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'GREEN-API: '.$e->getMessage()];
        }
    }
}
