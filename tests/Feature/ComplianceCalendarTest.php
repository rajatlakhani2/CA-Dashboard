<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientService;
use App\Models\Organization;
use App\Models\RecurringReminder;
use App\Models\RecurringReminderRun;
use App\Models\ServiceDue;
use App\Models\User;
use App\Services\Compliance\CompliancePlanner;
use App\Services\Reminders\RecurringReminderService;
use App\Support\Compliance\ComplianceCatalog;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ComplianceCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'Asia/Kolkata'));
        $org = Organization::create(['name' => 'CC Firm', 'slug' => 'ccfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $this->partner = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->client = Client::create(['client_code' => 'C-1', 'name' => 'Gamma Pvt Ltd', 'pan' => 'GAMMA1234G', 'gstin' => '24GAMMA1234G1Z5', 'tan' => 'AHMG12345A',
            'entity_type' => 'Private Limited Company', 'status' => Client::STATUS_ACTIVE, 'category' => 'A', 'approval_status' => Client::APPROVAL_APPROVED,
            'primary_contact_phone' => '9825011111', 'organization_id' => $org->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function dueDates(string $serviceNameLike): array
    {
        return ServiceDue::query()->whereHas('clientService', fn ($q) => $q->where('client_id', $this->client->id)->where('status', 'Active')
            ->whereHas('service', fn ($s) => $s->where('name', 'like', $serviceNameLike)))
            ->orderBy('due_date')->get()->map(fn ($d) => $d->due_date->toDateString().' '.$d->remarks)->all();
    }

    public function test_catalog_dates_for_fy_2026_27(): void
    {
        $d = fn ($item) => array_map(fn ($x) => $x[1]->toDateString(), ComplianceCatalog::datesFor($item, 2026));
        $this->assertSame('2026-05-11', $d('GSTR1_M')[0]);
        $this->assertSame('2027-04-20', $d('GSTR3B_M')[11]);
        $this->assertSame(['2026-07-22', '2026-10-22', '2027-01-22', '2027-04-22'], $d('GSTR3B_Q22'));
        $this->assertSame(['2026-05-25', '2026-06-25', '2026-08-25', '2026-09-25', '2026-11-25', '2026-12-25', '2027-02-25', '2027-03-25'], $d('PMT06'));
        $this->assertSame('2027-04-30', $d('TDS_PAY')[11]);
        $this->assertSame(['2026-07-31', '2026-10-31', '2027-01-31', '2027-05-31'], $d('TDS_RET'));
        $this->assertSame(['2026-06-15', '2026-09-15', '2026-12-15', '2027-03-15'], $d('ADV_TAX'));
        $this->assertSame(['2026-08-31'], $d('ITR_AUG'));
        $this->assertSame(['2026-11-29'], $d('MGT7'));
        $this->assertSame(['2026-12-31'], $d('GSTR9'));
    }

    public function test_ticking_registrations_creates_due_dates_and_reminders_and_unticking_removes_them(): void
    {
        $this->actingAs($this->partner)->get(route('clients.compliance.edit', $this->client))->assertOk()
            ->assertSee('Monthly (GSTR-1 on 11th, GSTR-3B on 20th)')->assertSee('value="gst_monthly" checked', false);

        $this->actingAs($this->partner)->put(route('clients.compliance.update', $this->client), [
            'regs' => ['gst' => 'gst_monthly', 'gst_annual' => 'gst_annual', 'tds' => 'tds', 'advance_tax' => 'advance_tax', 'itr' => 'itr_audit', 'roc' => 'roc_company'],
            'data_reminders' => '1',
        ])->assertRedirect(route('clients.compliance.edit', $this->client));

        // GSTR-3B for Nov 2026 is due 20 Dec 2026; 12 months ahead
        $g3b = $this->dueDates('GSTR-3B%');
        $this->assertSame('2026-12-20 Period: Nov 2026', $g3b[0]);
        $this->assertCount(12, $g3b);
        $this->assertSame(['2026-12-31 Period: FY 2025-26'], $this->dueDates('GSTR-9%'));
        $this->assertSame('2026-12-15 Period: 3rd instalment (75%) FY 2026-27', $this->dueDates('Advance tax')[0]);
        $this->assertSame('2027-09-30 Period: FY 2026-27', $this->dueDates('Tax audit report')[0]);
        $this->assertSame('2027-01-31 Period: Q3 (Oct–Dec 2026)', $this->dueDates('TDS return%')[0]);

        // shared monthly WhatsApp data reminders
        $gst = RecurringReminder::where('auto_key', 'gst_monthly')->firstOrFail();
        $this->assertTrue($gst->clients()->whereKey($this->client->id)->exists());
        $adv = RecurringReminder::where('auto_key', 'advance_tax')->firstOrFail();
        $this->assertSame([6, 9, 12, 3], $adv->months);
        $this->assertStringContainsString('Jun, Sep, Dec', $adv->scheduleLabel());

        // switch to QRMP: monthly GST filings stop, future dues removed, QRMP dues added
        $this->actingAs($this->partner)->put(route('clients.compliance.update', $this->client), [
            'regs' => ['gst' => 'gst_qrmp', 'tds' => 'tds'], 'gst_state_group' => 'X', 'data_reminders' => '1',
        ]);
        $this->assertSame([], $this->dueDates('GSTR-3B (monthly)'));
        $this->assertSame('2027-01-22 Period: Q3 (Oct–Dec 2026)', $this->dueDates('GSTR-3B (QRMP%')[0]);
        $this->assertSame('2026-12-25 Period: Nov 2026', $this->dueDates('PMT-06%')[0]);
        $this->assertFalse($gst->clients()->whereKey($this->client->id)->exists());
        $this->assertTrue(RecurringReminder::where('auto_key', 'gst_qrmp')->firstOrFail()->clients()->whereKey($this->client->id)->exists());

        // saving again adds nothing twice
        $before = ServiceDue::count();
        app(CompliancePlanner::class)->rollForward();
        $this->assertSame($before, ServiceDue::count());
    }

    public function test_roll_forward_adds_next_months_and_quarterly_reminder_runs_only_in_its_months(): void
    {
        app(CompliancePlanner::class)->apply($this->client, ['gst_qrmp', 'tds'], ['data_reminders' => true]);
        Carbon::setTestNow(Carbon::parse('2027-01-02 09:00', 'Asia/Kolkata'));
        $this->assertGreaterThan(0, app(CompliancePlanner::class)->rollForward());
        $this->assertContains('2028-01-07 Period: Dec 2027', $this->dueDates('TDS deposit'));

        app(RecurringReminderService::class)->generateDue();
        $qrmp = RecurringReminder::where('auto_key', 'gst_qrmp')->firstOrFail();
        $pmt = RecurringReminder::where('auto_key', 'gst_qrmp_pmt')->firstOrFail();
        $this->assertSame(1, RecurringReminderRun::where('recurring_reminder_id', $qrmp->id)->count()); // January = after Q3
        $this->assertSame(0, RecurringReminderRun::where('recurring_reminder_id', $pmt->id)->count()); // not a PMT-06 month
        $run = RecurringReminderRun::where('recurring_reminder_id', $qrmp->id)->firstOrFail();
        $this->assertStringContainsString('(October–December 2026)', $run->message('en'));
        $this->assertStringContainsString('ઓક્ટોબર–ડિસેમ્બર 2026', $run->message('gu'));
    }
}
