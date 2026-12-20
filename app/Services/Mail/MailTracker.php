<?php

namespace App\Services\Mail;

use App\Models\Client;
use App\Models\ClientContact;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Reads connected mailboxes (inbox + sent), links each email to a client, turns department
 * notices into tasks, and keeps track of what was replied to and what is still waiting.
 */
class MailTracker
{
    /** Government senders whose actionable mails become tasks. */
    private const GOVT = [
        'gst.gov.in' => 'GST', 'gstn.org.in' => 'GST', 'cbic.gov.in' => 'GST',
        'incometax.gov.in' => 'Income Tax', 'insight.gov.in' => 'Income Tax', 'cpc.gov.in' => 'Income Tax',
        'tdscpc.gov.in' => 'TDS', 'traces.gov.in' => 'TDS',
        'mca.gov.in' => 'MCA', 'epfindia.gov.in' => 'EPF', 'esic.gov.in' => 'ESIC', 'dgft.gov.in' => 'DGFT',
    ];

    /** Words that mean the department wants something done. */
    private const ACTION_WORDS = '/\b(notice|show cause|scn|demand|scrutiny|asmt[- ]?10|drc[- ]?0?1a?|reg[- ]?0?3|reg[- ]?17|defect|defective|discrepanc|mismatch|non[- ]?filer|hearing|compliance|proposed adjustment|section 14[2-8]|u\/s 14[2-8]|143\(1\)\(a\)|143\(2\)|148a?|270a|271|245|outstanding)\b/i';

    private const FREE_DOMAINS = ['gmail.com', 'yahoo.com', 'yahoo.co.in', 'hotmail.com', 'outlook.com', 'live.com', 'rediffmail.com', 'icloud.com', 'protonmail.com', 'ymail.com'];

    private ?Collection $clientIndex = null;

    /** Sync every active mailbox of the current firm. */
    public function syncAll(): array
    {
        $out = [];
        foreach (MailAccount::query()->where('is_active', true)->get() as $acc) {
            $out[$acc->email] = $this->sync($acc);
        }

        return $out;
    }

    /** @return array{new: int, error: ?string} */
    public function sync(MailAccount $acc, ?MailImapClient $imap = null, int $limit = 250): array
    {
        $imap ??= new MailImapClient($acc->host, (int) $acc->port, $acc->username, $acc->password());
        $new = 0;
        try {
            $imap->connect();
            $sent = $acc->sent_folder ?: $imap->sentFolder();
            if ($sent && $sent !== $acc->sent_folder) {
                $acc->sent_folder = $sent;
            }
            $state = $acc->state ?? [];
            foreach (array_filter(['in' => 'INBOX', 'sent' => $sent]) as $kind => $folder) {
                $box = $imap->examine($folder);
                $st = $state[$kind] ?? [];
                $fresh = ($st['uidvalidity'] ?? null) !== $box['uidvalidity'];
                $uids = $fresh
                    ? $imap->uidsSince(Carbon::now('Asia/Kolkata')->subDays(max(1, (int) $acc->first_days)))
                    : $imap->uidsAfter((int) ($st['last_uid'] ?? 0));
                $uids = array_slice($uids, 0, $limit);
                foreach ($uids as $uid) {
                    if (MailMessage::query()->where('mail_account_id', $acc->id)->where('folder', $kind)->where('uid', $uid)->exists()) {
                        continue;
                    }
                    $this->store($acc, $kind, $uid, $imap->message($uid));
                    $new++;
                }
                $state[$kind] = ['uidvalidity' => $box['uidvalidity'], 'last_uid' => $uids ? max($uids) : ($fresh ? max(0, $box['uidnext'] - 1) : ($st['last_uid'] ?? 0))];
            }
            $acc->state = $state;
            $acc->last_synced_at = now();
            $acc->last_error = null;
            $acc->save();
            $imap->close();

            return ['new' => $new, 'error' => null];
        } catch (\Throwable $e) {
            $acc->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();

            return ['new' => $new, 'error' => $e->getMessage()];
        }
    }

