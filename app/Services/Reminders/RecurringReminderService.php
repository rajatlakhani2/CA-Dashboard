<?php

namespace App\Services\Reminders;

use App\Models\Organization;
use App\Models\RecurringReminder;
use App\Models\RecurringReminderRun;
use App\Models\Task;
use App\Models\User;
use App\Services\PushNotificationService;
use App\Services\WhatsApp\PersonalWhatsApp;
use App\Support\OrganizationContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Each month, on a reminder's day: one row per chosen client (to WhatsApp one by one),
 * a task per client, and a heads-up to the assigned staff member and to the partner.
 */
class RecurringReminderService
{
    /** All firms; safe to run any number of times (each month is made once). Returns rows created. */
    public function generateDue(?int $onlyOrgId = null): int
    {
        $before = OrganizationContext::id();
        $made = 0;
        try {
            $orgIds = RecurringReminder::withoutGlobalScopes()->where('is_active', true)
                ->when($onlyOrgId, fn ($q) => $q->where('organization_id', $onlyOrgId))
                ->distinct()->pluck('organization_id');
            foreach ($orgIds as $orgId) {
                OrganizationContext::set($orgId);
                $today = Carbon::now(\App\Support\AutomationSettings::TIMEZONE)->startOfDay();
                $month = $today->copy()->startOfMonth();
                foreach (RecurringReminder::query()->where('is_active', true)->get() as $r) {
                    if (! $r->runsInMonth($month->month) || $r->sendDateFor($month)->gt($today)) {
                        continue;
                    }
                    $made += $this->generate($r, $month);
                }
            }
        } finally {
            $before ? OrganizationContext::set($before) : OrganizationContext::clear();
        }

        return $made;
    }

    /** Page-load fallback when the server's cron isn't running (checked at most every 10 minutes). */
    public static function generateDueThrottled(?int $orgId): void
    {
        try {
            if ($orgId && Cache::add('recurring-reminders:'.$orgId, 1, 600)) {
                app(self::class)->generateDue($orgId);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Make one month's rows (and tasks) for a reminder; clients already done are skipped. */
    public function generate(RecurringReminder $r, Carbon $month, bool $notify = true): int
    {
        $period = $month->format('Y-m');
        $send = $r->sendDateFor($month);
        $due = $r->dueDateFor($month);
        $have = $r->runs()->where('period', $period)->pluck('client_id')->all();
        $made = 0;

        foreach ($r->clients()->get() as $client) {
            if (in_array($client->id, $have, true)) {
                continue;
            }
            $taskId = null;
            if ($r->create_task) {
                $taskId = Task::create([
                    'client_id' => $client->id,
                    'assigned_to' => $r->assigned_to,
                    'created_by' => $r->created_by,
                    'title' => $r->title.' – '.RecurringReminderRun::monthName($month->copy()->subMonthNoOverflow(), 'en'),
                    'description' => 'Monthly reminder ('.$r->scheduleLabel().'). Send the WhatsApp from Compliance → Monthly reminders.',
                    'due_date' => ($due ?? $send)->toDateString(),
                    'priority' => Task::PRIORITY_AUTO,
                    'status' => Task::STATUS_PENDING,
                ])->id;
            }
            RecurringReminderRun::create([
                'organization_id' => $r->organization_id,
                'recurring_reminder_id' => $r->id,
                'client_id' => $client->id,
                'period' => $period,
                'send_date' => $send->toDateString(),
                'due_date' => $due?->toDateString(),
                'task_id' => $taskId,
            ]);
            $made++;
        }

        if ($made > 0 && $notify) {
            $this->notify($r, $month, $made);
        }

        return $made;
    }

    private function notify(RecurringReminder $r, Carbon $month, int $count): void
    {
        $url = route('monthly-reminders.index', ['month' => $month->format('Y-m')]);
        $line = "{$r->title}: {$count} client".($count === 1 ? '' : 's').' to remind on WhatsApp today.';

        if ($r->notify_staff && $r->assigned_to && ($staff = User::query()->find($r->assigned_to))) {
            try {
                app(PushNotificationService::class)->sendToUser($staff, 'monthly_reminder', 'Monthly reminder: '.$r->title, $line, $url);
            } catch (\Throwable $e) {
                Log::warning('Monthly reminder push failed: '.$e->getMessage());
            }
            if ($staff->email) {
                try {
                    Mail::raw("Hello {$staff->name},\n\n{$line}\nOpen the list and send them one by one: {$url}\n\nTasks have been created for each client.", function ($m) use ($staff, $r) {
                        $m->to($staff->email)->subject('Monthly reminder: '.$r->title);
                    });
                } catch (\Throwable $e) {
                    Log::warning('Monthly reminder email failed: '.$e->getMessage());
                }
            }
        }

        if ($r->notify_me) {
            try {
                PersonalWhatsApp::send($r->organization_id, "🔁 *Monthly reminder*\n\n{$line}"
                    .($r->assignee ? "\nAssigned to: {$r->assignee->name}" : '')."\n\nOpen: {$url}");
            } catch (\Throwable $e) {
                Log::warning('Monthly reminder WhatsApp to me failed: '.$e->getMessage());
            }
        }
    }
}
