<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TallyHelperTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Firm', 'slug' => 'firm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $this->partner = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
    }

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_tab_offers_the_setup_and_needs_a_login(): void
    {
        $this->get(route('tools.financials'))->assertRedirect();
        $this->get(route('tools.tally-helper'))->assertRedirect();

        $this->actingAs($this->partner)->get(route('tools.financials'))
            ->assertOk()
            ->assertSee('Download Tally Helper setup')
            ->assertSee(route('tools.tally-helper'), false);
    }

    public function test_setup_file_is_for_this_site_and_its_package_link_works_without_login(): void
    {
        $bat = $this->actingAs($this->partner)->get('https://app.example.in/tools/financials/tally-helper')
            ->assertOk()
            ->assertDownload('CA Dashboard Tally Helper Setup.bat')
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/__[A-Z_]+__/', str_replace('__PLACEHOLDERS__', '', $bat));
        $this->assertStringContainsString("\$Site = 'https://app.example.in'", $bat);
        $this->assertMatchesRegularExpression("/PkgUrl = '([^']+)'/", $bat);
        preg_match("/PkgUrl = '([^']+)'/", $bat, $m);
        preg_match("/PkgSha = '([^']+)'/", $bat, $sha);

        auth()->logout();
        $file = $this->get($m[1])->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertSame($sha[1], hash_file('sha256', $file));

        $this->get(strtok($m[1], '?'))->assertForbidden();
        $this->travel(3)->days();
        $this->get($m[1])->assertForbidden();
    }

    public function test_package_holds_the_program_only(): void
    {
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open(resource_path('tally-helper/tool.pkg')));
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $this->assertContains('helper.py', $names);
        $this->assertSame([], array_values(array_filter($names, fn ($n) => ! preg_match('/^(\w+\.py|requirements\.txt|version\.txt)$/', $n))));
        $this->assertSame(json_decode(file_get_contents(resource_path('tally-helper/version.json')), true)['version'], $zip->getFromName('version.txt'));
    }

    public function test_can_be_switched_off(): void
    {
        config(['services.fs_tool.enabled' => false]);
        $this->actingAs($this->partner)->get(route('tools.financials'))->assertNotFound();
        $this->actingAs($this->partner)->get(route('tools.tally-helper'))->assertNotFound();
    }
}
