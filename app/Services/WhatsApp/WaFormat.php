<?php

namespace App\Services\WhatsApp;

/** Builds tidy WhatsApp messages: bold headings, numbered lists, short lines. */
class WaFormat
{
    public const RULE = '━━━━━━━━━━━━';

    public static function title(string $emoji, string $text, ?string $sub = null): string
    {
        return $emoji.' *'.$text.'*'.($sub ? "\n_".$sub.'_' : '');
    }

    /** A section: emoji + UPPER-CASE heading with count, then numbered lines. */
    public static function section(string $emoji, string $heading, array $rows, ?int $total = null, int $max = 8): string
    {
        if (! $rows) {
            return '';
        }
        $total ??= count($rows);
        $out = [$emoji.' *'.mb_strtoupper($heading).'* ('.$total.')'];
        foreach (array_slice(array_values($rows), 0, $max) as $i => $r) {
            $out[] = ($i + 1).'. '.$r;
        }
        if (count($rows) > $max) {
            $out[] = '   …and '.(count($rows) - $max).' more';
        }

        return implode("\n", $out);
    }

    /** "• Label: value" lines, skipping empty values. */
    public static function fields(array $pairs): string
    {
        $out = [];
        foreach ($pairs as $k => $v) {
            if ($v !== null && $v !== '') {
                $out[] = '• '.$k.': *'.$v.'*';
            }
        }

        return implode("\n", $out);
    }

    public static function join(array $blocks): string
    {
        return implode("\n\n", array_values(array_filter($blocks, fn ($b) => trim((string) $b) !== '')));
    }
}
