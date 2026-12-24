<?php

namespace App\Services\WhatsApp;

use App\Models\Client;
use App\Models\ClientWorksheet;
use App\Models\Meeting;
use App\Models\PersonalRenewal;
use App\Models\ServiceDue;
use App\Models\Task;
use App\Models\User;
use App\Models\WaBotMessage;
use App\Services\Intelligence\AiAssistantService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * WhatsApp bot: you (or staff) type in WhatsApp, the dashboard is updated and the bot replies.
 * Anything that changes data is shown first and saved only after "yes".
 */
class WaBot
{
    private const YES = ['yes', 'y', 'ok', 'okay', 'haa', 'ha', 'han', 'haan', 'save', 'confirm', '1', 'હા', '👍'];

    private const NO = ['no', 'n', 'cancel', 'na', 'nahi', 'ના', 'stop'];

    public function __construct(private AiAssistantService $ai)
    {
    }

    private function tz(): string
    {
        return 'Asia/Kolkata';
    }

    private function today(): Carbon
    {
        return Carbon::now($this->tz())->startOfDay();
    }

    /** Handle one message; returns the reply text. */
    public function handle(User $user, string $text, string $chatId, ?string $waId = null): string
    {
        $text = trim($text);
        $in = WaBotMessage::create(['user_id' => $user->id, 'direction' => 'in', 'chat_id' => $chatId, 'wa_message_id' => $waId, 'text' => Str::limit($text, 2000)]);
        [$reply, $intent, $status, $subject] = $this->respond($user, $text);
        $in->update(['intent' => $intent, 'status' => $status]);
        WaBotMessage::create(['user_id' => $user->id, 'direction' => 'out', 'chat_id' => $chatId, 'text' => $reply, 'intent' => $intent,
            'status' => $status, 'subject_type' => $subject[0] ?? null, 'subject_id' => $subject[1] ?? null]);

        return $reply;
    }

    /** @return array{0:string,1:?string,2:string,3:array} */
    private function respond(User $user, string $text): array
    {
        $low = mb_strtolower(trim($text, " .!\t\n"));
        $pendingKey = 'wabot:pending:'.$user->organization_id.':'.$user->id;

        if ($pending = Cache::get($pendingKey)) {
            if (in_array($low, self::YES, true)) {
                Cache::forget($pendingKey);

                return $this->execute($user, $pending);
            }
            if (in_array($low, self::NO, true)) {
                Cache::forget($pendingKey);

                return ['❌ Cancelled – nothing was saved.', $pending['intent'], 'cancelled', []];
            }
            Cache::forget($pendingKey); // anything else: treat as a new request
        }

        // quick commands that need no AI
        if (in_array($low, ['help', 'menu', '?', 'hi', 'hello', 'start'], true)) {
            return [$this->help($user), 'help', 'answered', []];
        }
        if (in_array($low, ['today', 'aaj', 'summary'], true)) {
            return [$this->todayList($user), 'today', 'answered', []];
        }
        if (in_array($low, ['pending', 'tasks', 'my tasks', 'list'], true)) {
            return [$this->taskList($user, 'all'), 'list_tasks', 'answered', []];
        }
        if (in_array($low, ['overdue'], true)) {
            return [$this->taskList($user, 'overdue'), 'list_tasks', 'answered', []];
        }
        if (preg_match('/^(done|complete|completed|close)\s+#?([\d,\s#]+)$/i', $low, $m)) {
            return $this->completeTasks($user, array_filter(array_map('intval', preg_split('/[\s,#]+/', $m[2]))));
        }

        $intent = $this->understand($user, $text);
        if (! $intent) {
            return ["🤔 Sorry, I didn't understand that.\n\n".$this->help($user, true), 'unknown', 'error', []];
        }

        return $this->plan($user, $intent, $pendingKey);
    }

    /* ------------------------------------------------------------ understanding */

