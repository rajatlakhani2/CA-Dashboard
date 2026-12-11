<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organization;
use App\Models\User;
use App\Support\Gstin;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientFromGstinTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_decode_gives_pan_state_type_and_checks_the_last_digit(): void
    {
        $d = Gstin::decode('27aapfu0939f1zv');
        $this->assertTrue($d['valid']);
        $this->assertSame('AAPFU0939F', $d['pan']);
        $this->assertSame('Maharashtra', $d['state']);
        $this->assertSame('Partnership', $d['entity_type']);
        $this->assertFalse(Gstin::decode('27AAPFU0939F1ZX')['valid']);
        $this->assertStringContainsString('15 characters', Gstin::decode('27AAPFU')['error']);
        $this->assertSame('Proprietorship', Gstin::decode('24ABCPD1234E1Z'.Gstin::checkDigit('24ABCPD1234E1Z'))['entity_type']);
    }

    public function test_reads_the_text_copied_from_the_gst_portal(): void
    {
        $text = "Search Taxpayer\nGSTIN/UIN of the Taxpayer\n24ABCPD1234E1ZQ\nLegal Name of Business\nDHRUV RAMESHBHAI PATEL\nTrade Name\nSHREE GANESH TRADERS\n"
            ."Effective Date of registration\n01/07/2017\nConstitution of Business\nProprietorship\nGSTIN / UIN Status\nActive\nTaxpayer Type\nRegular\n"
            ."Principal Place of Business\n12, Shukan Complex, Near Vandematram Circle, Gota, Ahmedabad, Gujarat, 382481\n"
            ."Nature Of Core Business Activity\nWholesale Business\n";
        $f = Gstin::parsePortalText($text);
        $this->assertSame('DHRUV RAMESHBHAI PATEL', $f['legal_name']);
        $this->assertSame('SHREE GANESH TRADERS', $f['trade_name']);
        $this->assertSame('Proprietorship', $f['entity_type']);
        $this->assertSame('382481', $f['pincode']);
        $this->assertStringContainsString('Gota, Ahmedabad', $f['address']);
        $this->assertSame('Active', $f['status']);
        $this->assertSame('Wholesale Business', $f['business_activity']);

        $f2 = Gstin::parsePortalText("Legal Name of Business: ACME INFRA PRIVATE LIMITED\nConstitution of Business: Private Limited Company\nPrincipal Place of Business: Plot 5, GIDC, Vadodara, Gujarat, 390010");
        $this->assertSame('ACME INFRA PRIVATE LIMITED', $f2['legal_name']);
        $this->assertSame('Private Limited', $f2['entity_type']);
    }

    public function test_lookup_warns_about_existing_client_and_create_page_has_the_box(): void
    {
        $org = Organization::create(['name' => 'G Firm', 'slug' => 'gfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $u = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        Client::create(['client_code' => 'G-1', 'name' => 'Usha Partners', 'pan' => 'AAPFU0939F', 'status' => Client::STATUS_ACTIVE, 'category' => 'A',
            'approval_status' => Client::APPROVAL_APPROVED, 'organization_id' => $org->id]);

        $this->actingAs($u)->getJson(route('clients.gstin-lookup', ['gstin' => '27AAPFU0939F1ZV']))->assertOk()
            ->assertJson(['valid' => true, 'pan' => 'AAPFU0939F', 'existing' => ['name' => 'Usha Partners', 'same_gstin' => false]]);
        $this->actingAs($u)->postJson(route('clients.gstin-parse'), ['text' => "Legal Name of Business\nX LLP\nConstitution of Business\nLimited Liability Partnership"])
            ->assertOk()->assertJson(['ok' => true, 'fields' => ['entity_type' => 'LLP']]);
        $this->actingAs($u)->get(route('clients.create'))->assertOk()->assertSee('Create from GSTIN')->assertSee('<option>HUF</option>', false);
    }
}
