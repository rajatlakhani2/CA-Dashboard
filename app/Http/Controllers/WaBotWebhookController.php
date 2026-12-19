<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Meetings\MeetingReminderService;
use App\Services\WhatsApp\PersonalWhatsApp;
use App\Services\WhatsApp\WaBot;
use App\Services\WhatsApp\WaBotSettings;
use App\Services\WhatsAppService;
use App\Support\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * GREEN-API webhook for the WhatsApp bot. Only two kinds of message are read:
 *  - a message to the bot number from a user of this firm (their saved mobile), and
 *  - a message the firm owner types in their own "Message yourself" chat.
 * Everything else (other chats, groups, unknown numbers) is ignored and not stored.
 */
class WaBotWebhookController extends Controller
{
    public function handle(Request $request, string $secret)
    {
        $org = WaBotSettings::orgForSecret($secret);
        if (! $org) {
            return response()->json(['ok' => false], 404);
        }
        OrganizationContext::set($org);
        if (! WaBotSettings::enabled()) {
            return response()->json(['ok' => true, 'ignored' => 'off']);
        }

        $p = $request->json()->all();
        $type = (string) ($p['typeWebhook'] ?? '');
        $gw = PersonalWhatsApp::gateway($org);
        if (! $gw || (string) ($p['instanceData']['idInstance'] ?? '') !== (string) $gw['instance']) {
            return response()->json(['ok' => true, 'ignored' => 'instance']);
        }
        $chatId = (string) ($p['senderData']['chatId'] ?? '');
        if (! str_ends_with($chatId, '@c.us')) {
            return response()->json(['ok' => true, 'ignored' => 'chat']);
        }
        $md = $p['messageData'] ?? [];
        $text = (string) ($md['textMessageData']['textMessage'] ?? $md['extendedTextMessageData']['text'] ?? '');
        if (trim($text) === '') {
            return response()->json(['ok' => true, 'ignored' => 'not text']);
        }
        $own = preg_replace('/\D/', '', Str::before((string) ($p['instanceData']['wid'] ?? ''), '@'));
        $chatNum = preg_replace('/\D/', '', Str::before($chatId, '@'));

        if ($type === 'incomingMessageReceived') {
            $from = preg_replace('/\D/', '', Str::before((string) ($p['senderData']['sender'] ?? $chatId), '@'));
            $user = $this->userFor($org, $from);
        } elseif ($type === 'outgoingMessageReceived' && $own !== '' && $chatNum === $own) {
            // typed by the owner in their own "Message yourself" chat
            $user = $this->userFor($org, $own) ?? $this->userFor($org, (string) MeetingReminderService::whatsappNumberFor($org))
                ?? User::withoutGlobalScopes()->where('organization_id', $org)->where('role', 'partner')->orderBy('id')->first();
        } else {
            return response()->json(['ok' => true, 'ignored' => 'type']);
        }
        if (! $user) {
            return response()->json(['ok' => true, 'ignored' => 'unknown number']);
        }
        $id = (string) ($p['idMessage'] ?? '');
        if ($id !== '' && ! Cache::add('wabot:seen:'.$id, 1, now()->addDay())) {
            return response()->json(['ok' => true, 'ignored' => 'duplicate']);
        }
        if (! Cache::add('wabot:rate:'.$user->id.':'.now()->format('YmdHi'), 1, 120) && Cache::increment('wabot:rate:'.$user->id.':'.now()->format('YmdHi')) > 30) {
            return response()->json(['ok' => true, 'ignored' => 'rate']);
        }

        $job = 'wabot:job:'.($id !== '' ? $id : Str::random(20));
        dispatch(function () use ($org, $user, $text, $chatId, $id, $job) {
            if (! Cache::add($job, 1, now()->addDay())) {
                return; // already handled
            }
            OrganizationContext::set($org);
            $reply = app(WaBot::class)->handle($user, $text, $chatId, $id ?: null);
            PersonalWhatsApp::sendTo($org, $chatId, $reply);
        })->afterResponse();

        return response()->json(['ok' => true]);
    }

    private function userFor(int $org, string $digits): ?User
    {
        $want = WhatsAppService::normalise($digits);
        if (! $want) {
            return null;
        }

        return User::withoutGlobalScopes()->where('organization_id', $org)->whereNotNull('mobile')->get()
            ->first(fn ($u) => WhatsAppService::normalise($u->mobile) === $want && ($u->is_active ?? true));
    }
}