    private function understand(User $user, string $text): ?array
    {
        $today = Carbon::now($this->tz());
        $staff = User::query()->where('organization_id', $user->organization_id)->pluck('name')->implode(', ');
        $system = <<<SYS
You turn a short WhatsApp message from a CA firm (India) into ONE JSON object. Reply with JSON only, no other text.
Today is {$today->format('l, j F Y, H:i')} (India time). The person writing is {$user->name}. Staff names: {$staff}.
The message may be English, Gujarati, Hindi or mixed. Dates like "20 Dec", "tomorrow", "next Monday", "kal" must become YYYY-MM-DD.
Possible JSON shapes (use null for anything not given):
{"intent":"add_task","title":"short task title without client/date","client":"client name or null","due_date":"YYYY-MM-DD|null","priority":"High|Medium|Low|null","assignee":"staff name or null"}
{"intent":"complete_task","task":"words or task number"}
{"intent":"list_tasks","scope":"today|overdue|week|high|all"}
{"intent":"add_meeting","title":"purpose","client":"name|null","start":"YYYY-MM-DD HH:MM","minutes":60,"location":"null or place/link"}
{"intent":"add_reminder","title":"what to renew/pay/do","due_date":"YYYY-MM-DD","time":"HH:MM|null","amount":null}
{"intent":"add_note","client":"name","text":"the note"}
{"intent":"add_bill","client":"name","amount":15000,"description":"what the fee is for"}
{"intent":"query","topic":"today|week|meetings|client|filings|renewals","client":"name|null"}
{"intent":"unknown"}
Meeting without a time: use 11:00. Reminder = anything the person asks to be reminded of (call someone, renew DSC, pay rent...); put the clock time in "time" when given ("5 pm" = 17:00, "in 2 hours" = now + 2h). Note = information to keep on a client's file. Bill = fee to invoice a client.
SYS;
        $res = $this->ai->write($system, $text);
        if (! $res['ok']) {
            return $this->fallbackParse($text);
        }
        $json = trim((string) $res['text']);
        $json = preg_replace('/^```(json)?|```$/m', '', $json);
        if (preg_match('/\{.*\}/s', $json, $m)) {
            $data = json_decode($m[0], true);
            if (is_array($data) && ! empty($data['intent']) && $data['intent'] !== 'unknown') {
                return $data;
            }
        }

        return null;
    }

    /** Works without AI: "add task <title>", "task <title>". */
    private function fallbackParse(string $text): ?array
    {
        if (preg_match('/^(add\s+)?task\s*[:\-]?\s*(.+)$/i', trim($text), $m)) {
            return ['intent' => 'add_task', 'title' => $m[2], 'client' => null, 'due_date' => null, 'priority' => null, 'assignee' => null];
        }

        return null;
    }

    /* ------------------------------------------------------------ plan (preview + ask) */

