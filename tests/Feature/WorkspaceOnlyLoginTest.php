<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class WorkspaceOnlyLoginTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): array
    {
        $org = Organization::create(['name' => 'RLA', 'slug' => 'rla', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        $user = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'email' => 'rajat@example.com', 'password' => bcrypt('Secret#123'),
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $res = $this->post(route('login'), ['workspace' => 'rla', 'email' => 'rajat@example.com', 'password' => 'Secret#123', 'remember' => 1]);
        $recaller = Auth::guard('web')->getRecallerName();
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === $recaller);
        $this->assertNotNull($cookie, 'remember-me cookie set');
        $this->assertNotNull(collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === 'cd_workspace'));

        return [$user, $recaller, $cookie->getValue()];
    }

    public function test_lock_and_coming_back_asks_only_for_rla(): void
    {
        [$user, $recaller, $value] = $this->signIn();

        // "Lock" (and closing the browser / session ending) keeps the device trusted
        $this->withUnencryptedCookie($recaller, $value)->post(route('logout'))->assertRedirect(route('workspace.check'));
        Auth::forgetGuards();
        $this->flushSession();

        $this->withUnencryptedCookie($recaller, $value)->get(route('dashboard'))->assertRedirect(route('workspace.check'));
        $this->withUnencryptedCookie($recaller, $value)->post(route('workspace.check.submit'), ['workspace' => 'rla'])->assertRedirect();
        $this->withUnencryptedCookie($recaller, $value)->get(route('dashboard'))->assertOk();
    }

    public function test_sign_out_of_this_device_needs_password_again(): void
    {
        [$user, $recaller, $value] = $this->signIn();
        $this->withUnencryptedCookie($recaller, $value)->post(route('logout'), ['full' => 1])->assertRedirect(route('login'));
        Auth::forgetGuards();
        $this->flushSession();
        $this->withUnencryptedCookie($recaller, $value)->get(route('dashboard'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_login_form_remembers_workspace_and_keeps_me_signed_in_is_ticked(): void
    {
        $this->withCookie('cd_workspace', 'rla')->get(route('login'))->assertOk()
            ->assertSee('value="rla"', false)->assertSee('name="remember" type="checkbox" value="1" checked', false);
    }
}
