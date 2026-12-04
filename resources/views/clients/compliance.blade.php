@extends('layouts.app')

@section('header', 'Compliance calendar')

@section('content')
@php
    $radioValue = fn ($group) => collect(array_keys($group['options']))->first(fn ($k) => $k !== '' && in_array($k, $regs, true)) ?? '';
@endphp
<div class="mx-auto max-w-6xl space-y-4">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('clients.show', $client) }}" class="text-sm font-semibold text-blue-700 hover:underline">← {{ $client->name }}</a>
        @if($client->gstin)<span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">GSTIN {{ $client->gstin }}</span>@endif
        @if($client->tan)<span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">TAN {{ $client->tan }}</span>@endif
    </div>

    @if($isNew)
    <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        Tick this client’s registrations. Every due date for the next 12 months is created (and kept rolling), and the client is added to the matching monthly WhatsApp data reminders. We pre-ticked what the client’s GSTIN, TAN and entity type suggest — please check.
    </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
        <form method="POST" action="{{ route('clients.compliance.update', $client) }}" class="space-y-4" x-data="{ gst: @js($radioValue($groups['gst'])) }">
            @csrf @method('PUT')

            @foreach($groups as $gkey => $group)
            <section class="cc-card">
                <h2 class="cc-card__title">{{ $group['label'] }}</h2>
                <div class="cc-options">
                    @if($group['type'] === 'radio')
                        @php $current = $radioValue($group); @endphp
                        @foreach($group['options'] as $val => $label)
                        <label class="cc-opt">
                            <input type="radio" name="regs[{{ $gkey }}]" value="{{ $val }}" @checked($current === $val) @if($gkey === 'gst') x-model="gst" @endif>
                            <span>{{ $label }}</span>
                        </label>
                        @endforeach
                    @else
                        @foreach($group['options'] as $val => $label)
                        <label class="cc-opt">
                            <input type="checkbox" name="regs[{{ $val }}]" value="{{ $val }}" @checked(in_array($val, $regs, true))>
                            <span>{{ $label }}</span>
                        </label>
                        @endforeach
                    @endif
                </div>
                @if($gkey === 'gst')
                <div x-show="gst === 'gst_qrmp'" x-cloak class="mt-3 flex flex-wrap items-center gap-2 text-sm text-slate-700">
                    QRMP GSTR-3B date
                    <select name="gst_state_group" class="min-h-10 rounded-lg border border-slate-300 px-2">
                        <option value="X" @selected($stateGroup === 'X')>22nd – Category X (Gujarat, Maharashtra, South…)</option>
                        <option value="Y" @selected($stateGroup === 'Y')>24th – Category Y (Delhi, UP, Rajasthan, North/East…)</option>
                    </select>
                </div>
                @endif
            </section>
            @endforeach

            <section class="cc-card">
                <label class="flex items-start gap-3 text-sm text-slate-800">
                    <input type="checkbox" name="data_reminders" value="1" @checked($dataReminders) class="mt-0.5 h-5 w-5 rounded border-slate-300 text-blue-600">
                    <span><strong>Monthly WhatsApp data reminders</strong><br>
                    <span class="text-slate-600">Add this client to the firm’s reminders (GST data by 5th, TDS details by 4th, salary data for PF/ESI, advance tax estimate…). You send them one by one from Compliance → Monthly reminders.</span></span>
                </label>
            </section>

            <div class="cc-savebar">
                <a href="{{ route('clients.show', $client) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700">Cancel</a>
                <button type="submit" class="min-h-11 rounded-xl bg-blue-600 px-6 text-sm font-semibold text-white hover:bg-blue-700">Save &amp; create due dates</button>
            </div>
        </form>

        <aside class="cc-card self-start">
            <div class="flex items-baseline justify-between gap-2">
                <h2 class="cc-card__title">Upcoming due dates</h2>
                <span class="text-xs font-semibold text-slate-500">{{ $upcoming->count() }}</span>
            </div>
            @forelse($upcoming->groupBy(fn ($d) => $d->due_date->format('Y-m')) as $ym => $items)
            <div class="mt-3">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ \Illuminate\Support\Carbon::parse($ym.'-01')->format('F Y') }}</p>
                <ul class="mt-1 divide-y divide-slate-100">
                    @foreach($items as $due)
                    <li class="flex items-center gap-3 py-2 text-sm">
                        <span class="cc-date {{ $due->due_date->isPast() ? 'is-late' : ($due->due_date->diffInDays(now()) <= 7 ? 'is-soon' : '') }}">
                            <b>{{ $due->due_date->format('j') }}</b>{{ $due->due_date->format('M') }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium text-slate-900">{{ $due->clientService->service->name ?? 'Filing' }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ \Illuminate\Support\Str::after((string) $due->remarks, 'Period: ') }}</span>
                        </span>
                    </li>
                    @endforeach
                </ul>
            </div>
            @empty
            <p class="mt-3 text-sm text-slate-500">No due dates yet. Tick the registrations and save.</p>
            @endforelse
        </aside>
    </div>
</div>
@endsection
