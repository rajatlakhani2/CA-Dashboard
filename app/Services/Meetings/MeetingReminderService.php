<?php

namespace App\Services\Meetings;

use App\Mail\MeetingReminderMail;
use App\Models\Meeting;
use App\Services\PushNotificationService;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends each meeting's reminder once, when "remind_minutes" before the start is reached:
 * phone notification and email to the attendee, and WhatsApp to ONE firm number only
 * (Settings → Automations → "Meeting reminders on WhatsApp"; defaults to the first partner's mobile).
 */
class MeetingReminderService
{
    public function sendDue(): int
    {
        $now = now();
        $candidates = Meeting::withoutGlobalScopes()
            ->with(['user', 'client:id,name'])
            ->where('status', Meeting::STATUS_SCHEDULED)
            ->whereNull('reminded_at')
            ->where('remind_minutes', '>', 0)
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->copy()->addDay()->addMinutes(5))
            ->get();

        $sent = 0;
        foreach ($candidates as $m) {
            if ($m->starts_at->copy()->subMinutes($m->remind_minutes)->gt($now)) {
                continue; // not time yet
            }
            $m->forceFill(['reminded_at' => $now])->saveQuietly(); // mark first so it is never sent twice
            $this->notify($m);
            $sent++;
        }

        return $sent;
    }

    /** Fallback when the server's scheduler isn't running: check at most once a minute from page loads. */
    public function sendDueThrottled(): void
    {
        try {
            if (Cache::add('meetings:reminder-check', 1, 60)) {
                $this->sendDue();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notify(Meeting $m): void
    {
        $user = $m->user;
        if (! $user) {
            return;
        }
        $when = $m->starts_at->isToday() ? 'Today '.$m->timeLabel() : $m->starts_at->format('D, j M').' '.$m->timeLabel();
        $line = $m->title.($m->client ? ' ('.$m->client->name.')' : '');

        try {
            app(PushNotificationService::class)->sendToUser($user, 'meeting_reminder', 'Meeting: '.$when, $line.($m->location ? ' · '.$m->location : ''), route('meetings.index'));
        } catch (\Throwable $e) {
            Log::warning('Meeting reminder push failed: '.$e->getMessage());
        }

        $waTo = self::whatsappNumberFor($m->organization_id);
        if ($waTo) {
            try {
                $text = "📅 *Meeting reminder*\n\n*{$m->title}*\n*When:* {$when}"
                    .($m->client ? "\n*Client:* {$m->client->name}" : '')
                    .(WhatsAppService::normalise($user->mobile) !== $waTo ? "\n*Attendee:* {$user->name}" : '')
                    .($m->location ? "\n*Where:* {$m->location}" : '')
                    .($m->notes ? "\n\n{$m->notes}" : '');
                \App\Services\WhatsApp\PersonalWhatsApp::send($m->organization_id, $text);
            } catch (\Throwable $e) {
                Log::warning('Meeting reminder WhatsApp failed: '.$e->getMessage());
            }
        }

        if (! empty($user->email)) {
            try {
                Mail::to($user->email)->send(new MeetingReminderMail($m));
            } catch (\Throwable $e) {
                Log::warning('Meeting reminder email failed: '.$e->getMessage());
            }
        }
    }

    /** The single number that receives meeting reminders on WhatsApp for a workspace. */
    public static function whatsappNumberFor(?int $orgId): ?string
    {
        $set = \App\Models\Setting::withoutGlobalScopes()->where('organization_id', $orgId)
            ->where('key', 'meeting_whatsapp_to')->value('value');
        if ($n = WhatsAppService::normalise($set)) {
            return $n;
        }
        $partnerMobile = \App\Models\User::withoutGlobalScopes()->where('organization_id', $orgId)
            ->where('role', 'partner')->whereNotNull('mobile')->where('mobile', '!=', '')->orderBy('id')->value('mobile');

        return WhatsAppService::normalise($partnerMobile);
    }
}
