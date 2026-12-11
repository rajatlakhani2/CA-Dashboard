<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Support\DemoWorkspace;
use App\Support\ThemePreset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show(Request $request)
    {
        if (session('session_expired')) {
            $request->session()->regenerateToken();
        }

        $workspace = old('workspace', session('workspace_slug', request('workspace', request()->cookie(self::WORKSPACE_COOKIE))));

        return view('auth.login', [
            'workspace' => $workspace,
            'themePreset' => ThemePreset::resolveForLogin($workspace),
        ]);
    }

    /** Remembers the Workspace ID on this device so the login form is filled in. */
    public const WORKSPACE_COOKIE = 'cd_workspace';

    /**
     * End this session but keep the device trusted ("Keep me signed in"): the next visit asks
     * only for the Workspace ID. Without a trusted device it is a normal sign-out.
     */
    public static function lockOrSignOut(Request $request, bool $full = false): bool
    {
        $guard = Auth::guard('web');
        $trusted = ! $full && $request->cookies->has($guard->getRecallerName());
        if ($trusted) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $trusted;
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'workspace' => ['required', 'string', 'max:48'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $slug = strtolower(trim($validated['workspace']));
        $organization = Organization::where('slug', $slug)->where('is_active', true)->first();

        if (! $organization) {
            throw ValidationException::withMessages([
                'workspace' => 'Workspace not found. Check the ID from your firm admin or registration email.',
            ]);
        }

        $user = User::where('organization_id', $organization->id)
            ->where('email', strtolower($validated['email']))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records for this workspace.',
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        \Illuminate\Support\Facades\Cookie::queue(self::WORKSPACE_COOKIE, $organization->slug, 60 * 24 * 400);
        $request->session()->put('workspace_slug', $organization->slug);
        \App\Http\Middleware\RequireWorkspaceCheck::markChecked($request);

        if (DemoWorkspace::isDemoOrganization($organization)) {
            $user->forceFill(['demo_tour_completed_at' => null])->save();
            $request->session()->forget('demo_tour_dismissed');
            $request->session()->put('demo_tour_pending', true);
            $request->session()->flash('demo_tour_fresh_start', true);
        }

        if (DemoWorkspace::isDemoOrganization($organization)) {
            return redirect()->intended(route('dashboard'));
        }

        if ($user->isArticle() && $user->canAccessModule('tasks')) {
            return redirect()->intended(route('tasks.index'));
        }

        if ($user->canAccessModule('dashboard')) {
            return redirect()->intended(route('dashboard'));
        }

        if ($user->canAccessModule('tasks')) {
            return redirect()->intended(route('tasks.index'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $locked = self::lockOrSignOut($request, $request->boolean('full'));
        if ($locked) {
            return redirect()->route('workspace.check')
                ->with('status', $request->input('reason') === 'idle' ? 'Locked after a period of inactivity. Enter your Workspace ID to continue.' : 'Locked. Enter your Workspace ID to continue.');
        }

        if ($request->input('reason') === 'idle') {
            return redirect()->route('login')
                ->with('status', 'You were signed out after a period of inactivity. Please sign in again.');
        }

        return redirect()->route('login');
    }
}
