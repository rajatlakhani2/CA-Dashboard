<?php

namespace App\Support;

class IndianNumber
{
    /** 1234567.5 → "12,34,567.50"; whole numbers without decimals. */
    public static function format(float $v): string
    {
        $neg = $v < 0;
        $v = abs(round($v, 2));
        $int = (string) (int) floor($v);
        $dec = round($v - floor($v), 2);
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $out = $rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3 : $last3;

        return ($neg ? '-' : '').$out.($dec > 0 ? '.'.str_pad((string) round($dec * 100), 2, '0', STR_PAD_LEFT) : '');
    }

    public static function words(int $n): string
    {
        $w = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen',
            'sixteen', 'seventeen', 'eighteen', 'nineteen', 'twenty'];

        return $w[$n] ?? (string) $n;
    }
}
