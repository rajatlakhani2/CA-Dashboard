<?php

namespace Tests\Feature;

use App\Models\LicClientPayment;
use App\Models\LicHolderMerge;
use App\Models\LicPolicy;
use App\Models\LicPolicyholder;
use App\Models\Organization;
use App\Models\User;
use App\Services\Lic\LicControls;
use App\Services\Lic\LicImporter;
use App\Services\Lic\LicReminders;
use App\Services\Lic\LicSchedule;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LicControlsReportsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00', 'Asia/Kolkata'));
        $this->org = Organization::create(['name' => 'LIC Firm', 'slug' => 'licfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function seedLic(): void
    {
        $imp = app(LicImporter::class);
        // yearly Jeevan Umang, first year 13-12-2024 (bonus correct), second year 13-12-2025 paid; 13-12-2026 now due
        $imp->importPdf(LicAgencyTest::billPdf(2, 2025, 1, '17/02/2025', [['GUPTA GIRISHKUMAR MAHENDRAKUMAR', '937708524', '745-15', '13/12/2024', '13/12/2024', '11/02/2025', 49171, 9834.2]], 3933.68, 742), 'g1.pdf');
        $imp->importPdf(LicAgencyTest::billPdf(12, 2025, 2, '31/12/2025', [['GUPTA GIRISHKUMAR MAHENDRAKUMAR', '937708524', '745-15', '13/12/2025', '13/12/2024', '20/12/2025', 49171, 3687.83]], 0, 74), 'g2.pdf');
        // same person twice; first-year bill paid with a SHORT bonus (should be 40% of 4017.25 = 1606.90)
        $imp->importPdf(LicAgencyTest::billPdf(7, 2024, 5, '31/07/2024', [['LAKHANI SAHIL VINODBHAI', '937705976', '745-15', '13/04/2024', '13/04/2024', '22/07/2024', 16069, 4017.25]], 1000, 0), 's1.pdf');
        $imp->importPdf(LicAgencyTest::billPdf(9, 2024, 4, '30/09/2024', [['SAHIL VINOD LAKHANI', '937707376', '745-15', '28/09/2024', '28/09/2024', '30/09/2024', 20086, 5021.5]], 2008.6, 0), 's2.pdf');
        $imp->finish(true);
    }

    public function test_client_paid_mark_moves_off_reminders_and_flags_missing_commission(): void
    {
        $this->seedLic();
        $gupta = LicPolicy::where('policy_no', '937708524')->first();
        $this->assertTrue(LicReminders::candidates()->contains(fn ($r) => $r['policy_no'] === '937708524'));

        $this->actingAs($this->partner)->post(route('lic.client-paid'), ['policy_id' => $gupta->id, 'due' => '2026-12-13', 'paid_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, LicClientPayment::count());

        $row = (new LicSchedule)->forPolicy($gupta->fresh(['lines.bill', 'holder']))->first(fn ($r) => $r['due']->toDateString() === '2026-12-13');
        $this->assertSame(LicSchedule::AWAITED, $row['status']);
        $this->assertSame('2027-01-12', $row['commission_by']->toDateString());
        $this->assertFalse(LicReminders::candidates()->contains(fn ($r) => $r['policy_no'] === '937708524'));

        // 31 days after the due date with no bill → exception
        $late = (new LicSchedule(Carbon::parse('2027-01-13')))->forPolicy($gupta->fresh(['lines.bill', 'holder']))->first(fn ($r) => $r['due']->toDateString() === '2026-12-13');
        $this->assertSame(LicSchedule::NO_COMM, $late['status']);

        $this->actingAs($this->partner)->get(route('lic.controls'))->assertOk()->assertSee('Client paid – commission awaited')->assertSee('937708524');
        $this->actingAs($this->partner)->delete(route('lic.client-paid.undo', LicClientPayment::first()))->assertRedirect();
        $this->assertSame(0, LicClientPayment::count());
    }

    public function test_merge_and_undo_keep_a_trail(): void
    {
        $this->seedLic();
        $a = LicPolicyholder::where('name', 'like', 'LAKHANI SAHIL%')->first();
        $b = LicPolicyholder::where('name', 'SAHIL VINOD LAKHANI')->first();
        $b->update(['mobile' => '9000000002']);

        $this->actingAs($this->partner)->post(route('lic.holders.merge', $a), ['other_id' => $b->id])->assertRedirect(route('lic.holders.show', $a));
        $a->refresh();
        $this->assertNull(LicPolicyholder::find($b->id));
        $this->assertSame(2, $a->policies()->count());
        $this->assertSame(['SAHIL VINOD LAKHANI'], $a->other_names);
        $this->assertSame('9000000002', $a->mobile);
        $this->actingAs($this->partner)->get(route('lic.holders.show', $a))->assertOk()->assertSee('Also on LIC bills as')->assertSee('Undo');

        // a re-run of the importer keeps the merged policies together
        app(LicImporter::class)->finish(true);
        $this->assertSame(2, $a->policies()->count());

        $merge = LicHolderMerge::first();
        $this->actingAs($this->partner)->post(route('lic.merges.undo', $merge))->assertRedirect();
        $a->refresh();
        $this->assertSame(1, $a->policies()->count());
        $this->assertNull($a->mobile);
        $this->assertEmpty($a->other_names ?? []);
        $restored = LicPolicyholder::where('name', 'SAHIL VINOD LAKHANI')->first();
        $this->assertSame('9000000002', $restored->mobile);
        $this->assertSame('937707376', $restored->policies()->value('policy_no'));
        $this->assertNotNull($merge->fresh()->undone_at);
    }

    public function test_controls_find_short_bonus_missing_months_and_tds(): void
    {
        $this->seedLic();
        $bonus = LicControls::bonusCheck();
        $short = $bonus->firstWhere('flag', true);
        $this->assertSame('Jul 2024 · 5th batch', $short['bill']);
        $this->assertEqualsWithDelta(1606.90, $short['expected'], 0.001);
        $this->assertEqualsWithDelta(-606.90, $short['diff'], 0.001);
        $this->assertSame(1, $bonus->where('flag', true)->count());

        $missing = collect(LicControls::missingMonths())->map->format('Y-m');
        $this->assertTrue($missing->contains('2024-08'));
        $this->assertFalse($missing->contains('2024-09'));

        $tds = LicControls::tdsCheck()->keyBy('fy');
        $this->assertSame('5%', $tds['FY 2024-25']['rate']);
        $this->assertSame('2%', $tds['FY 2025-26']['rate']);
        $this->assertSame(5.0, LicControls::tdsRate(Carbon::parse('2025-03-31')));
        $this->assertSame(2.0, LicControls::tdsRate(Carbon::parse('2025-04-01')));

        $this->actingAs($this->partner)->get(route('lic.controls'))->assertOk()
            ->assertSee('Bonus commission on each bill')->assertSee('Aug 2024')->assertSee('sec. 194D');
    }

    public function test_reports_year_month_register_and_exports(): void
    {
        $this->seedLic();
        $rows = (new LicSchedule)->forPolicies(LicPolicy::with(['holder', 'lines.bill'])->get());
        $grid = LicControls::yearGrid($rows);
        $this->assertSame(['FY 2024-25', 'FY 2025-26'], $grid['years']);
        $gupta = collect($grid['clients'])->first(fn ($c) => str_contains($c['holder'], 'Gupta'));
        $this->assertEqualsWithDelta(49171, $gupta['years']['FY 2024-25']['premium'], 0.01);
        $this->assertEqualsWithDelta(9834.2, $gupta['years']['FY 2024-25']['commission'], 0.01);

        $month = LicControls::monthGrid($rows, 'FY 2025-26');
        $this->assertEqualsWithDelta(3687.83, $month['totals']['2025-12']['commission'], 0.01);

        $this->actingAs($this->partner)->get(route('lic.reports'))->assertOk()->assertSee('Year-wise')->assertSee('FY 2024-25');
        $this->actingAs($this->partner)->get(route('lic.reports', ['view' => 'month', 'fy' => 'FY 2025-26']))->assertOk()->assertSee('Dec 25');
        $this->actingAs($this->partner)->get(route('lic.reports', ['view' => 'register']))->assertOk()->assertSee('Bonus expected')->assertSee('937705976');
        foreach (['year', 'month', 'register'] as $v) {
            $this->actingAs($this->partner)->get(route('lic.reports', ['view' => $v, 'export' => 'xlsx']))->assertOk()->assertDownload();
        }
    }

    public function test_staff_cannot_open_reports_or_mark_payments(): void
    {
        $staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->actingAs($staff)->get(route('lic.reports'))->assertForbidden();
        $this->actingAs($staff)->get(route('lic.controls'))->assertForbidden();
        $this->actingAs($staff)->post(route('lic.client-paid'), ['policy_id' => 1, 'due' => '2026-12-13', 'paid_on' => '2026-12-01'])->assertForbidden();
    }
}
