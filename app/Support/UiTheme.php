<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/** Layout themes A/B/C. Each person picks one, or follows the firm's default. */
class UiTheme
{
    public const THEMES = [
        'modern' => ['A', 'Clean blue', 'White cards, blue buttons, coloured status – like the Action inbox.', ['#2563eb', '#ffffff', '#0c1f4a']],
        'executive' => ['B', 'Navy & gold', 'Formal look: navy number tiles and menu, gold buttons.', ['#a16207', '#0b1a3a', '#eab308']],
        'dense' => ['C', 'Calm teal, compact', 'Teal accents and tighter rows, so more fits on the screen.', ['#0f766e', '#f0fdfa', '#0b2b2a']],
    ];

    public static function firmDefault(): string
    {
        $t = (string) Setting::get('ui_theme_default', 'modern');

        return isset(self::THEMES[$t]) ? $t : 'modern';
    }

    public static function forUser(?User $user): string
    {
        $t = (string) ($user?->theme ?? 'firm');

        return isset(self::THEMES[$t]) ? $t : self::firmDefault();
    }
}
