<?php

namespace App\Services\Lic;

/**
 * Turns an LIC commission bill PDF into lines of text.
 *
 * The bills are simple machine-made PDFs (FPDF / iText, standard Helvetica fonts,
 * WinAnsi encoding), so no PDF library is needed: every content stream is inflated,
 * each piece of text is placed at its (x, y) position, and pieces on the same
 * baseline are joined left to right with wide gaps, like `pdftotext -layout`.
 */
class LicPdfText
{
    /** @return list<string> one entry per text line, top to bottom */
    public static function lines(string $pdf): array
    {
        if (! str_starts_with(ltrim($pdf), '%PDF')) {
            throw new \RuntimeException('Not a PDF file.');
        }
        if (preg_match('#/Encrypt\s#', $pdf)) {
            throw new \RuntimeException('The PDF is password protected.');
        }

        $out = [];
        foreach (self::contentStreams($pdf) as $stream) {
            $pieces = self::textPieces($stream);
            if (! $pieces) {
                continue;
            }
            // group pieces whose baselines are within 3pt (cells of one table row are
            // sometimes drawn a point or two apart), top of page first
            usort($pieces, fn ($a, $b) => $b[1] <=> $a[1]);
            $rows = [];
            $rowY = null;
            foreach ($pieces as [$x, $y, $t]) {
                if ($rowY === null || $rowY - $y > 3) {
                    $rows[] = [];
                    $rowY = $y;
                }
                $rows[count($rows) - 1][] = [$x, $t];
            }
            foreach ($rows as $items) {
                usort($items, fn ($a, $b) => $a[0] <=> $b[0]);
                $line = '';
                foreach ($items as [$x, $t]) {
                    $line .= ($line === '' ? '' : '   ').trim($t);
                }
                if (trim($line) !== '') {
                    $out[] = $line;
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function contentStreams(string $pdf): array
    {
        $streams = [];
        $offset = 0;
        while (preg_match('/<<((?:(?!>>\s*stream).)*?)>>\s*stream\r?\n/s', $pdf, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $dict = $m[1][0];
            $start = $m[0][1] + strlen($m[0][0]);
            $end = strpos($pdf, 'endstream', $start);
            if ($end === false) {
                break;
            }
            $offset = $end + 9;
            if (preg_match('#/Subtype\s*/Image#', $dict) || preg_match('#/Type\s*/(XRef|ObjStm|Metadata)#', $dict)) {
                continue;
            }
            $data = substr($pdf, $start, $end - $start);
            if (preg_match('#/Length\s+(\d+)(?!\s+\d+\s+R)#', $dict, $lm) && (int) $lm[1] <= strlen($data)) {
                $data = substr($data, 0, (int) $lm[1]);
            }
            if (str_contains($dict, '/FlateDecode')) {
                $inflated = @gzuncompress($data);
                if ($inflated === false) {
                    $inflated = @gzuncompress(rtrim($data, "\r\n"));
                }
                if ($inflated === false) {
                    $inflated = @gzinflate(substr($data, 2));
                }
                if ($inflated === false) {
                    continue;
                }
                $data = $inflated;
            } elseif (preg_match('#/Filter#', $dict)) {
                continue;
            }
            if (str_contains($data, 'BT') && (str_contains($data, 'Tj') || str_contains($data, 'TJ'))) {
                $streams[] = $data;
            }
        }

        return $streams;
    }

    /** @return list<array{0: float, 1: float, 2: string}> */
    private static function textPieces(string $s): array
    {
        $pieces = [];
        $stack = [];
        $tm = [1, 0, 0, 1, 0, 0];   // text matrix
        $lm = [0, 0];               // line start
        $leading = 0.0;
        $i = 0;
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) {
                $i++;

                continue;
            }
            if ($c === '%') {
                while ($i < $n && $s[$i] !== "\n" && $s[$i] !== "\r") {
                    $i++;
                }

                continue;
            }
            if ($c === '(') {
                [$str, $i] = self::literal($s, $i);
                $stack[] = $str;

                continue;
            }
            if ($c === '[') {
                $depth = 0;
                $arr = '';
                $j = $i + 1;
                while ($j < $n && $s[$j] !== ']') {
                    if ($s[$j] === '(') {
                        [$str, $j] = self::literal($s, $j);
                        $arr .= $str;

                        continue;
                    }
                    if ($s[$j] === '<' && ($s[$j + 1] ?? '') !== '<') {
                        $k = strpos($s, '>', $j);
                        $arr .= self::hexString(substr($s, $j + 1, $k - $j - 1));
                        $j = $k + 1;

                        continue;
                    }
                    if (preg_match('/\G-?\d*\.?\d+/', $s, $nm, 0, $j)) {
                        if ((float) $nm[0] < -200) {
                            $arr .= ' ';
                        }
                        $j += strlen($nm[0]);

                        continue;
                    }
                    $j++;
                }
                $stack[] = $arr;
                $i = $j + 1;

                continue;
            }
            if ($c === '<' && ($s[$i + 1] ?? '') !== '<') {
                $k = strpos($s, '>', $i);
                $stack[] = self::hexString(substr($s, $i + 1, $k - $i - 1));
                $i = $k + 1;

                continue;
            }
            if (preg_match('/\G[A-Za-z\'"*]+|\G-?\d*\.?\d+(?:[eE]-?\d+)?|\G\/[^\s\/\[\]()<>{}%]+|\G<<|\G>>|\G[{}]/', $s, $m, 0, $i)) {
                $tok = $m[0];
                $i += strlen($tok);
                if (is_numeric($tok) || $tok[0] === '/' || $tok === '<<' || $tok === '>>') {
                    $stack[] = $tok;

                    continue;
                }
                switch ($tok) {
                    case 'BT':
                        $tm = [1, 0, 0, 1, 0, 0];
                        $lm = [0, 0];
                        break;
                    case 'Tm':
                        $a = array_map('floatval', array_slice($stack, -6));
                        if (count($a) === 6) {
                            $tm = $a;
                            $lm = [$a[4], $a[5]];
                        }
                        break;
                    case 'Td':
                    case 'TD':
                        $a = array_map('floatval', array_slice($stack, -2));
                        if (count($a) === 2) {
                            $lm = [$lm[0] + $a[0], $lm[1] + $a[1]];
                            $tm[4] = $lm[0];
                            $tm[5] = $lm[1];
                            if ($tok === 'TD') {
                                $leading = -$a[1];
                            }
                        }
                        break;
                    case 'TL':
                        $leading = (float) end($stack);
                        break;
                    case 'T*':
                        $lm = [$lm[0], $lm[1] - $leading];
                        $tm[4] = $lm[0];
                        $tm[5] = $lm[1];
                        break;
                    case 'Tj':
                    case 'TJ':
                        $str = end($stack);
                        if (is_string($str)) {
                            $pieces[] = [$tm[4], $tm[5], $str];
                            // move a little right so a following piece on the same line sorts after it
                            $tm[4] += 0.01;
                        }
                        break;
                    case "'":
                        $lm = [$lm[0], $lm[1] - $leading];
                        $tm[4] = $lm[0];
                        $tm[5] = $lm[1];
                        $pieces[] = [$tm[4], $tm[5], (string) end($stack)];
                        break;
                }
                $stack = [];

                continue;
            }
            $i++;
        }

        return $pieces;
    }

    /** @return array{0: string, 1: int} decoded string and index after it */
    private static function literal(string $s, int $i): array
    {
        $out = '';
        $depth = 1;
        $i++;
        $n = strlen($s);
        while ($i < $n && $depth > 0) {
            $c = $s[$i];
            if ($c === '\\') {
                $nx = $s[$i + 1] ?? '';
                $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0c", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($map[$nx])) {
                    $out .= $map[$nx];
                    $i += 2;

                    continue;
                }
                if (preg_match('/\G[0-7]{1,3}/', $s, $om, 0, $i + 1)) {
                    $out .= chr(octdec($om[0]) & 0xFF);
                    $i += 1 + strlen($om[0]);

                    continue;
                }
                $i += 2;

                continue;
            }
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
                if ($depth === 0) {
                    $i++;
                    break;
                }
            }
            $out .= $c;
            $i++;
        }

        return [mb_convert_encoding($out, 'UTF-8', 'Windows-1252'), $i];
    }

    private static function hexString(string $hex): string
    {
        $hex = preg_replace('/\s+/', '', $hex);
        if (strlen($hex) % 2) {
            $hex .= '0';
        }

        return mb_convert_encoding((string) hex2bin($hex), 'UTF-8', 'Windows-1252');
    }
}
