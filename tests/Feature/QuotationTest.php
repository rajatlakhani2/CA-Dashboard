<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organization;
use App\Models\Quotation;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::create(['name' => 'R Firm', 'slug' => 'rfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
    }

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'client_name' => 'Shree Ganesh Traders', 'address' => "12 Market Road\nAhmedabad", 'gstin_pan' => '24ABCDE1234F1Z5',
            'quote_date' => '2026-12-29', 'fy' => '2026-27', 'amount_mode' => 'both',
            'items' => [
                ['service' => 'Monthly GST Returns', 'description' => 'GSTR-1 and GSTR-3B', 'billing' => 'Monthly', 'amount' => '2500'],
                ['service' => 'Statutory Audit', 'description' => 'Companies Act audit', 'billing' => 'Annual', 'amount' => '20000'],
                ['service' => 'ROC Annual Compliance', 'description' => 'AOC-4, MGT-7', 'billing' => 'Annual', 'amount' => '7500'],
            ],
            'terms' => "GST extra.\nPay in 7 days.",
        ], $over);
    }

    public function test_partner_creates_quotation_with_fees_per_service_and_total(): void
    {
        $this->actingAs($this->partner)->get(route('quotations.create'))->assertOk()->assertSee('Statutory Audit')->assertSee('ROC Annual Compliance')->assertSee('QT/2026-27/001', false);

        $res = $this->actingAs($this->partner)->post(route("quotations.store"), $this->payload());
        $q = Quotation::first();
        $res->assertRedirect(route('quotations.show', $q));
        $this->assertSame('QT/2026-27/001', $q->quotation_number);
        $this->assertSame(30000.0, $q->total_amount);
        $this->assertFalse($q->total_overridden);
        $this->assertCount(3, $q->items);

        $this->actingAs($this->partner)->get(route('quotations.show', $q))->assertOk()
            ->assertSee('QUOTATION')->assertSee('Shree Ganesh Traders')->assertSee('₹ 30,000/-', false)
            ->assertSee('Rupees Thirty Thousand Only, plus GST as applicable')->assertSee('per month')->assertSee('all three services')->assertDontSee('Valid for');
    }

    public function test_typed_total_overrides_sum_and_total_only_hides_service_fees(): void
    {
        $this->actingAs($this->partner)->post(route('quotations.store'), $this->payload(['total_amount' => '50000']));
        $q = Quotation::first();
        $this->assertSame(50000.0, $q->total_amount);
        $this->assertTrue($q->total_overridden);

        $this->actingAs($this->partner)->post(route('quotations.store'), $this->payload(['amount_mode' => 'total', 'total_amount' => '50000',
            'items' => [['service' => 'Tax Audit', 'billing' => 'Annual'], ['service' => 'TDS Returns', 'billing' => 'Quarterly']]]));
        $lump = Quotation::latest('id')->first();
        $this->assertSame('QT/2026-27/002', $lump->quotation_number);
        $this->assertSame(50000.0, $lump->total_amount);
        $this->actingAs($this->partner)->get(route('quotations.show', $lump))->assertOk()->assertDontSee('Fees (₹)', false)->assertSee('₹ 50,000/-', false);

        // total-only without any figure is refused
        $this->actingAs($this->partner)->post(route('quotations.store'), $this->payload(['amount_mode' => 'total', 'total_amount' => '',
            'items' => [['service' => 'Tax Audit']]]))->assertSessionHasErrors('total_amount');

        // fees per service only: no total row
        $this->actingAs($this->partner)->post(route('quotations.store'), $this->payload(['amount_mode' => 'items']));
        $items = Quotation::latest('id')->first();
        $this->assertSame(30000.0, $items->total_amount);
        $this->actingAs($this->partner)->get(route('quotations.show', $items))->assertDontSee('Total professional fees');
    }

    public function test_pick_existing_client_status_copy_pdf_and_edit(): void
    {
        $client = Client::factory()->create(['organization_id' => $this->org->id, 'name' => 'Acme Infra Pvt Ltd', 'pan' => 'AAACA1234A']);
        $this->actingAs($this->partner)->get(route('quotations.create', ['client_id' => $client->id]))->assertOk()->assertSee('Acme Infra Pvt Ltd');
        $this->actingAs($this->partner)->post(route('quotations.store'), $this->payload(['client_id' => $client->id, 'client_name' => 'Acme Infra Pvt Ltd']));
        $q = Quotation::first();
        $this->assertSame($client->id, $q->client_id);

        $this->actingAs($this->partner)->patch(route('quotations.status', $q), ['status' => 'sent'])->assertRedirect();
        $this->assertSame('sent', $q->fresh()->status);

        $pdf = $this->actingAs($this->partner)->get(route('quotations.pdf', $q));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->actingAs($this->partner)->get(route('quotations.create', ['copy' => $q->id]))->assertOk()->assertSee('QT/2026-27/002', false);

        $this->actingAs($this->partner)->put(route('quotations.update', $q), $this->payload(['quotation_number' => $q->quotation_number, 'client_name' => 'Acme Infra Pvt Ltd',
            'items' => [['service' => 'Statutory Audit', 'billing' => 'Annual', 'amount' => '35000']]]))->assertRedirect();
        $this->assertSame(35000.0, $q->fresh()->total_amount);
        $this->actingAs($this->partner)->get(route('quotations.index'))->assertOk()->assertSee($q->quotation_number)->assertSee('View PDF')->assertSee(route('quotations.show', $q), false);
    }

    public function test_staff_cannot_open_quotations_and_other_firms_cannot_see_them(): void
    {
        $staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->actingAs($staff)->get(route('quotations.index'))->assertForbidden();

        $this->actingAs($this->partner)->post(route('quotations.store'), $this->payload());
        $q = Quotation::first();

        $other = Organization::create(['name' => 'Other', 'slug' => 'other', 'plan' => 'professional', 'seat_limit' => 5, 'is_active' => true]);
        OrganizationContext::set($other->id);
        $otherPartner = User::factory()->create(['organization_id' => $other->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->actingAs($otherPartner)->get(route('quotations.show', $q->id))->assertNotFound();
    }
}