    /** Save one message and work out client, category, notice task and reply links. */
    public function store(MailAccount $acc, string $kind, int $uid, array $m): MailMessage
    {
        $own = strtolower($acc->email);
        $others = $kind === 'in' ? [$m['from_email']] : array_merge($m['to'], $m['cc']);
        $others = array_values(array_filter($others, fn ($e) => $e && $e !== $own));
        $text = $m['subject']."\n".$m['body_text'];

        $client = $this->matchClient($others, $text);
        $govt = $kind === 'in' ? $this->govtType($m['from_email']) : null;
        $actionable = $govt && preg_match(self::ACTION_WORDS, $m['subject'].' '.mb_substr($m['body_text'], 0, 1500));
        $category = $actionable ? 'notice' : ($govt ? 'govt' : ($client ? 'client' : (! empty($m['bulk']) ? 'bulk' : 'other')));

        $msg = MailMessage::create([
            'mail_account_id' => $acc->id, 'folder' => $kind, 'uid' => $uid,
            'message_id' => $m['message_id'] ?: null, 'in_reply_to' => $m['in_reply_to'],
            'thread_key' => $m['gm_thread'] ?? ($m['references'][0] ?? $m['in_reply_to'] ?? $m['message_id'] ?: null),
            'from_email' => $m['from_email'] ?: null, 'from_name' => $m['from_name'] ?: null,
            'to_emails' => implode(', ', $m['to']) ?: null, 'cc_emails' => implode(', ', $m['cc']) ?: null,
            'subject' => $m['subject'] ?: '(no subject)', 'snippet' => $m['snippet'], 'body_text' => $m['body_text'],
            'attachments' => $m['attachments'] ?: null, 'sent_at' => $m['date'] ?? now(),
            'client_id' => $client?->id, 'category' => $category, 'notice_type' => $govt,
            'status' => $kind === 'sent' ? 'done' : ($actionable ? 'action' : ($category === 'bulk' ? 'ignored' : 'new')),
        ]);

        if ($actionable) {
            $this->noticeTask($msg);
        }
        $this->linkReplies($msg, $own);

        return $msg;
    }

    private function govtType(?string $from): ?string
    {
        $domain = strtolower(substr(strrchr((string) $from, '@') ?: '', 1));
        foreach (self::GOVT as $d => $type) {
            if ($domain === $d || str_ends_with($domain, '.'.$d)) {
                return $type;
            }
        }

        return null;
    }

    /** GSTIN, then PAN, then e-mail address, then company e-mail domain. */
    public function matchClient(array $emails, string $text): ?Client
    {
        $idx = $this->clients();
        if (preg_match_all('/\b\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]\b/', strtoupper($text), $g)) {
            foreach ($g[0] as $gstin) {
                if ($c = $idx['gstin'][$gstin] ?? $idx['pan'][substr($gstin, 2, 10)] ?? null) {
                    return $c;
                }
            }
        }
        if (preg_match_all('/\b[A-Z]{5}\d{4}[A-Z]\b/', strtoupper($text), $p)) {
            foreach ($p[0] as $pan) {
                if ($c = $idx['pan'][$pan] ?? null) {
                    return $c;
                }
            }
        }
        foreach ($emails as $e) {
            if ($c = $idx['email'][strtolower($e)] ?? null) {
                return $c;
            }
        }
        foreach ($emails as $e) {
            $d = strtolower(substr(strrchr($e, '@') ?: '', 1));
            if ($d && ! in_array($d, self::FREE_DOMAINS, true) && ! str_ends_with($d, '.gov.in') && ($c = $idx['domain'][$d] ?? null)) {
                return $c;
            }
        }

        return null;
    }

    /** @return array{gstin: array, pan: array, email: array, domain: array} */
    private function clients(): array
    {
        if ($this->clientIndex) {
            return $this->clientIndex->all();
        }
        $idx = ['gstin' => [], 'pan' => [], 'email' => [], 'domain' => []];
        $clients = Client::query()->get(['id', 'name', 'pan', 'gstin', 'primary_contact_email', 'invoice_email']);
        foreach ($clients as $c) {
            if ($c->gstin) {
                $idx['gstin'][strtoupper(trim($c->gstin))] = $c;
            }
            if ($c->pan) {
                $idx['pan'][strtoupper(trim($c->pan))] ??= $c;
            }
            foreach ([$c->primary_contact_email, $c->invoice_email] as $e) {
                foreach (MailMime::addresses((string) $e) as $a) {
                    $idx['email'][$a] ??= $c;
                    $d = substr(strrchr($a, '@'), 1);
                    if (! in_array($d, self::FREE_DOMAINS, true)) {
                        $idx['domain'][$d] ??= $c;
                    }
                }
            }
        }
        $byId = $clients->keyBy('id');
        foreach (ClientContact::query()->whereNotNull('email')->get(['client_id', 'email']) as $cc) {
            foreach (MailMime::addresses((string) $cc->email) as $a) {
                if (isset($byId[$cc->client_id])) {
                    $idx['email'][$a] ??= $byId[$cc->client_id];
                }
            }
        }
        $this->clientIndex = collect($idx);

        return $idx;
    }

