<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireWorkspaceCheck;
use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Check Firm', 'slug' => 'rla', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        $this->user = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'email' => 'p@rla.test', 'password' => 'secret123', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
    }

    private function signedIn(int $checkedSecondsAgo)
    {
        return $this->actingAs($this->user)->withSession([RequireWorkspaceCheck::SESSION_KEY => now()->timestamp - $checkedSecondsAgo]);
    }

    public function test_no_check_within_three_hours(): void
    {
        $this->signedIn(2 * 3600)->get('/home')->assertRedirect(route('dashboard'));
    }

    public function test_after_three_hours_only_workspace_id_is_asked(): void
    {
        $this->signedIn(3 * 3600 + 5)->get(route('tasks.index'))->assertRedirect(route('workspace.check'));

        $this->get(route('workspace.check'))->assertOk()
            ->assertSee('Workspace ID')->assertDontSee('name="password"', false)->assertDontSee('name="email"', false);

        $this->post(route('workspace.check.submit'), ['workspace' => 'RLA '])->assertRedirect(route('tasks.index'));
        $this->get(route('tasks.index'))->assertOk();
    }

    public function test_session_restored_from_remember_me_asks_straight_away(): void
    {
        $this->actingAs($this->user)->withSession([RequireWorkspaceCheck::SESSION_KEY => 0])
            ->get(route('tasks.index'))->assertRedirect(route('workspace.check'));
    }

    public function test_wrong_id_five_times_signs_out(): void
    {
        $this->signedIn(4 * 3600);
        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('workspace.check.submit'), ['workspace' => 'wrong'])->assertSessionHasErrors('workspace');
            $this->assertAuthenticated();
        }
        $this->post(route('workspace.check.submit'), ['workspace' => 'wrong'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_background_requests_get_423_with_check_url(): void
    {
        $this->signedIn(5 * 3600)->getJson(route('search.palette'))->assertStatus(423)->assertJson(['workspace_check' => true]);
    }

    public function test_full_login_counts_as_checked(): void
    {
        $this->post(route('login'), ['workspace' => 'rla', 'email' => 'p@rla.test', 'password' => 'secret123', 'remember' => 1])->assertRedirect();
        $this->get(route('tasks.index'))->assertOk();
    }
}
