<?php

namespace App\Console\Commands;

use App\Services\Reminders\PersonalReminderService;
use Illuminate\Console\Command;

class SendRenewalReminders extends Command
{
    protected $signature = 'reminders:personal-renewals';
    protected $description = 'Send personal reminders on WhatsApp/push/email: on the day at the set time, and 3 days before for renewals';

    public function handle(PersonalReminderService $service): int
    {
        $this->info('Personal reminders sent: '.$service->sendDue());

        return self::SUCCESS;
    }
}
