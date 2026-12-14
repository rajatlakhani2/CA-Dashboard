@extends('layouts.app')

@section('header', 'Mutual Funds')

@php
    $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('mf._tabs')

    <section class="flex flex-wrap items-start gap-4 rounded-2xl border border-slate-200 bg-white p-4">
        <div class="min-w-0 flex-1">
            <h1 class="text-xl font-bold text-slate-900">{{ $client->displayName() }}</h1>
            <p class="text-xs text-slate-500">{{ $client->family ? 'Family: '.$client->family : '' }}@if($client->other_names) · also on Prudent as: {{ collect($client->other_names)->implode(' · ') }}@endif</p>
            @if($client->licHolder)<a class="mt-1 inline-block text-xs font-semibold text-violet-700 hover:underline" href="{{ route('lic.holders.show', $client->licHolder) }}">LIC policyholder: {{ $client->licHolder->displayName() }} ↗</a>@endif
        </div>
        <div class="grid grid-cols-3 gap-3 text-right tabular-nums">
            <div><p class="text-xs text-slate-500">AUM (latest)</p><p class="text-lg font-bold">{{ $inr($data['aum']) }}</p></div>
            <div><p class="text-xs text-slate-500">Commission to date</p><p class="text-lg font-bold text-emerald-700">{{ $inr($data['total'], 2) }}</p></div>
            <div><p class="text-xs text-slate-500">Clawback</p><p class="text-lg font-bold {{ $data['clawback'] ? 'text-rose-700' : 'text-slate-400' }}">{{ $data['clawback'] ? '−'.$inr($data['clawback'], 2) : '–' }}</p></div>
        </div>
        <a href="{{ route('mf.register', ['client' => $client->id]) }}" class="w-full text-sm font-semibold text-blue-700 hover:underline sm:w-auto">Every trail line →</a>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Holdings – folio &amp; scheme</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-xs text-slate-500"><tr>
                <th class="px-3 py-2 text-left">Scheme</th><th class="px-3 py-2 text-left">Folio</th><th class="px-3 py-2 text-left">First purchase</th>
                <th class="px-3 py-2 text-right">AUM (last bill)</th><th class="px-3 py-2 text-right">Rate %</th>
                @foreach($data['years'] as $y)<th class="px-3 py-2 text-right">{{ $y }}</th>@endforeach
                <th class="px-3 py-2 text-right">Total</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($data['holdings'] as $h)
                <tr class="{{ $h['active'] ? '' : 'bg-slate-50 text-slate-500' }}">
                    <td class="px-3 py-2"><a class="hover:underline" href="{{ route('mf.register', ['client' => $client->id, 'scheme' => $h['scheme']]) }}">{{ $h['scheme'] }}</a>
                        @unless($h['active'])<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800">no trail since {{ $h['last_month']->format('M Y') }}</span>@endunless</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $h['folio'] }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $h['first_tran'] ? \Carbon\Carbon::parse($h['first_tran'])->format('d-m-Y') : '' }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($h['aum']) }}</td>
                    <td class="px-3 py-2 text-right">{{ number_format($h['rate'], 2) }}</td>
                    @foreach($data['years'] as $y)<td class="px-3 py-2 text-right">{{ isset($h['by_fy'][$y]) ? $inr($h['by_fy'][$y], 2) : '' }}</td>@endforeach
                    <td class="px-3 py-2 text-right font-semibold">{{ $inr($h['total'], 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Month by month</h2>
            <div class="max-h-[26rem] overflow-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Bill month</th><th class="px-3 py-2 text-right">AUM</th><th class="px-3 py-2 text-right">Commission</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach(array_reverse($data['monthly']) as $m)
                    <tr><td class="px-3 py-1.5">{{ $m['month']->format('M Y') }}</td><td class="px-3 py-1.5 text-right">{{ $inr($m['aum']) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($m['comm'], 2) }}</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </section>

        <div class="space-y-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-4">
                <h2 class="text-base font-bold text-slate-900">Details</h2>
                <form method="POST" action="{{ route('mf.clients.update', $client) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                    @csrf @method('PUT')
                    <label class="text-xs font-semibold text-slate-600">Mobile<input name="mobile" value="{{ old('mobile', $client->mobile) }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold text-slate-600">Email<input type="email" name="email" value="{{ old('email', $client->email) }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold text-slate-600">PAN<input name="pan" maxlength="10" value="{{ old('pan', $client->pan) }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm uppercase"></label>
                    <label class="text-xs font-semibold text-slate-600">Family<input name="family" value="{{ old('family', $client->family) }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold text-slate-600 sm:col-span-2">Same person in LIC
                        <select name="lic_policyholder_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <option value="">— not linked —</option>
                            @foreach($holders as $h)<option value="{{ $h->id }}" @selected($client->lic_policyholder_id == $h->id || (! $client->lic_policyholder_id && $suggestHolder?->id === $h->id))>{{ $h->displayName() }}{{ $suggestHolder?->id === $h->id && ! $client->lic_policyholder_id ? ' (suggested – same name)' : '' }}</option>@endforeach
                        </select></label>
                    <label class="text-xs font-semibold text-slate-600 sm:col-span-2">Notes<textarea name="notes" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ old('notes', $client->notes) }}</textarea></label>
                    <div class="sm:col-span-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Save</button></div>
                </form>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-4" x-data="{ pick: '' }">
                <h2 class="text-sm font-bold text-slate-900">Same person under another name?</h2>
                <p class="text-xs text-slate-500">Moves that record's trail and clawbacks here. Logged below – you can undo it.</p>
                <form method="POST" action="{{ route('mf.clients.merge', $client) }}" class="mt-2 flex flex-wrap gap-2" onsubmit="return confirm('Merge the selected client into {{ addslashes($client->displayName()) }}? You can undo this later.')">
                    @csrf
                    <select name="other_id" x-model="pick" required class="rounded-lg border-slate-300 text-sm"><option value="">Choose client to merge in…</option>
                        @foreach($others as $o)<option value="{{ $o->id }}">{{ $o->displayName() }}</option>@endforeach</select>
                    <button class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white disabled:opacity-40" :disabled="!pick">Merge into this</button>
                </form>
                @if($merges->isNotEmpty())
                <ul class="mt-3 divide-y divide-slate-100 border-t border-slate-100 text-sm">
                    @foreach($merges as $m)
                    <li class="flex flex-wrap items-center gap-2 py-2">
                        <span class="min-w-0 flex-1 {{ $m->undone_at ? 'text-slate-400 line-through' : 'text-slate-700' }}">Merged “{{ $m->merged_name }}” · {{ $m->created_at->timezone('Asia/Kolkata')->format('d M Y, g:i A') }}@if($m->merger) · {{ $m->merger->name }}@endif</span>
                        @if($m->undone_at)<span class="text-xs text-slate-500">Undone {{ $m->undone_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>
                        @else<form method="POST" action="{{ route('mf.merges.undo', $m) }}" onsubmit="return confirm('Undo this merge?')">@csrf<button class="text-xs font-semibold text-rose-700 hover:underline">Undo</button></form>@endif
                    </li>
                    @endforeach
                </ul>
                @endif
            </section>

            @if($data['clawbacks']->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white">
                <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Clawbacks</h2>
                <table class="w-full text-sm tabular-nums">
                    <thead class="bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Bill</th><th class="px-3 py-2 text-left">Scheme</th><th class="px-3 py-2 text-left">Redeemed</th><th class="px-3 py-2 text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach($data['clawbacks'] as $cb)
                        <tr><td class="px-3 py-1.5">{{ $cb->pay_month->format('M Y') }}</td><td class="px-3 py-1.5">{{ $cb->scheme }}</td><td class="px-3 py-1.5">{{ $cb->redeemed_on?->format('d-m-Y') }}</td><td class="px-3 py-1.5 text-right text-rose-700">−{{ $inr($cb->amount, 2) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
            @endif
        </div>
    </div>
</div>
@endsection
