<?php

namespace App\Services;

use App\Services\Intelligence\AiAssistantService;
use App\Services\Meetings\MeetingReminderService;
use App\Services\WhatsApp\PersonalWhatsApp;
use Illuminate\Support\Facades\Http;

/** Live check of WhatsApp (Meta + your own number) and AI writing, for Settings → Automations. */
class ConnectionCheck
{
    /** @return list<array{name: string, ok: bool|null, detail: string}> */
    public function run(?int $orgId): array
    {
        return [$this->ownNumber($orgId), $this->gateway($orgId), $this->meta(), $this->ai()];
    }

    private function ownNumber(?int $orgId): array
    {
        $n = MeetingReminderService::whatsappNumberFor($orgId);

        return ['name' => 'Your WhatsApp number', 'ok' => (bool) $n,
            'detail' => $n ? '+'.$n.' gets the daily summary and meeting reminders.' : 'Not set. Enter it under “Daily summary to you”.'];
    }

    private function gateway(?int $orgId): array
    {
        $name = 'WhatsApp to your number (GREEN-API)';
        $gw = PersonalWhatsApp::gateway($orgId);
        if (! $gw) {
            return ['name' => $name, 'ok' => null, 'detail' => 'Not set up. Daily summary and meeting reminders go by email and phone notification only.'];
        }
        try {
            $r = Http::timeout(15)->acceptJson()->get("{$gw['url']}/waInstance{$gw['instance']}/getStateInstance/{$gw['token']}");
            $state = (string) $r->json('stateInstance');
            if ($r->successful() && $state === 'authorized') {
                return ['name' => $name, 'ok' => true, 'detail' => 'Connected – the linked phone is online and authorised.'];
            }
            if (in_array($r->status(), [401, 403], true)) {
                return ['name' => $name, 'ok' => false, 'detail' => 'idInstance or apiTokenInstance is wrong.'];
            }

            return ['name' => $name, 'ok' => false, 'detail' => match ($state) {
                'notAuthorized' => 'Not linked. Scan the QR code again in the GREEN-API console.',
                'blocked' => 'This WhatsApp number is blocked by WhatsApp.',
                'sleepMode', 'starting' => 'The linked phone is offline. Open WhatsApp on that phone and keep it on the internet.',
                'yellowCard' => 'WhatsApp has limited this number for a while (too many messages).',
                default => 'GREEN-API answered '.($state ?: 'HTTP '.$r->status()).'.',
            }];
        } catch (\Throwable $e) {
            return ['name' => $name, 'ok' => false, 'detail' => 'Could not reach GREEN-API: '.$e->getMessage()];
        }
    }

    private function meta(): array
    {
        $name = 'WhatsApp to staff & clients (Meta API)';
        $token = config('services.whatsapp.token');
        $id = config('services.whatsapp.phone_number_id');
        if (blank($token) || blank($id)) {
            return ['name' => $name, 'ok' => null, 'detail' => 'Not set up (keys not in the server .env). The WhatsApp buttons that open WhatsApp on your phone still work.'];
        }
        try {
            $r = Http::withToken($token)->timeout(15)->get("https://graph.facebook.com/v18.0/{$id}", ['fields' => 'display_phone_number,verified_name']);
            if ($r->successful()) {
                return ['name' => $name, 'ok' => true, 'detail' => 'Connected as '.($r->json('verified_name') ?: '').' '.($r->json('display_phone_number') ?: '').'.'];
            }

            return ['name' => $name, 'ok' => false, 'detail' => 'Meta refused the keys: '.($r->json('error.message') ?: 'HTTP '.$r->status())];
        } catch (\Throwable $e) {
            return ['name' => $name, 'ok' => false, 'detail' => 'Could not reach Meta: '.$e->getMessage()];
        }
    }

    private function ai(): array
    {
        $ai = app(AiAssistantService::class);
        $c = $ai->connection();
        $name = 'AI writing (✨ Draft with AI)';
        if (! $c) {
            return ['name' => $name, 'ok' => null, 'detail' => 'Not connected. “Free ChatGPT ↗” works without a key; for one-click AI add a free Gemini key.'];
        }
        $label = str_contains($c['base_url'], 'googleapis') ? 'Google Gemini' : ($c['provider'] === 'anthropic' ? 'Claude' : 'OpenAI');
        $res = $ai->write('Reply with the single word OK.', 'Test');
        if ($res['ok']) {
            $used = $ai->connection()['model'] ?? $c['model'];

            return ['name' => $name, 'ok' => true, 'detail' => "{$label} ({$used}) answered – AI drafting works."];
        }

        return ['name' => $name, 'ok' => false, 'detail' => "{$label}: ".($res['error'] ?? 'no answer').' “Free ChatGPT ↗” still works meanwhile.'];
    }
}