    private function plan(User $user, array $i, string $pendingKey): array
    {
        $ask = function (array $action, string $preview) use ($pendingKey) {
            Cache::put($pendingKey, $action, now()->addMinutes(15));

            return [$preview."\n\nReply *yes* to save · *no* to cancel", $action['intent'], 'asked', []];
        };
        $date = fn ($d) => $this->date($d);

        switch ($i['intent']) {
            case 'add_task':
                $client = $this->findClient($user, $i['client'] ?? null);
                $assignee = $this->findAssignee($user, $i['assignee'] ?? null);
                $due = $date($i['due_date'] ?? null);
                $prio = in_array($i['priority'] ?? null, ['High', 'Medium', 'Low'], true) ? $i['priority'] : null;
                $title = Str::limit(trim((string) ($i['title'] ?? '')), 180, '');
                if ($title === '') {
                    return ['What is the task? e.g. _add task GST 3B for Shah Traders by 20 Dec_', 'add_task', 'error', []];
                }

                return $ask(['intent' => 'add_task', 'title' => $title, 'client_id' => $client?->id, 'assigned_to' => $assignee->id,
                    'due_date' => $due?->toDateString(), 'priority' => $prio],
                    WaFormat::title('📝', 'New task')."\n".WaFormat::fields(['Task' => $title, 'Client' => $client?->name ?? $this->notFound($i['client'] ?? null),
                        'Due' => $due?->format('D, j M Y'), 'Priority' => $prio, 'Assigned to' => $assignee->id === $user->id ? 'you' : $assignee->name]));

            case 'complete_task':
                $task = $this->findTask($user, (string) ($i['task'] ?? ''));
                if (! $task) {
                    return ["I couldn't find that task. Send *pending* to see your tasks with numbers, then *done 12*.", 'complete_task', 'error', []];
                }

                return $ask(['intent' => 'complete_task', 'task_id' => $task->id],
                    WaFormat::title('✅', 'Mark done?')."\n".WaFormat::fields(['Task' => '#'.$task->id.' '.$task->title, 'Client' => $task->client?->name]));

            case 'list_tasks':
                return [$this->taskList($user, (string) ($i['scope'] ?? 'all')), 'list_tasks', 'answered', []];

            case 'add_meeting':
                $client = $this->findClient($user, $i['client'] ?? null);
                try {
                    $start = Carbon::parse((string) ($i['start'] ?? ''), $this->tz());
                } catch (\Throwable) {
                    return ['When is the meeting? e.g. _meeting with Mehul Shah tomorrow 3 pm_', 'add_meeting', 'error', []];
                }
                $mins = max(15, min(480, (int) ($i['minutes'] ?? 60) ?: 60));
                $title = trim((string) ($i['title'] ?? '')) ?: 'Meeting'.($client ? ' – '.$client->name : '');

                return $ask(['intent' => 'add_meeting', 'title' => Str::limit($title, 180, ''), 'client_id' => $client?->id, 'start' => $start->format('Y-m-d H:i'),
                    'minutes' => $mins, 'location' => $i['location'] ?? null],
                    WaFormat::title('📅', 'New meeting')."\n".WaFormat::fields(['About' => $title, 'Client' => $client?->name ?? $this->notFound($i['client'] ?? null),
                        'When' => $start->format('D, j M · g:i A'), 'Length' => $mins.' min', 'Where' => $i['location'] ?? null, 'Reminder' => '1 hour before']));

            case 'add_reminder':
                $due = $date($i['due_date'] ?? null);
                $title = trim((string) ($i['title'] ?? ''));
                if (! $due || $title === '') {
                    return ['What and when? e.g. _remind me 25 Dec renew DSC of Shah_', 'add_reminder', 'error', []];
                }

                $time = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)/', (string) ($i['time'] ?? ''), $tm) ? sprintf('%02d:%02d', $tm[1], $tm[2]) : null;
                if ($time === null && $due->isToday()) {
                    $time = Carbon::now($this->tz())->addHour()->format('H:00'); // "remind me today …" without a time: next full hour
                }

                return $ask(['intent' => 'add_reminder', 'title' => Str::limit($title, 180, ''), 'due_date' => $due->toDateString(), 'remind_time' => $time, 'amount' => is_numeric($i['amount'] ?? null) ? (float) $i['amount'] : 0],
                    WaFormat::title('⏰', 'New reminder')."\n".WaFormat::fields(['What' => $title, 'When' => $due->format('D, j M Y').' · '.Carbon::createFromFormat('H:i', $time ?? '09:00')->format('g:i A'),
                        'Amount' => is_numeric($i['amount'] ?? null) && $i['amount'] > 0 ? '₹'.number_format((float) $i['amount']) : null])
                    ."\n_I'll message you here at that time._");

            case 'add_note':
                $client = $this->findClient($user, $i['client'] ?? null);
                if (! $client) {
                    return ['Which client is the note for? '.$this->notFound($i['client'] ?? null), 'add_note', 'error', []];
                }
                $note = trim((string) ($i['text'] ?? ''));

                return $ask(['intent' => 'add_note', 'client_id' => $client->id, 'text' => Str::limit($note, 1000, '')],
                    WaFormat::title('🗒️', 'Note on client file')."\n".WaFormat::fields(['Client' => $client->name, 'Note' => $note]));

            case 'add_bill':
                if (! in_array($user->role, ['partner', 'manager', 'ceo'], true)) {
                    return ['Only partners and managers can add fees for billing.', 'add_bill', 'error', []];
                }
                $client = $this->findClient($user, $i['client'] ?? null);
                $amount = (float) ($i['amount'] ?? 0);
                if (! $client || $amount <= 0) {
                    return ['Please give client and amount, e.g. _bill Shah Traders 15000 audit fee_', 'add_bill', 'error', []];
                }
                $desc = trim((string) ($i['description'] ?? '')) ?: 'Professional fees';

                return $ask(['intent' => 'add_bill', 'client_id' => $client->id, 'amount' => $amount, 'description' => Str::limit($desc, 250, '')],
                    WaFormat::title('🧾', 'Fee for billing')."\n".WaFormat::fields(['Client' => $client->name, 'For' => $desc, 'Amount' => '₹'.number_format($amount, 2)])
                    ."\n_Goes to the Billing Queue – invoice it from the dashboard._");

            case 'query':
                return [$this->query($user, (string) ($i['topic'] ?? 'today'), $i['client'] ?? null), 'query', 'answered', []];
        }

