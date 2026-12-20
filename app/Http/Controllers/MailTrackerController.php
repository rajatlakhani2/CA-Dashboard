<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Task;
use App\Models\User;
use App\Services\Mail\MailImapClient;
use App\Services\Mail\MailTracker;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Mail tracker: every email from the connected mailboxes, linked to clients, with status and follow-up. Partners only. */
class MailTrackerController extends Controller
{
    public const VIEWS = [
        'inbox' => 'Inbox', 'action' => 'Action needed', 'notices' => 'Notices', 'awaiting' => 'Awaiting reply', 'sent' => 'Sent', 'done' => 'Done', 'all' => 'All mail',
    ];

    public function index(Request $request)
    {
        $view = array_key_exists($request->query('view'), self::VIEWS) ? $request->query('view') : 'inbox';
        $q = MailMessage::query()->with(['client:id,name', 'assignee:id,name', 'account:id,email,provider']);
        match ($view) {
            'inbox' => $q->where('folder', 'in')->where('status', 'new')->where('category', '!=', 'bulk'),
            'action' => $q->where('folder', 'in')->whereIn('status', ['action', 'waiting']),
            'notices' => $q->where('folder', 'in')->whereIn('category', ['notice', 'govt']),
            'awaiting' => $q->whereIn('id', MailTracker::awaiting()->select('id')),
            'sent' => $q->where('folder', 'sent'),
            'done' => $q->where('folder', 'in')->whereIn('status', ['done', 'ignored']),
            default => $q,
        };
        foreach (['client' => 'client_id', 'account' => 'mail_account_id', 'assigned' => 'assigned_to'] as $param => $col) {
            if ($v = $request->query($param)) {
                $q->where($col, (int) $v);
            }
        }
        if ($cat = $request->query('category')) {
            $q->where('category', $cat);
        }
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('subject', 'like', "%{$s}%")->orWhere('from_email', 'like', "%{$s}%")
                ->orWhere('from_name', 'like', "%{$s}%")->orWhere('to_emails', 'like', "%{$s}%")->orWhere('snippet', 'like', "%{$s}%"));
        }
        $mails = $q->orderByDesc('sent_at')->paginate(50)->withQueryString();

        return view('mail.index', [
            'mails' => $mails, 'view' => $view, 'counts' => MailTracker::counts(),
            'accounts' => MailAccount::query()->orderBy('email')->get(),
            'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->where('organization_id', $request->user()->organization_id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(MailMessage $mail)
    {
        $thread = $mail->thread_key
            ? MailMessage::query()->where('mail_account_id', $mail->mail_account_id)->where('thread_key', $mail->thread_key)->orderBy('sent_at')->get()
            : collect([$mail]);

        return view('mail.show', [
            'mail' => $mail->load(['client', 'assignee', 'task', 'account']), 'thread' => $thread,
            'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->where('organization_id', $mail->organization_id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, MailMessage $mail)
    {
        $d = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_keys(MailMessage::STATUSES))],
            'client_id' => ['nullable', 'integer'], 'assigned_to' => ['nullable', 'integer'], 'due_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        if (! empty($d['client_id'])) {
            Client::query()->findOrFail($d['client_id']);
        }
        if (! empty($d['assigned_to'])) {
            User::query()->where('organization_id', $mail->organization_id)->findOrFail($d['assigned_to']);
        }
        $mail->update(array_intersect_key($d, array_flip(array_keys($request->except(['_token', '_method', 'back'])))));
        if ($mail->category === 'other' && $mail->client_id) {
            $mail->update(['category' => 'client']);
        }

        return $request->input('back') === 'list' ? back()->with('success', 'Saved.') : back()->with('success', 'Mail updated.');
    }

    /** Quick status from the list (one click). */
    public function status(Request $request, MailMessage $mail)
    {
        $s = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(MailMessage::STATUSES))]])['status'];
        $mail->update(['status' => $s]);

        return back()->with('success', '“'.\Illuminate\Support\Str::limit($mail->subject, 60).'” → '.MailMessage::STATUSES[$s].'.');
    }

    public function makeTask(Request $request, MailMessage $mail)
    {
        if ($mail->task_id && Task::query()->whereKey($mail->task_id)->exists()) {
            return back()->with('success', 'A task already exists for this mail.');
        }
        $due = $mail->due_date ?? MailTracker::dueDate($mail->subject.' '.$mail->body_text, Carbon::parse($mail->sent_at));
        $task = Task::create([
            'title' => mb_substr('Mail: '.$mail->subject, 0, 190),
            'description' => 'From '.$mail->counterpart().' on '.$mail->sent_at->format('d M Y')."\n\n".mb_substr((string) $mail->snippet, 0, 500),
            'client_id' => $mail->client_id, 'assigned_to' => $mail->assigned_to ?? $request->user()->id, 'created_by' => $request->user()->id,
            'due_date' => $due->toDateString(), 'priority' => Task::PRIORITY_MEDIUM, 'status' => Task::STATUS_PENDING,
        ]);
        $mail->update(['task_id' => $task->id, 'status' => 'action', 'due_date' => $due->toDateString()]);

        return back()->with('success', 'Task #'.$task->id.' created.');
    }

    /* ---------- mailboxes ---------- */

    public function accounts()
    {
        return view('mail.accounts', ['accounts' => MailAccount::query()->orderBy('email')->get()]);
    }

    public function storeAccount(Request $request)
    {
        $d = $request->validate([
            'email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:300'],
            'host' => ['nullable', 'string', 'max:190'], 'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'first_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $email = strtolower(trim($d['email']));
        $isGmail = str_ends_with($email, '@gmail.com') || str_ends_with($email, '@googlemail.com');
        $host = $d['host'] ?? null ?: ($isGmail ? 'imap.gmail.com' : 'mail.'.substr(strrchr($email, '@'), 1));
        $acc = MailAccount::query()->firstOrNew(['email' => $email]);
        $acc->fill(['provider' => $isGmail ? 'gmail' : 'imap', 'host' => $host, 'port' => $d['port'] ?? 993, 'username' => $email,
            'first_days' => $d['first_days'] ?? 30, 'is_active' => true]);
        $acc->setPassword($d['password']);

        // test the login before saving
        try {
            $imap = new MailImapClient($acc->host, (int) $acc->port, $acc->username, $d['password']);
            $imap->connect();
            $acc->sent_folder = $imap->sentFolder();
            $imap->close();
        } catch (\Throwable $e) {
            return back()->withInput($request->except('password'))->with('error', 'Could not connect to '.$email.': '.$e->getMessage());
        }
        $acc->save();
        $res = app(MailTracker::class)->sync($acc);

        return redirect()->route('mail.accounts')->with($res['error'] ? 'error' : 'success',
            $res['error'] ? 'Connected, but reading failed: '.$res['error'] : $email.' connected – '.$res['new'].' e-mails read from the last '.$acc->first_days.' days.');
    }

    public function syncAccount(MailAccount $account)
    {
        $res = app(MailTracker::class)->sync($account);

        return back()->with($res['error'] ? 'error' : 'success', $res['error'] ? 'Reading failed: '.$res['error'] : $res['new'].' new e-mail(s) from '.$account->email.'.');
    }

    public function toggleAccount(MailAccount $account)
    {
        $account->update(['is_active' => ! $account->is_active]);

        return back()->with('success', $account->email.($account->is_active ? ' switched on.' : ' paused.'));
    }

    public function destroyAccount(MailAccount $account)
    {
        $email = $account->email;
        MailMessage::query()->where('mail_account_id', $account->id)->delete();
        $account->delete();

        return back()->with('success', $email.' disconnected and its tracked mails removed from the dashboard (nothing was deleted from the mailbox).');
    }
}
