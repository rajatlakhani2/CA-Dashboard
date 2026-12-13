<?php

namespace App\Services\Lic;

/** Minimal MIME reader: walks multipart mail and returns its attachments. */
class LicMime
{
    /** @return list<array{name: string, type: string, data: string}> */
    public static function attachments(string $raw): array
    {
        $out = [];
        self::walk($raw, $out, 0);

        return $out;
    }

    private static function walk(string $part, array &$out, int $depth): void
    {
        if ($depth > 8) {
            return;
        }
        $split = preg_split("/\r?\n\r?\n/", $part, 2);
        $head = preg_replace("/\r?\n[ \t]+/", ' ', $split[0] ?? '');
        $body = $split[1] ?? '';
        $ctype = self::field($head, 'Content-Type');
        $type = strtolower(trim(explode(';', $ctype)[0]));

        if (str_starts_with($type, 'multipart/') && preg_match('/boundary="?([^";]+)"?/i', $ctype, $bm)) {
            $boundary = '--'.$bm[1];
            $chunks = explode($boundary, $body);
            array_shift($chunks); // preamble
            foreach ($chunks as $chunk) {
                if (str_starts_with($chunk, '--')) {
                    break;
                }
                self::walk(ltrim($chunk, "\r\n"), $out, $depth + 1);
            }

            return;
        }

        $disp = self::field($head, 'Content-Disposition');
        $name = self::param($disp, 'filename') ?: self::param($ctype, 'name');
        if ($name === '') {
            return;
        }
        $enc = strtolower(trim(self::field($head, 'Content-Transfer-Encoding')));
        $data = match ($enc) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        $out[] = ['name' => self::decodeWords($name), 'type' => $type, 'data' => (string) $data];
    }

    private static function field(string $head, string $name): string
    {
        return preg_match('/^'.preg_quote($name, '/').':\s*(.*)$/mi', $head, $m) ? trim($m[1]) : '';
    }

    private static function param(string $value, string $param): string
    {
        if (preg_match('/'.$param.'\*?="([^"]*)"/i', $value, $m) || preg_match('/'.$param.'\*?=([^;\s]+)/i', $value, $m)) {
            $v = $m[1];
            if (preg_match("/^[\w-]+''(.*)$/", $v, $rfc)) {
                $v = rawurldecode($rfc[1]);
            }

            return $v;
        }

        return '';
    }

    public static function decodeWords(string $s): string
    {
        if (! str_contains($s, '=?')) {
            return $s;
        }
        if (function_exists('iconv_mime_decode')) {
            $d = @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($d !== false) {
                return $d;
            }
        }

        return preg_replace_callback('/=\?([^?]+)\?([BQ])\?([^?]*)\?=/i', function ($m) {
            $t = strtoupper($m[2]) === 'B' ? base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));

            return mb_convert_encoding($t, 'UTF-8', $m[1]);
        }, $s);
    }
}
