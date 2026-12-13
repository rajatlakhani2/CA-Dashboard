<?php

namespace App\Services\Lic;

/**
 * A small IMAP client for Gmail (imap.gmail.com:993 over TLS), enough to search with
 * Gmail's own search words (X-GM-RAW), read subjects and download PDF attachments.
 * Works on shared hosting without the PHP imap extension. Logs in with a Google
 * App Password (Google Account → Security → 2-Step Verification → App passwords).
 */
class LicGmailClient
{
    /** @var resource|null */
    private $sock = null;

    private int $tag = 0;

    public function __construct(
        private string $user,
        private string $appPassword,
        private string $host = 'ssl://imap.gmail.com:993',
        private int $timeout = 25,
    ) {}

    public function connect(): void
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $this->sock = @stream_socket_client($this->host, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $this->sock) {
            throw new \RuntimeException("Could not reach Gmail ({$errstr}). Your hosting may block outgoing port 993 – upload the PDFs instead.");
        }
        stream_set_timeout($this->sock, $this->timeout);
        $greeting = $this->readLine();
        if (! str_starts_with($greeting, '* OK')) {
            throw new \RuntimeException('Gmail did not answer as expected.');
        }
        $res = $this->command('LOGIN '.$this->quote($this->user).' '.$this->quote(str_replace(' ', '', $this->appPassword)));
        if (! $res['ok']) {
            throw new \RuntimeException('Gmail refused the login. Check the Gmail address and the 16-letter App Password (not the normal password).');
        }
        $sel = $this->command('EXAMINE "[Gmail]/All Mail"');
        if (! $sel['ok']) {
            $sel = $this->command('EXAMINE INBOX');
        }
        if (! $sel['ok']) {
            throw new \RuntimeException('Could not open the mailbox.');
        }
    }

    /** @return list<int> message UIDs, oldest first */
    public function search(string $gmailQuery): array
    {
        $res = $this->command('UID SEARCH X-GM-RAW '.$this->quote($gmailQuery));
        $uids = [];
        foreach ($res['lines'] as $l) {
            if (str_starts_with($l, '* SEARCH')) {
                foreach (preg_split('/\s+/', trim(substr($l, 8))) as $u) {
                    if (ctype_digit($u)) {
                        $uids[] = (int) $u;
                    }
                }
            }
        }
        sort($uids);

        return $uids;
    }

    public function subject(int $uid): string
    {
        $raw = $this->fetchRaw($uid, 'BODY.PEEK[HEADER.FIELDS (SUBJECT)]');

        return self::header($raw, 'Subject');
    }

    /** @return array{message_id: string, subject: string, date: ?string, pdfs: list<array{name: string, data: string}>} */
    public function message(int $uid): array
    {
        $raw = $this->fetchRaw($uid, 'BODY.PEEK[]');
        $pdfs = [];
        foreach (LicMime::attachments($raw) as $a) {
            if (str_ends_with(strtolower($a['name']), '.pdf') || $a['type'] === 'application/pdf') {
                $pdfs[] = $a;
            }
        }

        return [
            'message_id' => trim(self::header($raw, 'Message-ID'), '<> '),
            'subject' => self::header($raw, 'Subject'),
            'date' => self::header($raw, 'Date') ?: null,
            'pdfs' => $pdfs,
        ];
    }

    public function close(): void
    {
        if ($this->sock) {
            try {
                $this->command('LOGOUT');
            } catch (\Throwable) {
            }
            fclose($this->sock);
            $this->sock = null;
        }
    }

    private function fetchRaw(int $uid, string $what): string
    {
        $res = $this->command("UID FETCH {$uid} ({$what})");

        return $res['literal'];
    }

    /** @return array{ok: bool, lines: list<string>, literal: string} */
    private function command(string $cmd): array
    {
        $tag = 'L'.(++$this->tag);
        fwrite($this->sock, "{$tag} {$cmd}\r\n");
        $lines = [];
        $literal = '';
        while (true) {
            $line = $this->readLine();
            if (preg_match('/\{(\d+)\}$/', $line, $m)) {
                $literal .= $this->readBytes((int) $m[1]);
                $lines[] = $line;

                continue;
            }
            if (str_starts_with($line, $tag.' ')) {
                return ['ok' => str_starts_with($line, $tag.' OK'), 'lines' => $lines, 'literal' => $literal];
            }
            $lines[] = $line;
        }
    }

    private function readLine(): string
    {
        $line = fgets($this->sock);
        if ($line === false) {
            throw new \RuntimeException('Gmail connection closed or timed out.');
        }

        return rtrim($line, "\r\n");
    }

    private function readBytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->sock, min(65536, $n - strlen($buf)));
            if ($chunk === false || $chunk === '') {
                throw new \RuntimeException('Gmail connection closed while downloading.');
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    private function quote(string $s): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $s).'"';
    }

    public static function header(string $raw, string $name): string
    {
        $head = preg_split("/\r?\n\r?\n/", $raw, 2)[0] ?? '';
        $head = preg_replace("/\r?\n[ \t]+/", ' ', $head);
        if (preg_match('/^'.preg_quote($name, '/').':\s*(.*)$/mi', $head, $m)) {
            return LicMime::decodeWords(trim($m[1]));
        }

        return '';
    }
}
