<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceLineBreaksTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_line_breaks_in_description_and_remarks_show_on_view_and_pdf(): void
    {
        $org = Organization::create(['name' => 'Inv Firm', 'slug' => 'invfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $u = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $c = Client::create(['client_code' => 'I-1', 'name' => 'Beta Co', 'pan' => 'BETAC1234B', 'status' => Client::STATUS_ACTIVE, 'category' => 'A',
            'approval_status' => Client::APPROVAL_APPROVED, 'organization_id' => $org->id]);
        $inv = Invoice::create(['client_id' => $c->id, 'invoice_number' => 'INV-1', 'date' => '2026-12-11', 'due_date' => '2026-12-25', 'status' => 'Draft',
            'subtotal' => 5000, 'tax' => 0, 'total_amount' => 5000, 'notes' => "Bank: HDFC\nA/c 123"]);
        $long = "GST returns for FY 2026-27\nGSTR-1 and GSTR-3B – April to June\n".str_repeat('Detailed working ', 20);
        InvoiceItem::create(['invoice_id' => $inv->id, 'description' => $long, 'amount' => 5000, 'quantity' => 1, 'rate' => 5000]);

        $this->actingAs($u)->get(route('invoices.show', $inv))->assertOk()
            ->assertSee('GST returns for FY 2026-27<br />', false)->assertSee('Bank: HDFC<br />', false);
        $html = view('invoices.pdf', \App\Support\InvoicePdfData::for($inv->fresh(['items', 'client'])))->render();
        $this->assertStringContainsString('GST returns for FY 2026-27<br />', $html);
        $this->assertStringContainsString('Bank: HDFC<br />', $html);
    }
}
