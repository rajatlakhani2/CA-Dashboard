<?php

namespace App\Services\Reminders;

use App\Models\PersonalRenewal;
use App\Services\PushNotificationService;
use App\Services\WhatsApp\PersonalWhatsApp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends "remind me" items (Personal Renewals) to the person on WhatsApp, phone push and email:
 *  - on the day, at the time set (or 9:00 AM India time when no time is set);
 *  - 3 days before at 9:00 AM, for items with an amount or a category other than "Other" (renewals / payments).
 * Each is sent once. Email failing never blocks WhatsApp.
 */
class PersonalReminderService
{
    public const DEFAULT_TIME = '09:00';
    public const TZ = 'Asia/Kolkata';

    public function sendDue(?Carbon $now = null): int
    {
        $now = ($now ?? Carbon::now())->copy()->setTimezone(self::TZ);
        $today = $now->toDateString();
        $sent = 0;

        $items = PersonalRenewal::withoutGlobalScopes()->with('user')
            ->where('status', PersonalRenewal::STATUS_PENDING)
            ->whereDate('due_date', '>=', $today)
            ->whereDate('due_date', '<=', $now->copy()->addDays(3)->toDateString())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereNull('pre_reminded_at'))
            ->get();

        foreach ($items as $r) {
            $due = Carbon::parse($r->due_date->toDateString().' '.($r->remind_time ?: self::DEFAULT_TIME), self::TZ);

            if ($r->reminded_at === null && $r->due_date->toDateString() === $today && $now->gte($due)) {
                $r->forceFill(['reminded_at' => now(), 'pre_reminded_at' => $r->pre_reminded_at ?? now()])->saveQuietly();
                $this->notify($r, false);
                $sent++;

                continue;
            }

            $pre = Carbon::parse($r->due_date->copy()->subDays(3)->toDateString().' '.self::DEFAULT_TIME, self::TZ);
            if ($r->pre_reminded_at === null && $this->wantsAdvance($r) && $pre->toDateString() === $today && $now->gte($pre)) {
                $r->forceFill(['pre_reminded_at' => now()])->saveQuietly();
                $this->notify($r, true);
                $sent++;
            }
        }

        return $sent;
    }

    /** Fallback when the server's cron isn't running: check at most once a minute from page loads. */
    public function sendDueThrottled(): void
    {
        try {
            if (Cache::add('personal-reminders:check', 1, 60)) {
                $this->sendDue();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function wantsAdvance(PersonalRenewal $r): bool
    {
        return (float) $r->amount > 0 || ($r->category && $r->category !== 'Other') || filled($r->frequency);
    }

    public static function message(PersonalRenewal $r, bool $advance): string
    {
        $when = $advance
            ? 'Due in 3 days · '.$r->due_date->format('D, j M')
            : 'Today'.($r->remind_time ? ' · '.Carbon::createFromFormat('H:i', $r->remind_time)->format('g:i A') : '');

        return '⏰ *'.($advance ? 'Coming up' : 'Reminder')."*\n\n*{$r->title}*\n*When:* {$when}"
            .((float) $r->amount > 0 ? "\n*Amount:* ₹".number_format((float) $r->amount) : '')
            .($r->notes ? "\n\n".\Illuminate\Support\Str::limit($r->notes, 500) : '')
            ;
    }

    private function notify(PersonalRenewal $r, bool $advance): void
    {
        $text = self::message($r, $advance);

        try {
            $res = PersonalWhatsApp::send($r->organization_id, $text);
            if (! ($res['success'] ?? false)) {
                Log::warning('Personal reminder WhatsApp not sent: '.($res['message'] ?? ''));
            }
        } catch (\Throwable $e) {
            Log::warning('Personal reminder WhatsApp failed: '.$e->getMessage());
        }

        $user = $r->user;
        if (! $user) {
            return;
        }
        try {
            app(PushNotificationService::class)->sendToUser($user, 'personal_reminder', ($advance ? 'Coming up: ' : 'Reminder: ').$r->title,
                $r->due_date->format('D, j M'), route('personal-renewals.index'));
        } catch (\Throwable $e) {
            Log::warning('Personal reminder push failed: '.$e->getMessage());
        }
        if (! empty($user->email)) {
            try {
                Mail::to($user->email)->send(new \App\Mail\PersonalRenewalReminder($r));
            } catch (\Throwable $e) {
                Log::warning('Personal reminder email failed: '.$e->getMessage());
            }
        }
    }
}
