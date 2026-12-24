<?php

namespace App\Http\Controllers;

use App\Models\PersonalRenewal;
use Illuminate\Http\Request;

class PersonalRenewalController extends Controller
{
    public function index(Request $request)
    {
        $query = PersonalRenewal::where('user_id', auth()->id());

        if ($request->has('tab') && $request->tab !== 'All') {
            $query->where('category', $request->tab);
        }

        $renewals = $query->orderBy('due_date', 'asc')->get();

        $pendingAll = PersonalRenewal::where('user_id', auth()->id())
            ->where('status', PersonalRenewal::STATUS_PENDING)
            ->get();

        $categoryCounts = [
            'All' => $pendingAll->count(),
            'LIC' => $pendingAll->where('category', 'LIC')->count(),
            'Loan' => $pendingAll->where('category', 'Loan')->count(),
            'Medical' => $pendingAll->where('category', 'Medical')->count(),
            'Other' => $pendingAll->where('category', 'Other')->count(),
        ];

        $events = $renewals->map(function ($renewal) {
            $clientName = $renewal->client?->name ?? 'Personal Renewal';
            $color = $renewal->status === PersonalRenewal::STATUS_PAID ? '#22c55e' : '#ef4444';

            return [
                'id' => 'renewal_' . $renewal->id,
                'title' => $renewal->title . ' (' . $renewal->amount . ')',
                'start' => $renewal->due_date->format('Y-m-d'),
                'backgroundColor' => $color,
                'borderColor' => $color,
                'textColor' => '#ffffff',
                'editable' => $renewal->status !== PersonalRenewal::STATUS_PAID,
                'extendedProps' => [
                    'type' => 'renewal',
                    'db_id' => $renewal->id,
                    'status' => $renewal->status,
                    'client_name' => $clientName,
                    'details' => $renewal->category . ' • ₹' . number_format($renewal->amount, 2),
                    'title_text' => $renewal->title,
                ],
            ];
        })->values()->all();

        return view('personal-renewals.index', compact('renewals', 'events', 'categoryCounts'));
    }

    public function create()
    {
        return view('personal-renewals.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|in:LIC,Loan,Medical,Other',
            'due_date' => 'required|date',
            'remind_time' => ['nullable', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'],
            'amount' => 'required|numeric|min:0',
            'frequency' => 'nullable|string',
            'notes' => 'nullable|string',
            'client_id' => 'nullable|exists:clients,id',
            'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', // 5MB max
        ]);

        $validated['user_id'] = auth()->id();
        $validated['status'] = PersonalRenewal::STATUS_PENDING;

        if ($request->hasFile('document')) {
            $path = $request->file('document')->store('personal_renewals', 'public');
            $validated['document_path'] = $path;
        }

        $renewal = PersonalRenewal::create($validated);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Reminder saved for '.$renewal->due_date->format('D, j M').' at '.\Illuminate\Support\Carbon::createFromFormat('H:i', $renewal->remind_time ?: '09:00')->format('g:i A').'. You will get it on WhatsApp.']);
        }


        return redirect()
            ->route('personal-renewals.index')
            ->with('success', 'Renewal added successfully.');
    }

    /** Personal renewals are private to the person who added them. */
    private function ensureOwner(PersonalRenewal $personalRenewal): void
    {
        abort_unless((int) $personalRenewal->user_id === (int) auth()->id(), 404);
    }

    public function edit(PersonalRenewal $personalRenewal)
    {
        $this->ensureOwner($personalRenewal);
        return view('personal-renewals.edit', compact('personalRenewal'));
    }

    public function update(Request $request, PersonalRenewal $personalRenewal)
    {
        $this->ensureOwner($personalRenewal);
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|in:LIC,Loan,Medical,Other',
            'due_date' => 'required|date',
            'remind_time' => ['nullable', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'],
            'amount' => 'required|numeric|min:0',
            'frequency' => 'nullable|string',
            'status' => 'required|in:' . implode(',', [PersonalRenewal::STATUS_PENDING, PersonalRenewal::STATUS_PAID]),
            'notes' => 'nullable|string',
            'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        if ($request->hasFile('document')) {
            // Delete old file if exists
            if ($personalRenewal->document_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($personalRenewal->document_path)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($personalRenewal->document_path);
            }
            $path = $request->file('document')->store('personal_renewals', 'public');
            $validated['document_path'] = $path;
        }

        // Changing the date or time re-arms the reminder.
        if ($personalRenewal->due_date?->toDateString() !== \Illuminate\Support\Carbon::parse($validated['due_date'])->toDateString()
            || (string) $personalRenewal->remind_time !== (string) ($validated['remind_time'] ?? '')) {
            $validated['reminded_at'] = null;
            $validated['pre_reminded_at'] = null;
        }

        $originalStatus = $personalRenewal->status;
        $personalRenewal->forceFill(array_intersect_key($validated, array_flip(['reminded_at', 'pre_reminded_at'])));
        $personalRenewal->update(array_diff_key($validated, array_flip(['reminded_at', 'pre_reminded_at'])));

        // Auto-create next renewal if recurring and marked as Paid
        if ($originalStatus !== PersonalRenewal::STATUS_PAID && $validated['status'] === PersonalRenewal::STATUS_PAID && !empty($personalRenewal->frequency)) {
            $nextDate = $personalRenewal->due_date->copy();

            switch ($personalRenewal->frequency) {
                case 'Monthly':
                    $nextDate->addMonth();
                    break;
                case 'Quarterly':
                    $nextDate->addQuarter();
                    break;
                case 'Half-Yearly':
                    $nextDate->addMonths(6);
                    break;
                case 'Yearly':
                    $nextDate->addYear();
                    break;
            }

            PersonalRenewal::create([
                'user_id' => $personalRenewal->user_id,
                'client_id' => $personalRenewal->client_id, // Carry over client
                'title' => $personalRenewal->title,
                'category' => $personalRenewal->category,
                'amount' => $personalRenewal->amount,
                'frequency' => $personalRenewal->frequency,
                'due_date' => $nextDate,
                'status' => PersonalRenewal::STATUS_PENDING,
                'notes' => 'Auto-generated renewal',
                // Don't carry over document path for new period usually? Or maybe yes? Let's say no for now.
            ]);

            return redirect()
                ->route('personal-renewals.index')
                ->with('success', 'Renewal marked paid & next cycle created!');
        }

        return redirect()
            ->route('personal-renewals.index', request()->only('tab'))
            ->with('success', 'Renewal updated successfully.');
    }

    public function destroy(PersonalRenewal $personalRenewal)
    {
        $this->ensureOwner($personalRenewal);
        if ($personalRenewal->document_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($personalRenewal->document_path)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($personalRenewal->document_path);
        }

        $personalRenewal->delete();

        return redirect()
            ->route('personal-renewals.index', request()->only('tab'))
            ->with('success', 'Renewal deleted successfully.');
    }

    public function sendWhatsApp(PersonalRenewal $personalRenewal, \App\Services\WhatsAppService $whatsapp)
    {
        $this->ensureOwner($personalRenewal);
        // Use the new template
        $template = $whatsapp->getTemplates()['personal_renewal'];

        $message = str_replace(
            ['{category}', '{title}', '{amount}', '{due_date}'],
            [$personalRenewal->category, $personalRenewal->title, number_format($personalRenewal->amount), $personalRenewal->due_date->format('d M Y')],
            $template
        );

        // Dummy mobile number (User's phone)
        $mobile = auth()->user()->mobile;

        $whatsapp->sendMessage($mobile, $message, deliberate: true);

        return back()->with('success', 'WhatsApp reminder sent successfully!');
    }
}
