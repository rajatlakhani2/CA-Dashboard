<?php

namespace App\Services\Compliance;

use App\Models\Client;
use App\Models\ClientService;
use App\Models\RecurringReminder;
use App\Models\Service;
use App\Models\ServiceDue;
use App\Support\Compliance\ComplianceCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns a client's ticked registrations into filings (services), every due date for the
 * next 12 months, and the monthly WhatsApp data reminders that go with them.
 */
class CompliancePlanner
{
    public const LOOKAHEAD_DAYS = 370;

    /**
     * @param  list<string>  $registrations
     * @return array{filings: int, dues: int, reminders: int}
     */
    public function apply(Client $client, array $registrations, array $opts = []): array
    {
        $registrations = array_values(array_intersect($registrations, ComplianceCatalog::allRegistrationKeys()));
        $opts = [
            'gst_state_group' => ($opts['gst_state_group'] ?? 'X') === 'Y' ? 'Y' : 'X',
            'data_reminders' => (bool) ($opts['data_reminders'] ?? true),
        ];

        return DB::transaction(function () use ($client, $registrations, $opts) {
            $client->forceFill(['compliance_profile' => ['registrations' => $registrations] + $opts + ['updated_at' => now()->toDateTimeString()]])->save();

            $wanted = [];
            foreach ($registrations as $reg) {
                $wanted += ComplianceCatalog::itemsFor($reg, $opts);
            }

            $dues = 0;
            $keepServiceIds = [];
            foreach ($wanted as $item => $name) {
                $service = $this->serviceFor($client->organization_id, $item, $name);
                $keepServiceIds[] = $service->id;
                $cs = ClientService::query()->firstOrNew(['client_id' => $client->id, 'service_id' => $service->id]);
                $cs->status = ClientService::STATUS_ACTIVE;
                $cs->save();
                $dues += $this->generateFor($cs, $item);
            }

            // Registrations that were un-ticked: stop the filing and remove its future, untouched dues.
            $calendarServiceIds = Service::query()->where('code', 'like', ComplianceCatalog::CODE_PREFIX.'%')->pluck('id');
            $drop = ClientService::query()->where('client_id', $client->id)->whereIn('service_id', $calendarServiceIds)
                ->whereNotIn('service_id', $keepServiceIds)->where('status', ClientService::STATUS_ACTIVE)->get();
            foreach ($drop as $cs) {
                $cs->update(['status' => ClientService::STATUS_INACTIVE]);
                ServiceDue::query()->where('client_service_id', $cs->id)->where('status', ServiceDue::STATUS_PENDING)
                    ->whereDate('due_date', '>=', $this->today()->toDateString())->delete();
            }

            $reminders = $this->syncReminders($client, $opts['data_reminders'] ? ComplianceCatalog::reminderKeysFor($registrations) : []);

            return ['filings' => count($wanted), 'dues' => $dues, 'reminders' => $reminders];
        });
    }

    /** Keep every active calendar filing filled 12 months ahead (run daily, all firms). */
    public function rollForward(): int
    {
        $made = 0;
        ClientService::withoutGlobalScopes()->where('client_services.status', ClientService::STATUS_ACTIVE)
            ->join('services', 'services.id', '=', 'client_services.service_id')
            ->where('services.code', 'like', ComplianceCatalog::CODE_PREFIX.'%')
            ->select('client_services.*', 'services.code as service_code')
            ->orderBy('client_services.id')
            ->chunk(200, function ($rows) use (&$made) {
                foreach ($rows as $cs) {
                    $made += $this->generateFor($cs, self::itemFromCode($cs->service_code));
                }
            });

        return $made;
    }

    public static function itemFromCode(string $code): string
    {
        return (string) preg_replace('/^'.ComplianceCatalog::CODE_PREFIX.'(.+)_\d+$/', '$1', $code);
    }

    /** Create the missing due dates (today → 12 months ahead) for one client filing. */
    public function generateFor(ClientService $cs, string $item): int
    {
        $today = $this->today();
        $until = $today->copy()->addDays(self::LOOKAHEAD_DAYS);
        $fy = ComplianceCatalog::fyStartOf($today);
        $have = ServiceDue::withoutGlobalScopes()->withTrashed()->where('client_service_id', $cs->id)
            ->pluck('due_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $made = 0;
        foreach ([$fy - 1, $fy, $fy + 1] as $year) {
            foreach (ComplianceCatalog::datesFor($item, $year) as [$period, $date]) {
                if ($date->lt($today) || $date->gt($until) || in_array($date->toDateString(), $have, true)) {
                    continue;
                }
                $due = new ServiceDue([
                    'client_service_id' => $cs->id,
                    'due_date' => $date->toDateString(),
                    'status' => ServiceDue::STATUS_PENDING,
                    'remarks' => 'Period: '.$period,
                ]);
                $due->organization_id = $cs->organization_id;
                $due->save();
                $have[] = $date->toDateString();
                $made++;
            }
        }

        return $made;
    }

    private function serviceFor(?int $orgId, string $item, string $name): Service
    {
        $code = ComplianceCatalog::serviceCode($item, $orgId);
        $service = Service::withoutGlobalScopes()->firstOrNew(['code' => $code]);
        if (! $service->exists) {
            $service->fill([
                'name' => $name,
                'description' => 'Statutory due dates from the compliance calendar.',
                'frequency' => ComplianceCatalog::frequency($item),
                'due_day' => null,
                'due_month' => null,
                'is_statutory' => true,
            ]);
            $service->organization_id = $orgId;
            $service->save();
        }

        return $service;
    }

    /** Attach the client to the firm's shared data-reminder for each key; detach from the rest. */
    private function syncReminders(Client $client, array $keys): int
    {
        $defs = ComplianceCatalog::dataReminders();
        foreach ($defs as $key => [$title, $send, $due, $months]) {
            $r = RecurringReminder::query()->where('auto_key', $key)->first();
            if (in_array($key, $keys, true)) {
                if (! $r) {
                    $quarterly = $months && in_array($key, ['gst_qrmp', 'gst_composition'], true);
                    $r = RecurringReminder::create([
                        'title' => $title, 'send_day' => $send, 'due_day' => $due, 'months' => $months, 'auto_key' => $key,
                        'message_en' => $quarterly ? RecurringReminder::DEFAULT_QUARTER_EN : RecurringReminder::DEFAULT_EN,
                        'message_gu' => $quarterly ? RecurringReminder::DEFAULT_QUARTER_GU : RecurringReminder::DEFAULT_GU,
                        'assigned_to' => $client->manager_id, 'create_task' => false, 'notify_staff' => true, 'notify_me' => true,
                        'is_active' => true, 'created_by' => auth()->id(),
                    ]);
                }
                $r->clients()->syncWithoutDetaching([$client->id]);
            } elseif ($r) {
                $r->clients()->detach($client->id);
            }
        }

        return count($keys);
    }

    private function today(): Carbon
    {
        return Carbon::now('Asia/Kolkata')->startOfDay();
    }
}
