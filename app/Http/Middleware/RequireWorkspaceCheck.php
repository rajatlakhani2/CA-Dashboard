<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in people stay signed in ("Remember me"), but every 3 hours they confirm their
 * firm's Workspace ID before continuing. No email or password is asked again.
 * A session restored from the Remember-me cookie (e.g. next morning) asks straight away.
 */
class RequireWorkspaceCheck
{
    public const EVERY_SECONDS = 3 * 60 * 60;

    public const SESSION_KEY = 'workspace_checked_at';

    private const SKIP_ROUTES = ['workspace.check', 'workspace.check.submit', 'logout', 'session.ping'];

    public static function markChecked(Request $request): void
    {
        $request->session()->put(self::SESSION_KEY, now()->timestamp);
    }

    public static function isDue(Request $request): bool
    {
        $at = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $at <= 0 || (now()->timestamp - $at) >= self::EVERY_SECONDS;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check() || $request->routeIs(...self::SKIP_ROUTES) || ! self::isDue($request)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Please confirm your Workspace ID to continue.',
                'workspace_check' => true,
                'url' => route('workspace.check'),
            ], 423);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('workspace.check');
    }
}
