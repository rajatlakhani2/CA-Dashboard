<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Client meetings: book, list, edit, mark done or cancel. */
class MeetingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $show = $request->query('show') === 'past' ? 'past' : 'upcoming';

        $query = Meeting::visibleTo($user)->with(['client:id,name,primary_contact_name,primary_contact_phone', 'user:id,name']);
        if ($show === 'past') {
            $meetings = $query->where(fn ($q) => $q->where('starts_at', '<', now()->startOfDay())->orWhere('status', '!=', Meeting::STATUS_SCHEDULED))
                ->orderByDesc('starts_at')->paginate(30)->withQueryString();
        } else {
            $meetings = $query->where('status', Meeting::STATUS_SCHEDULED)->where('starts_at', '>=', now()->startOfDay())
                ->orderBy('starts_at')->paginate(50)->withQueryString();
        }

        return view('meetings.index', compact('meetings', 'show'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $meeting = Meeting::create($data + ['created_by' => $request->user()->id, 'status' => Meeting::STATUS_SCHEDULED]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Meeting booked for '.$meeting->starts_at->format('D, j M · g:i A').'.', 'id' => $meeting->id,
                'whatsapp' => $request->boolean('whatsapp_client') && $meeting->client_id ? $meeting->load('client')->whatsappPayload() : null]);
        }

        return redirect()->route('meetings.index')->with('success', 'Meeting booked.');
    }

    public function edit(Request $request, Meeting $meeting)
    {
        abort_unless($meeting->canBeManagedBy($request->user()), 403);

        return view('meetings.edit', [
            'meeting' => $meeting,
            'clients' => Client::where('status', Client::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name']),
            'users' => $this->attendees($request->user())->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Meeting $meeting)
    {
        abort_unless($meeting->canBeManagedBy($request->user()), 403);
        $data = $this->validated($request);
        if ($meeting->starts_at?->ne($data['starts_at']) || (int) $meeting->remind_minutes !== (int) $data['remind_minutes']) {
            $data['reminded_at'] = null; // time changed: remind again
        }
        $meeting->update($data);

        return redirect()->route('meetings.index')->with('success', 'Meeting updated.');
    }

    public function setStatus(Request $request, Meeting $meeting)
    {
        abort_unless($meeting->canBeManagedBy($request->user()), 403);
        $status = $request->validate(['status' => 'required|in:scheduled,done,cancelled'])['status'];
        $meeting->update(['status' => $status]);

        $msg = ['done' => 'Meeting marked as done.', 'cancelled' => 'Meeting cancelled.', 'scheduled' => 'Meeting restored.'][$status];

        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $msg]) : back()->with('success', $msg);
    }

    /** Called when WhatsApp to the client is opened for this meeting. */
    public function clientWhatsapp(Request $request, Meeting $meeting)
    {
        abort_unless($meeting->canBeManagedBy($request->user()), 403);
        $meeting->update(['client_whatsapp_at' => now()]);

        return response()->json(['ok' => true, 'sent' => $meeting->client_whatsapp_at->format('j M, g:i A')]);
    }

    public function destroy(Request $request, Meeting $meeting)
    {
        abort_unless($meeting->canBeManagedBy($request->user()), 403);
        $meeting->delete();

        return redirect()->route('meetings.index')->with('success', 'Meeting deleted.');
    }

    private function attendees(User $user)
    {
        $q = User::query()->where('organization_id', $user->organization_id)->orderBy('name');

        return $user->managesFirmModules() ? $q : $q->whereKey($user->id);
    }

    private function validated(Request $request): array
    {
        $user = $request->user();
        $v = $request->validate([
            'title' => 'nullable|string|max:255',
            'client_id' => 'nullable|exists:clients,id',
            'user_id' => 'nullable|exists:users,id',
            'date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i',
            'location' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:5000',
            'remind_minutes' => 'nullable|integer|in:'.implode(',', array_keys(Meeting::REMIND_OPTIONS)),
        ]);

        $starts = Carbon::parse($v['date'].' '.$v['start_time']);
        $ends = ! empty($v['end_time']) ? Carbon::parse($v['date'].' '.$v['end_time']) : null;
        if ($ends && $ends->lte($starts)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['end_time' => 'End time must be after the start time.']);
        }

        // Staff can only book meetings for themselves; partners/managers can book for anyone in the firm.
        $attendee = (int) ($v['user_id'] ?? $user->id);
        if (! $user->managesFirmModules() || ! $this->attendees($user)->whereKey($attendee)->exists()) {
            $attendee = $user->id;
        }

        $client = ! empty($v['client_id']) ? Client::find($v['client_id']) : null;
        $title = trim((string) ($v['title'] ?? '')) ?: ($client ? 'Meeting with '.$client->name : 'Meeting');

        return [
            'title' => $title,
            'client_id' => $client?->id,
            'user_id' => $attendee,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'location' => $v['location'] ?? null,
            'notes' => $v['notes'] ?? null,
            'remind_minutes' => (int) ($v['remind_minutes'] ?? 30),
        ];
    }
}
