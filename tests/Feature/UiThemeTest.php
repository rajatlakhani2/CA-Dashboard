<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_partner_sets_firm_default_and_each_person_can_pick_their_own(): void
    {
        $org = Organization::create(['name' => 'Th Firm', 'slug' => 'thfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $partner = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $staff = User::factory()->create(['organization_id' => $org->id, 'role' => 'staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->assertSame('firm', $staff->fresh()->theme);

        $this->actingAs($staff)->get(route('settings.index'))->assertOk()->assertSee('B · Navy &amp; gold', false)->assertSee('C · Calm teal, compact')->assertDontSee('Firm default theme (for everyone');
        $this->actingAs($staff)->get(route('settings.index'))->assertSee('theme-modern', false);

        $this->actingAs($partner)->put(route('settings.update'), ['name' => $partner->name, 'email' => $partner->email, 'theme' => 'firm', 'ui_theme_default' => 'executive', 'mobile' => '919999999990'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('settings.index'))->assertSee('theme-executive', false);

        $this->actingAs($staff)->put(route('settings.update'), ['name' => $staff->name, 'email' => $staff->email, 'theme' => 'dense', 'ui_theme_default' => 'modern', 'mobile' => '919999999991'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('settings.index'))->assertSee('theme-dense', false);
        $this->assertSame('executive', \App\Models\Setting::get('ui_theme_default')); // staff cannot change the firm default
    }
}
