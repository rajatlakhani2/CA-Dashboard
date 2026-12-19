<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Switches the WhatsApp bot on: a secret webhook address registered in the firm's GREEN-API instance. */
class WaBotSettings
{
    public static function enabled(): bool
    {
        return (bool) Setting::get('wa_bot_enabled', false) && (string) Setting::get('wa_bot_secret_hash', '') !== '';
    }

    /** Organization id for a webhook secret, or null. */
    public static function orgForSecret(string $secret): ?int
    {
        if (strlen($secret) < 30) {
            return null;
        }
        $row = Setting::withoutGlobalScopes()->where('key', 'wa_bot_secret_hash')->where('value', hash('sha256', $secret))->first();

        return $row?->organization_id ? (int) $row->organization_id : null;
    }

    /**
     * Create a new secret webhook address and register it in GREEN-API (incoming messages,
     * and messages you type yourself, so your own "Message yourself" chat works too).
     *
     * @return array{ok: bool, message: string}
     */
    public static function connect(?int $orgId): array
    {
        $gw = PersonalWhatsApp::gateway($orgId);
        if (! $gw) {
            return ['ok' => false, 'message' => 'Connect GREEN-API first (Settings → Automations → Your WhatsApp number).'];
        }
        $secret = Str::random(48);
        $url = rtrim((string) config('app.url'), '/').'/integrations/greenapi/'.$secret;
        try {
            $res = Http::timeout(20)->acceptJson()->post("{$gw['url']}/waInstance{$gw['instance']}/setSettings/{$gw['token']}", [
                'webhookUrl' => $url, 'incomingWebhook' => 'yes', 'outgoingMessageWebhook' => 'yes',
                'outgoingAPIMessageWebhook' => 'no', 'outgoingWebhook' => 'no', 'stateWebhook' => 'no',
                'incomingCallWebhook' => 'no', 'pollMessageWebhook' => 'no', 'deviceWebhook' => 'no',
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach GREEN-API: '.$e->getMessage()];
        }
        if (! $res->successful() || $res->json('saveSettings') === false) {
            return ['ok' => false, 'message' => 'GREEN-API did not accept the settings (HTTP '.$res->status().').'];
        }
        Setting::set('wa_bot_secret_hash', hash('sha256', $secret));
        Setting::set('wa_bot_enabled', '1');

        return ['ok' => true, 'message' => 'WhatsApp bot is on. Send “help” on WhatsApp to try it.'];
    }

    public static function disconnect(?int $orgId): void
    {
        Setting::set('wa_bot_enabled', '0');
        Setting::set('wa_bot_secret_hash', '');
        if ($gw = PersonalWhatsApp::gateway($orgId)) {
            try {
                Http::timeout(15)->post("{$gw['url']}/waInstance{$gw['instance']}/setSettings/{$gw['token']}",
                    ['webhookUrl' => '', 'incomingWebhook' => 'no', 'outgoingMessageWebhook' => 'no']);
            } catch (\Throwable) {
            }
        }
    }
}
