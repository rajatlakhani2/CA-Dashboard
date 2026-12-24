<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

Schedule::command('backup:run')
    ->daily()
    ->when(fn () => \App\Models\Setting::get('auto_backup_enabled', '1') === '1');
Schedule::call(fn () => \App\Models\Task::refreshAutoPriorities())->name('tasks:refresh-priorities')->dailyAt('00:05')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\Meetings\MeetingReminderService::class)->sendDue())->name('meetings:remind')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\Reminders\RecurringReminderService::class)->generateDue())->name('monthly-reminders:generate')->hourlyAt(3)->withoutOverlapping();
Schedule::command('anomaly:scan')->dailyAt('06:30');
Schedule::command('compliance:score-risk')->dailyAt('06:45');
Schedule::command('services:generate-dues')->daily();
Schedule::command('services:notify-dues')->dailyAt('09:00');
Schedule::command('reminders:personal-renewals')->everyMinute()->withoutOverlapping(5);
Schedule::command('push:due-tomorrow')->dailyAt('08:30')->withoutOverlapping();

try {
    $time1 = \App\Models\Setting::get('reminder_time_1', '10:00');
    $time2 = \App\Models\Setting::get('reminder_time_2', '18:00');
} catch (\Throwable $e) {
    $time1 = '10:00';
    $time2 = '18:00';
}

Schedule::command('tasks:send-reminders')->dailyAt($time1);
Schedule::command('tasks:send-reminders')->dailyAt($time2);

try {
    $digestTime = \App\Models\Setting::get('task_digest_time', '19:00');
} catch (\Throwable $e) {
    $digestTime = '19:00';
}
Schedule::command('tasks:send-daily-digest')->dailyAt($digestTime);

// Phase 3 automations: checked hourly; each firm's own switches and hours decide what is sent.
Schedule::command('automation:run')->hourlyAt(1)->withoutOverlapping();

// LIC agency: read commission bills from Gmail and send the daily premium list (each firm's own hours).
Schedule::command('lic:run')->hourlyAt(7)->withoutOverlapping();

// Mail tracker: read connected mailboxes every 10 minutes.
Schedule::command('mail:sync')->everyTenMinutes()->withoutOverlapping(30);
