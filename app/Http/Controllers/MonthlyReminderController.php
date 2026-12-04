<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientService;
use App\Models\RecurringReminder;
use App\Models\RecurringReminderRun;
use App\Models\Service;
use App\Models\User;
use App\Services\Reminders\RecurringReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Compliance → Monthly reminders: this month's WhatsApp list, and the reminder setup. */
class MonthlyReminderController extends Controller
{
    private function canManage(): bool
    {
        return in_array(auth()->user()->role, ['partner', 'manager'], true);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        RecurringReminderService::generateDueThrottled($user->organization_id);

        $month = RecurringReminder::monthStart($request->query('month'));
        $period = $month->format('Y-m');

        $reminders = RecurringReminder::query()->visibleTo($user)->with('assignee:id,name,mobile')
            ->withCount('clients')->orderByDesc('is_active')->orderBy('send_day')->get();

        $runs = RecurringReminderRun::query()->where('period', $period)
            ->whereIn('recurring_reminder_id', $reminders->pluck('id'))
            ->with(['client:id,name,primary_contact_name,primary_contact_phone', 'task:id,status', 'sender:id,name', 'reminder'])
            ->get()->sortBy(fn ($r) => mb_strtolower($r->client->name ?? ''))->groupBy('recurring_reminder_id');

        $lists = $reminders->filter(fn ($r) => $runs->has($r->id))->map(function ($r) use ($runs) {
            $rows = $runs[$r->id]->values()->map(fn (RecurringReminderRun $run) => [
                'id' => $run->id,
                'client' => $run->client->name ?? '—',
                'client_url' => $run->client ? route('clients.show', $run->client_id) : null,
                'phone' => $run->phone(),
                'en' => $run->message('en'),
                'gu' => $run->message('gu'),
                'sent' => $run->wa_sent_at?->format('j M, g:i A'),
                'sent_by' => $run->sender?->name,
                'task' => $run->task?->status,
                'task_url' => $run->task_id ? route('tasks.edit', $run->task_id) : null,
            ]);

            return ['reminder' => $r, 'rows' => $rows];
        })->values();

        $pendingSetup = $reminders->filter(fn ($r) => $r->is_active && ! $runs->has($r->id));

        return view('monthly-reminders.index', [
            'month' => $month,
            'lists' => $lists,
            'reminders' => $reminders,
            'pendingSetup' => $pendingSetup,
            'canManage' => $this->canManage(),
            'isCurrent' => $period === RecurringReminder::monthStart()->format('Y-m'),
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('monthly-reminders.form', $this->formData(new RecurringReminder([
            'send_day' => 1, 'due_day' => 5, 'create_task' => true, 'notify_staff' => true, 'notify_me' => true, 'is_active' => true,
            'message_en' => RecurringReminder::DEFAULT_EN, 'message_gu' => RecurringReminder::DEFAULT_GU,
        ])));
    }

    public function edit(RecurringReminder $monthlyReminder)
    {
        abort_unless($this->canManage(), 403);

        return view('monthly-reminders.form', $this->formData($monthlyReminder));
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);
        [$data, $clientIds] = $this->validated($request);
        $r = RecurringReminder::create($data + ['created_by' => $request->user()->id]);
        $r->clients()->sync($clientIds);
        $made = $this->maybeGenerateNow($r);

        return redirect()->route('monthly-reminders.index')->with('success', 'Monthly reminder saved for '.count($clientIds).' client'.(count($clientIds) === 1 ? '' : 's').'.'
            .($made ? " This month's list is ready below." : ' The list will appear on the '.RecurringReminder::dayLabel($r->send_day).'.'));
    }

    public function update(Request $request, RecurringReminder $monthlyReminder)
    {
        abort_unless($this->canManage(), 403);
        [$data, $clientIds] = $this->validated($request);
        $monthlyReminder->update($data);
        $monthlyReminder->clients()->sync($clientIds);
        $this->maybeGenerateNow($monthlyReminder);

        return redirect()->route('monthly-reminders.index')->with('success', 'Monthly reminder updated.');
    }

    public function toggle(RecurringReminder $monthlyReminder)
    {
        abort_unless($this->canManage(), 403);
        $monthlyReminder->update(['is_active' => ! $monthlyReminder->is_active]);

        return back()->with('success', $monthlyReminder->is_active ? 'Reminder switched on.' : 'Reminder paused. Nothing new will be created until you switch it on.');
    }

    public function destroy(RecurringReminder $monthlyReminder)
    {
        abort_unless($this->canManage(), 403);
        $monthlyReminder->runs()->delete();
        $monthlyReminder->clients()->detach();
        $monthlyReminder->delete();

        return redirect()->route('monthly-reminders.index')->with('success', 'Monthly reminder deleted. Tasks already created are kept.');
    }

    /** Make this month's list now, before the reminder day. */
    public function generateNow(RecurringReminder $monthlyReminder, RecurringReminderService $svc)
    {
        abort_unless($this->canManage(), 403);
        $made = $svc->generate($monthlyReminder, RecurringReminder::monthStart());

        return back()->with('success', $made ? "This month's list is ready ({$made} client".($made === 1 ? '' : 's').').' : 'This month’s list already exists.');
    }

    /** Called when WhatsApp is opened for a client (JSON), or to undo. */
    public function markSent(Request $request, RecurringReminderRun $run)
    {
        $this->authorizeRun($request->user(), $run);
        $undo = $request->boolean('undo');
        $run->update($undo
            ? ['wa_sent_at' => null, 'wa_sent_by' => null, 'wa_lang' => null]
            : ['wa_sent_at' => now(), 'wa_sent_by' => $request->user()->id, 'wa_lang' => $request->input('lang') === 'gu' ? 'gu' : 'en']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'sent' => $run->wa_sent_at?->format('j M, g:i A'), 'sent_by' => $undo ? null : $request->user()->name]);
        }

