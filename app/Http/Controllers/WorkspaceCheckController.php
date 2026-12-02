<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireWorkspaceCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** "Welcome back" screen: confirm the firm's Workspace ID every 3 hours. */
class WorkspaceCheckController extends Controller
{
    private const MAX_TRIES = 5;

    public function show(Request $request)
    {
        if (! RequireWorkspaceCheck::isDue($request)) {
            return redirect()->intended(route('app.home'));
        }

        return view('auth.workspace-check', ['user' => $request->user()]);
    }

    public function check(Request $request)
    {
        $data = $request->validate(['workspace' => ['required', 'string', 'max:48']]);
        $user = $request->user();
        $slug = strtolower((string) $user->organization?->slug);

        if ($slug !== '' && hash_equals($slug, strtolower(trim($data['workspace'])))) {
            $request->session()->forget('workspace_check_tries');
            $request->session()->regenerate();
            RequireWorkspaceCheck::markChecked($request);

            return redirect()->intended(route('app.home'));
        }

        $tries = (int) $request->session()->get('workspace_check_tries', 0) + 1;
        if ($tries >= self::MAX_TRIES) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Too many wrong Workspace IDs. Please sign in again with your email and password.');
        }
        $request->session()->put('workspace_check_tries', $tries);

        throw ValidationException::withMessages([
            'workspace' => 'That is not your firm’s Workspace ID. '.(self::MAX_TRIES - $tries).' tries left.',
        ]);
    }
}
