<?php

namespace App\Services\Lic;

/** Names as LIC prints them: "SURNAME FIRST MIDDLE", or "CHILD/LA PARENT/LP SURNAME" for child plans. */
class LicPolicyholderName
{
    /** The name to greet in a message: the proposer (LP) on child plans, else the full name. */
    public static function greeting(?string $name): string
    {
        $name = trim((string) $name);
        if (preg_match('/(\S+)\/LP\b/i', $name, $m)) {
            return self::title($m[1]);
        }

        return self::title(preg_replace('/\/L[AP]\b/i', '', $name));
    }

    /** "KUHU/LA RAJAT/LP LAKHANI" → "Kuhu (life assured), Rajat (proposer) Lakhani" is too long; keep it readable. */
    public static function readable(?string $name): string
    {
        $name = trim((string) $name);
        if (preg_match('/^(\S+)\/LA\s+(\S+)\/LP\s*(.*)$/i', $name, $m)) {
            return self::title($m[1].' '.$m[3]).' (proposer: '.self::title($m[2]).')';
        }
        if (preg_match('/^(.*?)\s*(\S+)\/LA\s+(\S+)\/LP\s*$/i', $name, $m)) {
            return self::title($m[2].' '.$m[1]).' (proposer: '.self::title($m[3]).')';
        }

        return self::title($name);
    }

    public static function title(string $s): string
    {
        return ucwords(strtolower(trim(preg_replace('/\s+/', ' ', $s))));
    }
}
