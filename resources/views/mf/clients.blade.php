@extends('layouts.app')

@section('header', 'Mutual Funds')

@php $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d); @endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('mf._tabs')
    <section class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <h1 class="text-base font-bold text-slate-900">MF clients · {{ $clients->count() }}</h1>
            <form method="GET" class="ml-auto"><input type="search" name="q" value="{{ $q }}" placeholder="Search name or family" class="rounded-lg border-slate-300 text-sm"></form>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-xs text-slate-500"><tr>
                <th class="px-3 py-2 text-left">Client</th><th class="px-3 py-2 text-left">Family (Prudent)</th><th class="px-3 py-2 text-left">Mobile</th><th class="px-3 py-2 text-left">LIC</th>
                <th class="px-3 py-2 text-right">AUM (latest)</th><th class="px-3 py-2 text-right">Commission to date</th><th class="px-3 py-2 text-right">Clawback</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($clients as $x)
                @php $c = $x['c']; $g = $x['g']; @endphp
                <tr>
                    <td class="px-3 py-2"><a href="{{ route('mf.clients.show', $c) }}" class="font-semibold text-blue-700 hover:underline">{{ $c->displayName() }}</a>
                        @if($c->other_names)<div class="text-xs text-slate-500">also: {{ collect($c->other_names)->implode(' · ') }}</div>@endif</td>
                    <td class="px-3 py-2 text-slate-600">{{ $c->family }}</td>
                    <td class="px-3 py-2">{{ $c->mobile }}</td>
                    <td class="px-3 py-2">@if($c->licHolder)<a class="text-xs font-semibold text-violet-700 hover:underline" href="{{ route('lic.holders.show', $c->licHolder) }}">LIC ↗</a>@endif</td>
                    <td class="px-3 py-2 text-right {{ ($g['aum'] ?? 0) > 0 ? 'font-semibold' : 'text-slate-400' }}">{{ ($g['aum'] ?? 0) > 0 ? $inr($g['aum']) : 'nil' }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($g['total'] ?? 0, 2) }}</td>
                    <td class="px-3 py-2 text-right {{ ($g['claw'] ?? 0) ? 'text-rose-700' : 'text-slate-300' }}">{{ ($g['claw'] ?? 0) ? '−'.$inr($g['claw'], 2) : '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>
</div>
@endsection