        return back();
    }

    private function authorizeRun(User $user, RecurringReminderRun $run): void
    {
        abort_unless($run->reminder && RecurringReminder::query()->visibleTo($user)->whereKey($run->recurring_reminder_id)->exists(), 403);
    }

    private function maybeGenerateNow(RecurringReminder $r): int
    {
        $month = RecurringReminder::monthStart();
        if (! $r->is_active || ! $r->runsInMonth($month->month) || $r->sendDateFor($month)->gt(Carbon::now(\App\Support\AutomationSettings::TIMEZONE)->startOfDay())) {
            return 0;
        }

        return app(RecurringReminderService::class)->generate($r, $month);
    }

    /** @return array{0: array, 1: array<int>} */
    private function validated(Request $request): array
    {
        $orgUsers = User::query()->where('organization_id', $request->user()->organization_id)->pluck('id')->all();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'send_day' => ['required', 'integer', 'between:1,31'],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'assigned_to' => ['nullable', 'integer', Rule::in($orgUsers)],
            'message_en' => ['required', 'string', 'max:2000'],
            'message_gu' => ['nullable', 'string', 'max:2000'],
            'client_ids' => ['required', 'array', 'min:1'],
            'client_ids.*' => ['integer'],
            'months' => ['nullable', 'array'],
            'months.*' => ['integer', 'between:1,12'],
        ], ['client_ids.required' => 'Tick at least one client.']);

        $clientIds = Client::query()->whereIn('id', $data['client_ids'])->pluck('id')->all();
        unset($data['client_ids']);
        $data['months'] = ! empty($data['months']) && count(array_unique($data['months'])) < 12 ? array_values(array_unique(array_map('intval', $data['months']))) : null;
        foreach (['create_task', 'notify_staff', 'notify_me', 'is_active'] as $f) {
            $data[$f] = $request->boolean($f);
        }

        return [$data, $clientIds];
    }

    private function formData(RecurringReminder $r): array
    {
        $clients = Client::query()->orderBy('name')->get(['id', 'name', 'primary_contact_phone', 'status']);
        $byService = ClientService::query()->where('status', ClientService::STATUS_ACTIVE)->get(['client_id', 'service_id'])
            ->groupBy('service_id')->map(fn ($g) => $g->pluck('client_id')->unique()->values());
        $services = Service::query()->whereIn('id', $byService->keys())->orderBy('name')->get(['id', 'name'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'clients' => $byService[$s->id]]);

        return [
            'reminder' => $r,
            'clients' => $clients,
            'services' => $services,
            'selected' => old('client_ids', $r->exists ? $r->clients()->pluck('clients.id')->all() : []),
            'team' => User::query()->where('organization_id', auth()->user()->organization_id)->where('role', '!=', 'article')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
