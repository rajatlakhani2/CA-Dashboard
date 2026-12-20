<?php

namespace App\Services\Mail;

use App\Services\Lic\LicMime;

/**
 * Small IMAP client (TLS, no PHP imap extension needed) for the mail tracker:
 * Gmail with an App Password, or any hosting mailbox (cPanel etc.) with its password.
 * Reads headers, a short text preview and attachment names – never changes the mailbox
 * (messages are opened with EXAMINE / BODY.PEEK, so nothing is marked as read).
 */
class MailImapClient
{
    /** @var resource|null */
    private $sock = null;

    private int $tag = 0;

    public bool $isGmail;

    public function __construct(
        private string $host,
        private int $port,
        private string $user,
        private string $password,
        private int $timeout = 25,
    ) {
        $this->isGmail = str_contains(strtolower($host), 'gmail');
    }

    public function connect(): void
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $this->sock = @stream_socket_client("ssl://{$this->host}:{$this->port}", $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $this->sock) {
            throw new \RuntimeException("Could not reach {$this->host} ({$errstr}).");
        }
        stream_set_timeout($this->sock, $this->timeout);
        if (! str_starts_with($this->readLine(), '* OK')) {
            throw new \RuntimeException('The mail server did not answer as expected.');
        }
        $pass = $this->isGmail ? str_replace(' ', '', $this->password) : $this->password;
        if (! $this->command('LOGIN '.$this->quote($this->user).' '.$this->quote($pass))['ok']) {
            throw new \RuntimeException($this->isGmail
                ? 'Gmail refused the login. Use the 16-letter App Password, not the normal password.'
                : 'The mail server refused the login. Check the email address and password.');
        }
    }

    /** The sent-mail folder (special-use \Sent), or a common name. */
    public function sentFolder(): ?string
    {
        $res = $this->command('LIST "" "*"');
        $names = [];
        foreach ($res['lines'] as $l) {
            if (preg_match('/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (.+)$/i', $l, $m)) {
                $name = trim($m[2]);
                $name = str_starts_with($name, '"') ? stripcslashes(substr($name, 1, -1)) : $name;
                if (stripos($m[1], '\\Sent') !== false) {
                    return $name;
                }
                $names[] = $name;
            }
        }
        foreach (['[Gmail]/Sent Mail', 'Sent', 'INBOX.Sent', 'Sent Items', 'Sent Messages'] as $n) {
            if (in_array($n, $names, true)) {
                return $n;
            }
        }

        return null;
    }

    /** @return array{uidvalidity: int, uidnext: int} */
    public function examine(string $folder): array
    {
        $res = $this->command('EXAMINE '.$this->quote($folder));
        if (! $res['ok']) {
            throw new \RuntimeException("Could not open folder {$folder}.");
        }
        $out = ['uidvalidity' => 0, 'uidnext' => 0];
        foreach ($res['lines'] as $l) {
            if (preg_match('/UIDVALIDITY (\d+)/', $l, $m)) {
                $out['uidvalidity'] = (int) $m[1];
            }
            if (preg_match('/UIDNEXT (\d+)/', $l, $m)) {
                $out['uidnext'] = (int) $m[1];
            }
        }

        return $out;
    }

    /** @return list<int> UIDs received on/after the date (first sync). */
    public function uidsSince(\DateTimeInterface $d): array
    {
        return $this->uidSearch('SINCE '.$d->format('j-M-Y'));
    }

    /** @return list<int> UIDs newer than $uid. */
    public function uidsAfter(int $uid): array
    {
        return array_values(array_filter($this->uidSearch('UID '.($uid + 1).':*'), fn ($u) => $u > $uid));
    }

    /** @return list<int> */
    private function uidSearch(string $criteria): array
    {
        $res = $this->command('UID SEARCH '.$criteria);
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

    /**
     * Headers, a text preview and attachment names. Only the first 150 KB of the message is
     * downloaded, so big attachments are not transferred.
     */
    public function message(int $uid): array
    {
        $items = 'BODY.PEEK[]<0.150000>'.($this->isGmail ? ' X-GM-THRID' : '');
        $res = $this->command("UID FETCH {$uid} ({$items})");
        $raw = $res['literal'];
        $thread = null;
        foreach ($res['lines'] as $l) {
            if (preg_match('/X-GM-THRID (\d+)/', $l, $m)) {
                $thread = 'gm'.$m[1];
            }
        }

        return MailMime::summarise($raw) + ['gm_thread' => $thread];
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

    /** @return array{ok: bool, lines: list<string>, literal: string} */
    private function command(string $cmd): array
    {
        $tag = 'M'.(++$this->tag);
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
            throw new \RuntimeException('Mail connection closed or timed out.');
        }

        return rtrim($line, "\r\n");
    }

    private function readBytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->sock, min(65536, $n - strlen($buf)));
            if ($chunk === false || $chunk === '') {
                throw new \RuntimeException('Mail connection closed while downloading.');
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    private function quote(string $s): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $s).'"';
    }
}
