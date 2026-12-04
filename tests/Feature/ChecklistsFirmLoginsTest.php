<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientCredential;
use App\Models\ClientDocList;
use App\Models\DocList;
use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecklistsFirmLoginsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    private User $manager;

    private User $staff;

    private Client $mine;

    private Client $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::create(['name' => 'CL Firm', 'slug' => 'clfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $withVault = fn ($role) => array_merge(ModuleAccess::defaultsForRole($role), ['credentials' => true]);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'module_access' => $withVault('partner')]);
        $this->manager = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'manager', 'module_access' => $withVault('manager')]);
        $this->staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'module_access' => $withVault('staff')]);
        $mk = fn ($code, $name, $mgr) => Client::create(['client_code' => $code, 'name' => $name, 'pan' => 'ABCDE'.rand(1000, 9999).'F', 'status' => Client::STATUS_ACTIVE, 'category' => 'A',
            'approval_status' => Client::APPROVAL_APPROVED, 'primary_contact_name' => 'Hiren', 'primary_contact_phone' => '9825033333', 'manager_id' => $mgr, 'organization_id' => $this->org->id]);
        $this->mine = $mk('CL-1', 'Mine Traders', $this->staff->id);
        $this->other = $mk('CL-2', 'Other Traders', $this->partner->id);
    }

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_library_has_starter_lists_and_sending_tracks_and_ticks(): void
    {
        $this->actingAs($this->staff)->get(route('doc-lists.index'))->assertOk()->assertSee('DSC – Individual (Class 3)')->assertSee('New GST registration – Proprietor');
        $dsc = DocList::where('seed_key', 'dsc_individual')->firstOrFail();
        $this->actingAs($this->staff)->get(route('doc-lists.show', $dsc))->assertOk()->assertSee('PAN કાર્ડ');

        $wa = $this->actingAs($this->staff)->postJson(route('doc-lists.assign', $dsc), ['client_id' => $this->mine->id])->assertOk()->json('whatsapp');
        $this->assertSame('919825033333', $wa['phone']);
        $this->assertStringContainsString('1. PAN card', $wa['en']);
        $this->assertStringContainsString('આધાર કાર્ડ', $wa['gu']);
        $row = ClientDocList::firstOrFail();
        $this->actingAs($this->staff)->postJson($wa['mark_url'])->assertOk();
        $this->assertNotNull($row->fresh()->sent_at);

        // tick two documents, the reminder lists only the rest
        $this->actingAs($this->staff)->postJson(route('client-doc-lists.toggle', $row), ['index' => 0])->assertOk();
        $res = $this->actingAs($this->staff)->postJson(route('client-doc-lists.toggle', $row), ['index' => 2])->assertOk()->json();
        $this->assertSame([0, 2], $res['received']);
        $this->assertStringContainsString('still pending', $res['whatsapp']['en']);
        $this->assertStringNotContainsString('PAN card', $res['whatsapp']['en']);
        $this->actingAs($this->staff)->get(route('clients.show', $this->mine))->assertOk()->assertSee('Document lists')->assertSee('2 of 5 received');

        // a staff member cannot send to a client that isn't theirs, nor edit the library
        $this->actingAs($this->staff)->postJson(route('doc-lists.assign', $dsc), ['client_id' => $this->other->id])->assertForbidden();
        $this->actingAs($this->staff)->get(route('doc-lists.create'))->assertForbidden();

        $this->actingAs($this->manager)->post(route('doc-lists.store'), ['title' => 'Office timings note', 'category' => 'Note', 'notes' => 'Office closes at 7 PM.'])->assertRedirect();
        $this->assertSame([], DocList::where('title', 'Office timings note')->first()->items);
    }

    public function test_firm_logins_are_partner_only_and_staff_see_only_their_clients(): void
    {
        $this->actingAs($this->partner)->post(route('credentials.store'), ['firm' => 1, 'portal_name' => 'Income-tax CA login', 'category' => 'IT', 'username' => 'ARCA123', 'password' => 'Secret#1'])
            ->assertRedirect(route('credentials.index', ['tab' => 'firm']));
        $firm = ClientCredential::whereNull('client_id')->firstOrFail();
        $this->assertSame($this->org->id, (int) $firm->organization_id);
        ClientCredential::create(['client_id' => $this->mine->id, 'portal_name' => 'GST portal', 'category' => 'GST', 'username' => 'mine-gst', 'password' => 'p1']);
        ClientCredential::create(['client_id' => $this->other->id, 'portal_name' => 'GST portal', 'category' => 'GST', 'username' => 'other-gst', 'password' => 'p2']);

        $this->actingAs($this->partner)->get(route('credentials.index', ['tab' => 'firm']))->assertOk()->assertSee('ARCA123')->assertDontSee('mine-gst');
        $this->actingAs($this->partner)->get(route('credentials.index'))->assertSee('mine-gst')->assertSee('other-gst')->assertDontSee('ARCA123');

        $this->actingAs($this->manager)->get(route('credentials.index', ['tab' => 'firm']))->assertOk()->assertDontSee('ARCA123')->assertDontSee('Firm logins');
        $this->actingAs($this->manager)->post(route('credentials.store'), ['firm' => 1, 'portal_name' => 'X', 'username' => 'y'])->assertForbidden();
        $this->actingAs($this->manager)->postJson(route('credentials.audit', $firm), ['action' => 'revealed_password'])->assertForbidden();

        $this->actingAs($this->staff)->get(route('credentials.index'))->assertOk()->assertSee('mine-gst')->assertDontSee('other-gst')->assertDontSee('ARCA123');
    }

    public function test_passwords_never_leak_between_workspaces(): void
    {
        ClientCredential::create(['client_id' => $this->mine->id, 'portal_name' => 'GST portal', 'category' => 'GST', 'username' => 'firm-one-user', 'password' => 'p1']);
        $org2 = Organization::create(['name' => 'Other Firm', 'slug' => 'otherfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org2->id);
        $p2 = User::factory()->create(['organization_id' => $org2->id, 'role' => 'partner', 'module_access' => array_merge(ModuleAccess::defaultsForRole('partner'), ['credentials' => true])]);
        $this->actingAs($p2)->get(route('credentials.index'))->assertOk()->assertDontSee('firm-one-user');
    }
}