    /** "On or before 25-12-2026", "within 15 days" … else a week from receipt. */
    public static function dueDate(string $text, Carbon $received): Carbon
    {
        if (preg_match('/(?:on or before|before|by|latest by|last date[^0-9]{0,20}|due date[^0-9]{0,20}|within the due date of)\s*(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})/i', $text, $m)) {
            try {
                $d = Carbon::createFromDate(strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3], (int) $m[2], (int) $m[1]);
                if ($d->gte($received->copy()->startOfDay())) {
                    return $d;
                }
            } catch (\Throwable) {
            }
        }
        if (preg_match('/within\s+(\d{1,3})\s+days/i', $text, $m)) {
            return $received->copy()->addDays((int) $m[1]);
        }

        return $received->copy()->addDays(7);
    }

    private function noticeTask(MailMessage $msg): void
    {
        $owner = User::query()->where('organization_id', $msg->organization_id)->whereIn('role', ['partner', 'ceo'])->orderBy('id')->first();
        $due = self::dueDate($msg->subject.' '.$msg->body_text, Carbon::parse($msg->sent_at));
        $task = Task::create([
            'title' => mb_substr($msg->notice_type.' notice: '.$msg->subject, 0, 190),
            'description' => "From e-mail ({$msg->from_email}, ".Carbon::parse($msg->sent_at)->format('d M Y').")\n\n".mb_substr((string) $msg->snippet, 0, 500),
            'client_id' => $msg->client_id, 'assigned_to' => $owner?->id, 'created_by' => $owner?->id,
            'due_date' => $due->toDateString(), 'priority' => Task::PRIORITY_HIGH, 'status' => Task::STATUS_PENDING,
        ]);
        $msg->update(['task_id' => $task->id, 'due_date' => $due->toDateString(), 'assigned_to' => $owner?->id]);
    }

    private function linkReplies(MailMessage $msg, string $own): void
    {
        if (! $msg->thread_key) {
            return;
        }
        if ($msg->folder === 'sent') {
            // you replied: received mails in this thread before now are answered
            MailMessage::query()->where('mail_account_id', $msg->mail_account_id)->where('folder', 'in')->where('thread_key', $msg->thread_key)
                ->where('sent_at', '<=', $msg->sent_at)->whereNull('replied_at')->get()
                ->each(fn ($m) => $m->update(['replied_at' => $msg->sent_at, 'status' => $m->status === 'new' ? 'done' : $m->status]));
            // and if their answer was read already (inbox read before sent), mark this one answered
            $answer = MailMessage::query()->where('mail_account_id', $msg->mail_account_id)->where('folder', 'in')->where('thread_key', $msg->thread_key)
                ->where('sent_at', '>', $msg->sent_at)->whereRaw('LOWER(from_email) <> ?', [$own])->min('sent_at');
            if ($answer) {
                $msg->update(['answered_at' => $answer]);
            }
        } elseif (strtolower((string) $msg->from_email) !== $own) {
            // they replied: your earlier sent mails in this thread are answered
            MailMessage::query()->where('mail_account_id', $msg->mail_account_id)->where('folder', 'sent')->where('thread_key', $msg->thread_key)
                ->where('sent_at', '<=', $msg->sent_at)->whereNull('answered_at')->update(['answered_at' => $msg->sent_at]);
        }
    }

    /** Sent mails nobody has answered yet (older than $days). */
    public static function awaiting(int $days = 2)
    {
        return MailMessage::query()->where('folder', 'sent')->whereNull('answered_at')->where('status', '!=', 'ignored')
            ->where('sent_at', '<=', now()->subDays($days))->where('sent_at', '>=', now()->subDays(45))
            ->where(fn ($q) => $q->whereNull('to_emails')->orWhere('to_emails', 'not like', '%noreply%')->where('to_emails', 'not like', '%no-reply%'));
    }

    /** Counts for the dashboard and the WhatsApp morning summary. */
    public static function counts(): array
    {
        return [
            'new_client' => MailMessage::query()->where('folder', 'in')->where('status', 'new')->where('category', 'client')->count(),
            'new' => MailMessage::query()->where('folder', 'in')->where('status', 'new')->whereIn('category', ['client', 'other', 'govt'])->count(),
            'action' => MailMessage::query()->where('folder', 'in')->where('status', 'action')->count(),
            'notices' => MailMessage::query()->where('folder', 'in')->where('category', 'notice')->whereIn('status', ['new', 'action'])->count(),
            'awaiting' => self::awaiting()->count(),
        ];
    }
}
