@extends('layouts.app')

@section('header', 'Mutual Funds')

@php
    $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $lakh = fn ($v) => $v === null ? '–' : number_format($v / 100000, 2).' L';
    $curFy = $years->last();
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('mf._tabs')

    @if($billCount === 0)
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900">
            <h2 class="text-base font-bold">No commission bills yet</h2>
            <p class="mt-1">Go to <a class="font-semibold underline" href="{{ route('mf.settings') }}">Bills &amp; upload</a> and upload the Prudent file (<b>prudent-commission-….csv.gz</b> in your Downloads), or a month's “Commission Deal Slip” CSV.</p>
        </section>
    @else
    <section class="cd-kpis grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">AUM earning trail · {{ $latest['month']->format('M Y') }} bill</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">₹{{ $lakh($latest['aum']) }}</p>
            <p class="text-xs text-slate-500">{{ $latest['clients'] }} clients · {{ $latest['folios'] }} folios</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">Latest bill · {{ $latest['month']->format('M Y') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">₹{{ $inr($latest['amount'] ?? $latest['net'], 2) }}</p>
            <p class="text-xs text-slate-500">trail ₹{{ $inr($latest['trail'], 2) }}@if($latest['clawback']) · clawback ₹{{ $inr($latest['clawback'], 2) }}@endif</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">Commission {{ $curFy['fy'] }} (net of clawback)</p>
            <p class="mt-1 text-2xl font-bold text-emerald-700">₹{{ $inr($curFy['net'], 0) }}</p>
            <p class="text-xs text-slate-500">{{ $curFy['months'] }} months · trail yield {{ $curFy['yield'] !== null ? number_format($curFy['yield'], 2).'%' : '–' }} a year</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">Since {{ $months->first()['month']->format('M Y') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">₹{{ $inr($years->sum('net'), 0) }}</p>
            <p class="text-xs text-slate-500">{{ $billCount }} bills · {{ $clientCount }} clients @if($missing)<a href="{{ route('mf.controls') }}#c-missing" class="font-semibold text-rose-700">· {{ count($missing) }} months without a bill</a>@endif</p>
        </div>
    </section>

    <x-cd-bar-chart title="Net commission by bill month" color="#188754"
        :items="$months->take(-24)->map(fn ($m) => ['label' => $m['month']->format('M y'), 'value' => (float) $m['net'], 'tip' => $m['month']->format('M Y').': ₹'.number_format($m['net'], 0).' net · AUM ₹'.number_format($m['aum'] / 100000, 2).' L'])->values()->all()"
        note="Last 24 bills. Hover a bar for AUM." />

    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Year-wise</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-xs text-slate-500"><tr>
                <th class="px-3 py-2 text-left">Financial year</th><th class="px-3 py-2 text-right">Bills (months)</th><th class="px-3 py-2 text-right">Trail</th>
                <th class="px-3 py-2 text-right">Clawback</th><th class="px-3 py-2 text-right">Net commission</th><th class="px-3 py-2 text-right">Bills paid (incl. GST)</th>
                <th class="px-3 py-2 text-right">Average AUM</th><th class="px-3 py-2 text-right">AUM at year end</th><th class="px-3 py-2 text-right">Trail yield / yr</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($years->reverse() as $y)
                <tr>
                    <td class="px-3 py-2 font-semibold"><a class="text-blue-700 hover:underline" href="{{ route('mf.reports', ['view' => 'month', 'fy' => $y['fy']]) }}">{{ $y['fy'] }}</a></td>
                    <td class="px-3 py-2 text-right">{{ $y['months'] }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($y['trail'], 2) }}</td>
                    <td class="px-3 py-2 text-right {{ $y['clawback'] ? 'text-rose-700' : 'text-slate-300' }}">{{ $y['clawback'] ? '−'.$inr($y['clawback'], 2) : '–' }}</td>
                    <td class="px-3 py-2 text-right font-bold text-emerald-700">{{ $inr($y['net'], 2) }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($y['amount'], 2) }}</td>
                    <td class="px-3 py-2 text-right">{{ $lakh($y['avg_aum']) }}</td>
                    <td class="px-3 py-2 text-right">{{ $lakh($y['end_aum']) }}</td>
                    <td class="px-3 py-2 text-right">{{ $y['yield'] !== null ? number_format($y['yield'], 2).'%' : '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Month by month</h2>
            <div class="max-h-[30rem] overflow-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Bill month</th><th class="px-3 py-2 text-right">AUM</th><th class="px-3 py-2 text-right">Net comm.</th><th class="px-3 py-2 text-right">Bill</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($months->reverse() as $m)
                    <tr><td class="px-3 py-1.5"><a class="text-blue-700 hover:underline" href="{{ route('mf.register', ['month' => $m['month']->format('Y-m')]) }}">{{ $m['month']->format('M Y') }}</a>@if($m['bills'] > 1)<span class="ml-1 text-xs text-slate-500">({{ $m['bills'] }} bills)</span>@endif</td>
                        <td class="px-3 py-1.5 text-right">{{ $lakh($m['aum']) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($m['net'], 2) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($m['amount'], 2) }}</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Top clients by AUM ({{ $latest['month']->format('M Y') }})</h2>
            <table class="w-full text-sm tabular-nums">
                <thead class="bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Client</th><th class="px-3 py-2 text-right">AUM</th><th class="px-3 py-2 text-right">Commission to date</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($top as $c)
                    <tr><td class="px-3 py-1.5"><a class="text-blue-700 hover:underline" href="{{ route('mf.clients.show', $c['id']) }}">{{ $c['name'] }}</a></td>
                        <td class="px-3 py-1.5 text-right">{{ $inr($c['aum']) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($c['total'], 2) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>
    @endif
</div>
@endsection
