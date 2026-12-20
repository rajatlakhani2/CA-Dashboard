<?php

namespace App\Services\Mail;

use App\Services\Lic\LicMime;

/** Pulls what the tracker needs out of a raw email: addresses, subject, date, threading, text preview, attachment names. */
class MailMime
{
    public static function summarise(string $raw): array
    {
        $head = preg_split("/\r?\n\r?\n/", $raw, 2)[0] ?? '';
        $h = fn (string $n) => self::header($head, $n);
        [$fromEmail, $fromName] = self::firstAddress($h('From'));
        $refs = preg_match_all('/<([^>]+)>/', $h('References'), $m) ? $m[1] : [];
        $text = self::text($raw);

        return [
            'message_id' => trim($h('Message-ID'), '<> '),
            'in_reply_to' => trim(explode(' ', $h('In-Reply-To'))[0] ?? '', '<> ') ?: null,
            'references' => $refs,
            'from_email' => $fromEmail,
            'from_name' => $fromName,
            'to' => self::addresses($h('To')),
            'cc' => self::addresses($h('Cc')),
            'subject' => mb_substr($h('Subject'), 0, 500),
            'date' => self::date($h('Date')),
            'snippet' => mb_substr($text, 0, 600),
            'body_text' => mb_substr($text, 0, 8000),
            'attachments' => self::attachmentNames($raw),
            'bulk' => $h('List-Unsubscribe') !== '' || preg_match('/^(bulk|list|junk)$/i', $h('Precedence')) === 1,
        ];
    }

    public static function header(string $head, string $name): string
    {
        $head = preg_replace("/\r?\n[ \t]+/", ' ', $head);

        return preg_match('/^'.preg_quote($name, '/').':\s*(.*)$/mi', $head, $m) ? LicMime::decodeWords(trim($m[1])) : '';
    }

    /** @return list<string> lower-case addresses */
    public static function addresses(string $v): array
    {
        preg_match_all('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $v, $m);

        return array_values(array_unique(array_map('strtolower', $m[0])));
    }

    /** @return array{0: string, 1: string} email, display name */
    public static function firstAddress(string $v): array
    {
        $email = self::addresses($v)[0] ?? '';
        $name = trim(preg_replace('/<[^>]*>/', '', $v), " \"'");
        if ($name === '' || str_contains($name, '@')) {
            $name = $email;
        }

        return [$email, mb_substr($name, 0, 190)];
    }

    private static function date(string $v): ?string
    {
        if ($v === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse(preg_replace('/\s*\([^)]*\)\s*$/', '', $v))->setTimezone('Asia/Kolkata')->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Plain text of the message (first text/plain part, else text/html with tags removed). */
    public static function text(string $raw): string
    {
        $plain = $html = null;
        self::walk($raw, $plain, $html, 0);
        $t = $plain ?? ($html !== null ? html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/tr)[^>]*>#i', "\n", preg_replace('#<(style|script)[^>]*>.*?</\1>#is', '', $html))), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '');
        $t = preg_replace("/\r/", '', $t);
        $t = preg_replace("/[ \t]+/", ' ', $t);
        $t = preg_replace("/\n\s*\n+/", "\n", $t);

        return trim($t);
    }

    private static function walk(string $part, ?string &$plain, ?string &$html, int $depth): void
    {
        if ($depth > 8 || ($plain !== null)) {
            return;
        }
        $split = preg_split("/\r?\n\r?\n/", $part, 2);
        $head = preg_replace("/\r?\n[ \t]+/", ' ', $split[0] ?? '');
        $body = $split[1] ?? '';
        $ctype = preg_match('/^Content-Type:\s*(.*)$/mi', $head, $m) ? trim($m[1]) : 'text/plain';
        $type = strtolower(trim(explode(';', $ctype)[0]));
        if (str_starts_with($type, 'multipart/') && preg_match('/boundary="?([^";]+)"?/i', $ctype, $bm)) {
            $chunks = explode('--'.$bm[1], $body);
            array_shift($chunks);
            foreach ($chunks as $c) {
                if (str_starts_with($c, '--')) {
                    break;
                }
                self::walk(ltrim($c, "\r\n"), $plain, $html, $depth + 1);
            }

            return;
        }
        if (preg_match('/^Content-Disposition:\s*attachment/mi', $head)) {
            return;
        }
        if ($type !== 'text/plain' && $type !== 'text/html') {
            return;
        }
        $enc = preg_match('/^Content-Transfer-Encoding:\s*(\S+)/mi', $head, $em) ? strtolower($em[1]) : '';
        $data = match ($enc) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        if (preg_match('/charset="?([\w-]+)/i', $ctype, $cs) && strtolower($cs[1]) !== 'utf-8') {
            $data = @mb_convert_encoding($data, 'UTF-8', $cs[1]) ?: $data;
        }
        if ($type === 'text/plain') {
            $plain = $data;
        } elseif ($html === null) {
            $html = $data;
        }
    }

    /** @return list<string> */
    private static function attachmentNames(string $raw): array
    {
        $names = [];
        if (preg_match_all('/Content-Disposition:\s*(?:attachment|inline)[^\n]*(?:\r?\n[ \t][^\n]*)*/i', $raw, $m)) {
            foreach ($m[0] as $d) {
                $d = preg_replace("/\r?\n[ \t]+/", ' ', $d);
                if (preg_match('/filename\*?="?([^";\r\n]+)"?/i', $d, $f)) {
                    $n = $f[1];
                    if (preg_match("/^[\w-]+''(.*)$/", $n, $rfc)) {
                        $n = rawurldecode($rfc[1]);
                    }
                    $names[] = LicMime::decodeWords($n);
                }
            }
        }

        return array_values(array_unique(array_slice($names, 0, 20)));
    }
}
