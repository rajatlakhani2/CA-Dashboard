<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\Setting;
use App\Services\Lic\LicGmailSync;
use App\Services\Lic\LicReminders;
use App\Services\Lic\LicSettings;
use App\Support\DemoWorkspace;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Runs hourly. For each firm using the LIC module: at its sync hour, reads new commission
 * bills from Gmail; at its digest hour, sends the owner the day's premium list on WhatsApp.
 * Each runs at most once a day.
 */
class RunLicAgency extends Command
{
    protected $signature = 'lic:run {--org= : Only this organisation id} {--force : Ignore the hour and the once-a-day check}';

    protected $description = 'LIC agency: read commission bills from Gmail and send the daily premium list';

    public function handle(LicGmailSync $sync): int
    {
        $now = Carbon::now('Asia/Kolkata');
        $force = (bool) $this->option('force');
        $orgs = Organization::query()->where('is_active', true)
            ->when($this->option('org'), fn ($q, $id) => $q->whereKey($id))->get()
            ->reject(fn ($o) => DemoWorkspace::isDemoOrganization($o));

        foreach ($orgs as $org) {
            OrganizationContext::set($org->id);
            try {
                $today = $now->toDateString();
                if (LicSettings::gmailReady() && LicSettings::get('lic_sync_enabled') === '1'
                    && ($force || ($now->hour >= LicSettings::int('lic_sync_hour') && Setting::get('lic_sync_done_on') !== $today))) {
                    Setting::set('lic_sync_done_on', $today);
                    $res = $sync->run();
                    $this->line("[{$org->slug}] gmail: ".$res['message']);
                }
                if (LicSettings::get('lic_digest_enabled') === '1' && \App\Models\LicPolicy::query()->exists()
                    && ($force || ($now->hour >= LicSettings::int('lic_digest_hour') && Setting::get('lic_digest_done_on') !== $today))) {
                    Setting::set('lic_digest_done_on', $today);
                    $res = LicReminders::sendDigest();
                    $this->line("[{$org->slug}] digest: ".($res['sent'] ? 'sent' : $res['message']));
                }
            } catch (\Throwable $e) {
                report($e);
                $this->error("[{$org->slug}] ".$e->getMessage());
            } finally {
                OrganizationContext::clear();
            }
        }

        return self::SUCCESS;
    }
}