        return ["🤔 Sorry, I didn't understand that.\n\n".$this->help($user, true), 'unknown', 'error', []];
    }

    /* ------------------------------------------------------------ execute after "yes" */

    private function execute(User $user, array $a): array
    {
        switch ($a['intent']) {
            case 'add_task':
                $t = Task::create(['title' => $a['title'], 'client_id' => $a['client_id'], 'assigned_to' => $a['assigned_to'], 'created_by' => $user->id,
                    'due_date' => $a['due_date'], 'priority' => $a['priority'] ?? Task::PRIORITY_MEDIUM, 'status' => Task::STATUS_PENDING,
                    'description' => 'Added from WhatsApp']);

                return ['✅ Task *#'.$t->id.'* saved: '.$t->title."\nSend *done ".$t->id.'* when it is finished.', 'add_task', 'saved', ['task', $t->id]];

            case 'complete_task':
                $t = Task::query()->find($a['task_id']);
                if (! $t || ! $this->canTouchTask($user, $t)) {
                    return ['That task is no longer available.', 'complete_task', 'error', []];
                }
                $t->update(['status' => Task::STATUS_COMPLETED]);

                return ['✅ Done: *#'.$t->id.'* '.$t->title, 'complete_task', 'saved', ['task', $t->id]];

            case 'add_meeting':
                $start = Carbon::parse($a['start'], $this->tz());
                $m = Meeting::create(['title' => $a['title'], 'client_id' => $a['client_id'], 'user_id' => $user->id, 'created_by' => $user->id,
                    'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $start->copy()->addMinutes($a['minutes'])->format('Y-m-d H:i:s'),
                    'location' => $a['location'], 'remind_minutes' => 60, 'status' => Meeting::STATUS_SCHEDULED, 'notes' => 'Added from WhatsApp']);

                return ['📅 Meeting saved: *'.$m->title.'* · '.$start->format('D, j M · g:i A')."\nYou'll get a reminder 1 hour before.", 'add_meeting', 'saved', ['meeting', $m->id]];

            case 'add_reminder':
                $r = PersonalRenewal::create(['title' => $a['title'], 'category' => 'Other', 'due_date' => $a['due_date'], 'remind_time' => $a['remind_time'] ?? null, 'amount' => $a['amount'] ?? 0,
                    'status' => PersonalRenewal::STATUS_PENDING, 'user_id' => $user->id, 'notes' => 'Added from WhatsApp']);

                return ['⏰ Reminder saved: *'.$r->title.'* · '.Carbon::parse($a['due_date'])->format('j M Y').' at '.Carbon::createFromFormat('H:i', $r->remind_time ?: '09:00')->format('g:i A')."\nI'll message you here then.", 'add_reminder', 'saved', ['renewal', $r->id]];

            case 'add_note':
                $c = Client::query()->find($a['client_id']);
                if (! $c || ! Gate::forUser($user)->allows('view', $c)) {
                    return ['That client is not available to you.', 'add_note', 'error', []];
                }
                $line = '['.Carbon::now($this->tz())->format('d M Y').' · '.$user->name.' · WhatsApp] '.$a['text'];
                $c->office_notes = trim($line."\n".(string) $c->office_notes);
                $c->save();

                return ['🗒️ Note saved on *'.$c->name.'*.', 'add_note', 'saved', ['client', $c->id]];

            case 'add_bill':
                $w = ClientWorksheet::create(['client_id' => $a['client_id'], 'description' => $a['description'], 'amount' => $a['amount'],
                    'date' => $this->today()->toDateString(), 'is_billed' => false, 'created_by' => $user->id]);

                return ['🧾 ₹'.number_format($a['amount'], 2).' added to the Billing Queue for *'.($w->client->name ?? 'client').'*.', 'add_bill', 'saved', ['worksheet', $w->id]];
        }

        return ['Nothing to save.', $a['intent'] ?? null, 'error', []];
    }

    /* ------------------------------------------------------------ answers */

    private function taskQuery(User $user)
    {
        $q = Task::query()->with('client:id,name')->whereNotIn('status', Task::TERMINAL_STATUSES);
        if (! in_array($user->role, ['partner', 'ceo'], true)) {
            $q->where(fn ($w) => $w->where('assigned_to', $user->id)->orWhere('created_by', $user->id));
        }

        return $q;
    }

    private function taskLine(Task $t): string
    {
        $due = $t->due_date ? ' · '.($t->due_date->lt($this->today()) ? '⚠️ overdue ' : 'due ').$t->due_date->format('j M') : '';

        return '#'.$t->id.' '.$t->title.($t->client ? ' – '.$t->client->name : '').$due;
    }

    private function taskList(User $user, string $scope): string
    {
        $d = $this->today()->toDateString();
        $q = $this->taskQuery($user);
        [$label, $q] = match ($scope) {
            'today' => ['Due today', $q->whereDate('due_date', $d)],
            'overdue' => ['Overdue', $q->whereDate('due_date', '<', $d)],
            'week' => ['Due this week', $q->whereDate('due_date', '<=', $this->today()->addDays(7)->toDateString())],
            'high' => ['High priority', $q->where('priority', Task::PRIORITY_HIGH)],
            default => ['Open tasks', $q],
        };
        $tasks = $q->orderByRaw('due_date is null')->orderBy('due_date')->limit(25)->get();
        if ($tasks->isEmpty()) {
            return '👍 No '.mb_strtolower($label).' tasks.';
        }

        return WaFormat::join([WaFormat::section('📋', $label, $tasks->map(fn ($t) => $this->taskLine($t))->all(), null, 15),
            '_Reply *done 12* to close task #12._']);
    }

    private function todayList(User $user): string
    {
        $d = $this->today()->toDateString();
        $meet = Meeting::query()->visibleTo($user)->where('status', Meeting::STATUS_SCHEDULED)->whereDate('starts_at', $d)->orderBy('starts_at')->get()
            ->map(fn ($m) => $m->starts_at->format('g:i A').' – '.$m->title)->all();
        $over = (clone $this->taskQuery($user))->whereDate('due_date', '<', $d)->orderBy('due_date')->get()->map(fn ($t) => $this->taskLine($t))->all();
        $due = (clone $this->taskQuery($user))->whereDate('due_date', $d)->get()->map(fn ($t) => $this->taskLine($t))->all();
        $body = WaFormat::join([
            WaFormat::title('☀️', 'Today', $this->today()->format('l, j M')),
            WaFormat::section('📅', 'Meetings', $meet),
            WaFormat::section('⚠️', 'Overdue', $over),
            WaFormat::section('📌', 'Due today', $due),
        ]);

        return ($meet || $over || $due) ? $body : $body."\n\n👍 Nothing due today.";
    }

    private function query(User $user, string $topic, ?string $clientName): string
    {
        $today = $this->today();
        if ($topic === 'client' || ($clientName && $topic !== 'week')) {
            $c = $this->findClient($user, $clientName);
            if (! $c) {
                return '🔍 '.$this->notFound($clientName);
            }
            $tasks = Task::query()->where('client_id', $c->id)->whereNotIn('status', Task::TERMINAL_STATUSES)->orderBy('due_date')->limit(10)->get()->map(fn ($t) => $this->taskLine($t))->all();
            $dues = ServiceDue::query()->whereHas('clientService', fn ($q) => $q->where('client_id', $c->id))
                ->whereIn('status', [ServiceDue::STATUS_PENDING, ServiceDue::STATUS_OVERDUE, ServiceDue::STATUS_EXTENDED])
                ->with('clientService.service:id,name')->orderBy('due_date')->limit(10)->get()
                ->map(fn ($f) => ($f->clientService?->service?->name ?? 'Filing').' · '.($f->due_date->lt($today) ? '⚠️ overdue ' : 'due ').$f->due_date->format('j M'))->all();
            $note = trim(Str::before((string) $c->office_notes, "\n"));

            return WaFormat::join([
                WaFormat::title('👤', $c->name, trim(($c->entity_type ?? '').($c->pan ? ' · PAN '.$c->pan : ''), ' ·')),
                WaFormat::fields(['Contact' => $c->primary_contact_name, 'Mobile' => $c->primary_contact_phone, 'Email' => $c->primary_contact_email, 'Latest note' => $note !== '' ? Str::limit($note, 160) : null]),
                WaFormat::section('📌', 'Open tasks', $tasks), WaFormat::section('🗓️', 'Filings due', $dues),
            ]);
        }
        if ($topic === 'meetings') {
            $rows = Meeting::query()->visibleTo($user)->upcoming()->orderBy('starts_at')->limit(10)->get()
                ->map(fn ($m) => $m->starts_at->format('D j M, g:i A').' – '.$m->title)->all();

            return $rows ? WaFormat::section('📅', 'Upcoming meetings', $rows) : '📅 No meetings coming up.';
        }
        if ($topic === 'filings') {
            $rows = ServiceDue::query()->with(['clientService.client:id,name', 'clientService.service:id,name'])
                ->whereIn('status', [ServiceDue::STATUS_PENDING, ServiceDue::STATUS_OVERDUE, ServiceDue::STATUS_EXTENDED])
                ->whereDate('due_date', '<=', $today->copy()->addDays(7)->toDateString())->orderBy('due_date')->limit(20)->get()
                ->filter(fn ($f) => $f->clientService?->client && Gate::forUser($user)->allows('view', $f->clientService->client))
                ->map(fn ($f) => ($f->clientService?->service?->name ?? 'Filing').' – '.$f->clientService->client->name.' · '.($f->due_date->lt($today) ? '⚠️ overdue ' : 'due ').$f->due_date->format('j M'))->values()->all();

            return $rows ? WaFormat::section('🗓️', 'Filings due in 7 days', $rows, null, 15) : '🗓️ No filings due in the next 7 days.';
        }
        if ($topic === 'renewals') {
            $rows = PersonalRenewal::query()->where('status', PersonalRenewal::STATUS_PENDING)->where(fn ($w) => $w->where('user_id', $user->id)->orWhereNull('user_id'))
                ->whereDate('due_date', '<=', $today->copy()->addDays(30)->toDateString())->orderBy('due_date')->get()
                ->map(fn ($r) => $r->title.' · '.$r->due_date->format('j M').($r->amount > 0 ? ' · ₹'.number_format((float) $r->amount) : ''))->all();

            return $rows ? WaFormat::section('⏰', 'Reminders – next 30 days', $rows) : '⏰ Nothing to renew in the next 30 days.';
        }
        if ($topic === 'week') {
            return WaFormat::join([$this->taskList($user, 'week'), $this->query($user, 'filings', null)]);
        }

        return $this->todayList($user);
    }

    public function help(User $user, bool $short = false): string
    {
        $lines = [
            WaFormat::title('🤖', 'CA Dashboard bot', 'Type naturally – English or ગુજરાતી'),
            WaFormat::section('📝', 'Add', [
                '_task GST 3B for Shah Traders by 20 Dec_',
                '_meeting with Mehul Shah tomorrow 3 pm_',
                '_remind me 25 Dec renew DSC_',
                '_note Shah Traders: bank statements received_',
            ] + (in_array($user->role, ['partner', 'manager', 'ceo'], true) ? [4 => '_bill Shah Traders 15000 audit fee_'] : [])),
            WaFormat::section('🔎', 'Ask', ['*today* – meetings, overdue, due today', '*pending* – your open tasks', '*done 12* – close task #12',
                '_what is due this week?_', '_client Shah Traders_']),
        ];
        if ($short) {
            return implode("\n\n", array_slice($lines, 1));
        }

        return WaFormat::join($lines)."\n\n_Everything you add asks *yes* before saving._";
    }

    /* ------------------------------------------------------------ helpers */

    private function date($d): ?Carbon
    {
        if (! $d || ! is_string($d)) {
            return null;
        }
        try {
            return Carbon::parse($d, $this->tz())->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function notFound(?string $name): ?string
    {
        return $name ? '“'.$name.'” not found – saved without client' : null;
    }

    private function findClient(User $user, ?string $name): ?Client
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $norm = fn ($s) => preg_replace('/\b(m\/s|ms|pvt|private|ltd|limited|llp|the|and|&)\b|[^a-z0-9 ]/', '', mb_strtolower($s));
        $want = trim(preg_replace('/\s+/', ' ', $norm($name)));
        $candidates = Client::query()->get()->filter(fn ($c) => Gate::forUser($user)->allows('view', $c));
        $best = null;
        $bestScore = 0;
        foreach ($candidates as $c) {
            $have = trim(preg_replace('/\s+/', ' ', $norm($c->name)));
            if ($have === $want) {
                return $c;
            }
            $score = str_contains($have, $want) || str_contains($want, $have) ? 90 : 0;
            similar_text($have, $want, $pct);
            $score = max($score, $pct);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$c, $score];
            }
        }

        return $bestScore >= 70 ? $best : null;
    }

    private function findAssignee(User $user, ?string $name): User
    {
        if (! $name || ! in_array($user->role, ['partner', 'manager', 'ceo'], true)) {
            return $user;
        }
        $staff = User::query()->where('organization_id', $user->organization_id)->get(['id', 'name', 'role']);
        $hit = $staff->first(fn ($u) => stripos($u->name, trim($name)) !== false)
            ?? $staff->first(fn ($u) => stripos(trim($name), Str::before($u->name, ' ')) !== false);

        return $hit ?? $user;
    }

    private function canTouchTask(User $user, Task $t): bool
    {
        return in_array($user->role, ['partner', 'ceo', 'manager'], true) || $t->assigned_to === $user->id || $t->created_by === $user->id;
    }

    private function findTask(User $user, string $ref): ?Task
    {
        if (preg_match('/#?(\d+)/', $ref, $m)) {
            $t = Task::query()->with('client:id,name')->find((int) $m[1]);

            return $t && $this->canTouchTask($user, $t) ? $t : null;
        }
        $words = collect(preg_split('/\s+/', mb_strtolower($ref)))->filter(fn ($w) => mb_strlen($w) > 2);
        if ($words->isEmpty()) {
            return null;
        }

        return $this->taskQuery($user)->get()->sortByDesc(fn ($t) => $words->filter(fn ($w) => str_contains(mb_strtolower($t->title.' '.($t->client->name ?? '')), $w))->count())
            ->first(fn ($t) => $words->contains(fn ($w) => str_contains(mb_strtolower($t->title.' '.($t->client->name ?? '')), $w)));
    }

    private function completeTasks(User $user, array $ids): array
    {
        $done = [];
        foreach (array_slice($ids, 0, 10) as $id) {
            $t = Task::query()->find($id);
            if ($t && $this->canTouchTask($user, $t) && ! in_array($t->status, Task::TERMINAL_STATUSES, true)) {
                $t->update(['status' => Task::STATUS_COMPLETED]);
                $done[] = '#'.$t->id.' '.$t->title;
            }
        }

        return $done
            ? [WaFormat::section('✅', 'Marked done', $done), 'complete_task', 'saved', count($done) === 1 ? ['task', $ids[0]] : []]
            : ['No open task with that number for you. Send *pending* to see your tasks.', 'complete_task', 'error', []];
    }
}
