<?php

namespace App\Console\Commands;

use App\Models\MailAccount;
use App\Services\Mail\MailTracker;
use App\Support\OrganizationContext;
use Illuminate\Console\Command;

class MailSync extends Command
{
    protected $signature = 'mail:sync';

    protected $description = 'Read new e-mails from every connected mailbox into the mail tracker';

    public function handle(): int
    {
        $orgs = MailAccount::withoutGlobalScopes()->where('is_active', true)->distinct()->pluck('organization_id');
        foreach ($orgs as $org) {
            OrganizationContext::set($org);
            foreach ((new MailTracker)->syncAll() as $email => $r) {
                $this->line($email.': '.$r['new'].' new'.($r['error'] ? ' – '.$r['error'] : ''));
            }
        }
        OrganizationContext::clear();

        return self::SUCCESS;
    }
}
