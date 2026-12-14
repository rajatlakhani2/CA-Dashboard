<?php

namespace Tests\Feature;

use App\Models\MfBill;
use App\Models\MfClawback;
use App\Models\MfClient;
use App\Models\MfClientMerge;
use App\Models\MfTrailLine;
use App\Models\Organization;
use App\Models\User;
use App\Services\Mf\MfControls;
use App\Services\Mf\MfPrudentImporter;
use App\Services\Mf\MfReports;
use App\Services\Mf\MfSettings;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MutualFundTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::create(['name' => 'MF Firm', 'slug' => 'mffirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
    }

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function sample(): string
    {
        return file_get_contents(base_path('tests/fixtures/prudent-sample.csv'));
    }

    public function test_combined_file_imports_bills_lines_clawbacks_and_clients_once(): void
    {
        $r = (new MfPrudentImporter)->import(gzencode($this->sample()), 'x.csv.gz');
        $this->assertSame([3, 0, 10, 1], [$r['bills'], $r['skipped'], $r['lines'], $r['clawbacks']]);
        $this->assertSame(['May 2021', 'Jun 2021', 'Aug 2021'], $r['months']);
        $this->assertSame(2, MfClient::count());
        $may = MfBill::where('bill_ref', '1157053')->first();
        $this->assertSame('2021-05-01', $may->pay_month->toDateString());
        $this->assertEqualsWithDelta(9.99, $may->trail_total, 0.001);
        $this->assertEqualsWithDelta(0.99, $may->clawback_total, 0.001);
        $line = MfTrailLine::where('folio', '908109303606')->first();
        $this->assertSame(['Axis', 'Pur', '2021-03-04', 'Kiritkumar Shantilal Rajpopat'], [$line->amc, $line->tran_type, $line->tran_date->toDateString(), $line->family]);
        $this->assertSame('2021-04-01', $line->date_from->toDateString());

        $again = (new MfPrudentImporter)->import($this->sample(), 'again.csv');
        $this->assertSame([0, 3], [$again['bills'], $again['skipped']]);
        $this->assertSame(10, MfTrailLine::count());
    }

    public function test_single_month_csv_uses_period_for_bill_month_and_is_not_double_counted(): void
    {
        $csv = "Trail Details \nFolio No,Sub Group,Client,Scheme,Tran Type,Tran Date,Amount,Date From,Date To,Days,AvgAssets,Net Brokerage Rate %,Brok Amt,Pay. Type\n"
            ."3059939/69,Bhavesh Tulsidas Abhani Family,Bhavesh Tulsidas Abhani,Bandhan Value Fund -Regular Plan-Growth,eSip,17 Feb 21,999.95,01 Oct 26,31 Oct 26,31,1500.00,0.50,0.64,Normal\n";
        $r = (new MfPrudentImporter)->import($csv, 'deal.csv');
        $this->assertSame(1, $r['bills']);
        $this->assertSame('2026-11-01', MfBill::first()->pay_month->toDateString());
        $this->assertNull(MfBill::first()->amount);
        $this->assertSame(1, (new MfPrudentImporter)->import($csv, 'deal.csv')['skipped']);
    }

    public function test_controls_find_missing_month_bill_mismatch_stopped_trail_and_rate_cut(): void
    {
        (new MfPrudentImporter)->import($this->sample());
        $this->assertSame(['2021-07'], collect(MfControls::missingMonths())->map->format('Y-m')->all());

        $bills = MfControls::billCheck()->keyBy(fn ($b) => $b['bill']->bill_ref);
        $this->assertSame('gst', $bills['1157053']['status']);
        $this->assertSame('gst', $bills['1166468']['status']);
        $this->assertSame('flag', $bills['1179630']['status']);

        $stopped = MfControls::trailStopped();
        $this->assertCount(1, $stopped);
        $this->assertSame(['908109303606', 'Jun 2021'], [$stopped[0]['folio'], $stopped[0]['last_month']->format('M Y')]);

        $rates = MfControls::rateChanges();
        $this->assertSame(['Bandhan Value Fund -Regular Plan-Growth', 0.61, 0.5], [$rates[0]['scheme'], $rates[0]['from'], $rates[0]['to']]);
        $this->assertSame(1, MfClawback::count());
    }

    public function test_reports_and_pages(): void
    {
        (new MfPrudentImporter)->import($this->sample());
        $years = MfReports::years();
        $this->assertSame('FY 2021-22', $years[0]['fy']);
        $this->assertEqualsWithDelta(9.99 + 9.77 + 1.32 - 0.99, $years[0]['net'], 0.001);
        $grid = MfReports::clientGrid('month', 'FY 2021-22');
        $bhavesh = collect($grid['clients'])->first(fn ($c) => str_contains($c['name'], 'Bhavesh'));
        $this->assertEqualsWithDelta(1.32, $bhavesh['cells']['2021-08']['comm'], 0.001);
        $this->assertEqualsWithDelta(0.99, $bhavesh['claw'], 0.001);

        $client = MfClient::where('name', 'like', 'Bhavesh%')->first();
        foreach ([route('mf.index'), route('mf.clients'), route('mf.clients.show', $client), route('mf.reports'), route('mf.reports', ['view' => 'month', 'fy' => 'FY 2021-22']),
            route('mf.register'), route('mf.register', ['client' => $client->id, 'fy' => 'FY 2021-22']), route('mf.controls'), route('mf.settings')] as $url) {
            $this->actingAs($this->partner)->get($url)->assertOk();
        }
        $this->actingAs($this->partner)->get(route('mf.controls'))->assertSee('Jul 2021')->assertSee('Axis ELSS');
        $this->actingAs($this->partner)->get(route('mf.reports', ['export' => 'xlsx']))->assertOk()->assertDownload();
        $this->actingAs($this->partner)->get(route('mf.register', ['export' => 'csv']))->assertOk()->assertDownload();
    }

    public function test_upload_merge_and_undo(): void
    {
        $file = UploadedFile::fake()->createWithContent('prudent.csv.gz', gzencode($this->sample()));
        $this->actingAs($this->partner)->post(route('mf.upload'), ['files' => [$file]])->assertRedirect(route('mf.settings'))->assertSessionHas('success');
        $this->assertSame(3, MfBill::count());

        $a = MfClient::where('name', 'like', 'Bhavesh%')->first();
        $b = MfClient::where('name', 'like', 'Kiritkumar%')->first();
        $b->update(['mobile' => '9000000001']);
        $this->actingAs($this->partner)->post(route('mf.clients.merge', $a), ['other_id' => $b->id])->assertRedirect();
        $this->assertSame(10, MfTrailLine::where('mf_client_id', $a->id)->count());
        $this->assertSame('9000000001', $a->fresh()->mobile);

        $this->actingAs($this->partner)->post(route('mf.merges.undo', MfClientMerge::first()))->assertRedirect();
        $restored = MfClient::where('name', 'like', 'Kiritkumar%')->first();
        $this->assertSame(2, MfTrailLine::where('mf_client_id', $restored->id)->count());
        $this->assertNull($a->fresh()->mobile);
    }

    public function test_sync_endpoint_needs_a_valid_token_and_imports(): void
    {
        $this->post('/integrations/prudent/known', ['token' => 'mfp_wrongwrongwrongwrongwrongwrong'])->assertStatus(401);
        $token = MfSettings::newSyncToken();
        OrganizationContext::clear();
        $this->post('/integrations/prudent/known', ['token' => $token])->assertOk()->assertJson(['ok' => true, 'bills' => []])
            ->assertHeader('Access-Control-Allow-Origin', 'https://www.prudentcorporate.com');
        $csv = "Trail Details \nFolio No,Sub Group,Client,Scheme,Tran Type,Tran Date,Amount,Date From,Date To,Days,AvgAssets,Net Brokerage Rate %,Brok Amt,Pay. Type\n"
            ."3059939/69,Bhavesh Tulsidas Abhani Family,Bhavesh Tulsidas Abhani,Bandhan Value Fund -Regular Plan-Growth,eSip,17 Feb 21,999.95,01 Oct 26,31 Oct 26,31,1500.00,0.50,0.64,Normal\n";
        $this->post('/integrations/prudent/push', ['token' => $token, 'csv' => $csv,
            'meta' => json_encode(['BillId' => 2564353, 'BMonth' => 'NOV-26', 'FAmt' => 0.76, 'ExistCode' => '307480', 'BankName' => 'CAS-HDFC', 'ChqNo' => '2564353'])])
            ->assertOk()->assertJson(['ok' => true, 'bills' => 1, 'lines' => 1]);
        OrganizationContext::set($this->org->id);
        $bill = MfBill::first();
        $this->assertSame(['2564353', '2026-11-01', $this->org->id], [$bill->bill_ref, $bill->pay_month->toDateString(), $bill->organization_id]);
        $this->assertSame($this->org->id, MfTrailLine::first()->organization_id);
    }

    public function test_staff_and_other_firms_cannot_see_mf(): void
    {
        (new MfPrudentImporter)->import($this->sample());
        $staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->actingAs($staff)->get(route('mf.index'))->assertForbidden();

        $other = Organization::create(['name' => 'Other', 'slug' => 'other', 'plan' => 'professional', 'seat_limit' => 5, 'is_active' => true]);
        OrganizationContext::set($other->id);
        $this->assertSame(0, MfBill::count());
        $this->assertSame(0, MfTrailLine::count());
    }
}
