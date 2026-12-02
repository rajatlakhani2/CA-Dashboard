<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Firm setting: sign people out after this many minutes without activity.
 * 0 = off (the default since Dec 2026: no inactivity sign-out; the 3-hourly
 * workspace check in RequireWorkspaceCheck is used instead).
 */
class SessionIdle
{
    public const DEFAULT_MINUTES = 0;

    public const MIN_MINUTES = 1;

    public const MAX_MINUTES = 120;

    public static function minutesFor(?User $user): int
    {
        $previous = OrganizationContext::id();
        if (! $previous && $user?->organization_id) {
            OrganizationContext::set((int) $user->organization_id);
        }

        try {
            $value = (int) Setting::get('auto_logout_minutes', (string) self::DEFAULT_MINUTES);
        } finally {
            if (! $previous) {
                OrganizationContext::set(null);
            }
        }

        if ($value <= 0) {
            return 0; // off
        }

        return max(self::MIN_MINUTES, min(self::MAX_MINUTES, $value));
    }
}
