@extends('layouts.app')

@section('header', 'Edit meeting')

@section('content')
<div class="mx-auto max-w-2xl" x-data>
    @if ($errors->any())
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    <form method="POST" action="{{ route('meetings.update', $meeting) }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
        @csrf @method('PUT')
        <div>
            <label class="qa-label" for="client_id">Client</label>
            <select id="client_id" name="client_id" class="qa-input">
                <option value="">No client / internal</option>
                @foreach($clients as $c)<option value="{{ $c->id }}" @selected((string) old('client_id', $meeting->client_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="qa-label" for="title">Purpose</label>
            <input id="title" name="title" class="qa-input" maxlength="255" value="{{ old('title', $meeting->title) }}">
        </div>
        <div class="qa-grid qa-grid--3">
            <div><label class="qa-label" for="date">Date</label><input id="date" type="date" name="date" class="qa-input" required value="{{ old('date', $meeting->starts_at->toDateString()) }}"></div>
            <div><label class="qa-label" for="start_time">From</label><input id="start_time" type="time" name="start_time" class="qa-input" required value="{{ old('start_time', $meeting->starts_at->format('H:i')) }}"></div>
            <div><label class="qa-label" for="end_time">To</label><input id="end_time" type="time" name="end_time" class="qa-input" value="{{ old('end_time', $meeting->ends_at?->format('H:i')) }}"></div>
        </div>
        <div>
            <label class="qa-label" for="location">Where</label>
            <input id="location" name="location" class="qa-input" maxlength="500" value="{{ old('location', $meeting->location) }}" placeholder="Office, client's address or a Meet/Zoom link">
        </div>
        <div class="qa-grid">
            <div>
                <label class="qa-label" for="remind_minutes">Remind</label>
                <select id="remind_minutes" name="remind_minutes" class="qa-input">
                    @foreach(\App\Models\Meeting::REMIND_OPTIONS as $min => $label)<option value="{{ $min }}" @selected((int) old('remind_minutes', $meeting->remind_minutes) === $min)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="qa-label" for="user_id">Who attends</label>
                <select id="user_id" name="user_id" class="qa-input">
                    @foreach($users as $u)<option value="{{ $u->id }}" @selected((string) old('user_id', $meeting->user_id) === (string) $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
        </div>
        <div>
            <label class="qa-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="3" class="qa-input qa-textarea">{{ old('notes', $meeting->notes) }}</textarea>
        </div>
        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="qa-submit px-6">Save meeting</button>
            <a href="{{ route('meetings.index') }}" class="inline-flex min-h-12 items-center rounded-xl border border-slate-300 px-5 text-sm font-semibold text-slate-700">Cancel</a>
        </div>
    </form>

    <div class="mt-4 flex flex-wrap gap-2">
        @if($meeting->status === 'scheduled')
        <form method="POST" action="{{ route('meetings.status', $meeting) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="done">
            <button class="min-h-10 rounded-lg bg-emerald-600 px-4 text-sm font-semibold text-white hover:bg-emerald-700">✓ Mark as done</button></form>
        @if($meeting->client_id)
        <button type="button" class="min-h-10 rounded-lg border border-green-300 bg-white px-4 text-sm font-semibold text-green-800 hover:bg-green-50"
            @click="window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: @js($meeting->loadMissing('client')->whatsappPayload()) }))">
            {{ $meeting->client_whatsapp_at ? '✓ Client reminded '.$meeting->client_whatsapp_at->format('j M').' · send again' : 'WhatsApp client' }}</button>
        @endif
        @elseif($meeting->status === 'done')
        <form method="POST" action="{{ route('meetings.status', $meeting) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="scheduled">
            <button class="min-h-10 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700">Undo done</button></form>
        @endif
        @if($meeting->status !== 'cancelled')
        <form method="POST" action="{{ route('meetings.status', $meeting) }}" onsubmit="return confirm('Cancel this meeting?')">@csrf @method('PATCH')<input type="hidden" name="status" value="cancelled">
            <button class="min-h-10 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700">Cancel meeting</button></form>
        @else
        <form method="POST" action="{{ route('meetings.status', $meeting) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="scheduled">
            <button class="min-h-10 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700">Restore meeting</button></form>
        @endif
        <form method="POST" action="{{ route('meetings.destroy', $meeting) }}" onsubmit="return confirm('Delete this meeting permanently?')">@csrf @method('DELETE')
            <button class="min-h-10 rounded-lg border border-red-200 bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Delete</button></form>
    </div>
</div>
@endsection
