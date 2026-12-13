@extends('layouts.app')

@section('header', 'LIC Agency')

@php
    $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $name = fn ($r) => \App\Services\Lic\LicPolicyholderName::readable($r['holder']);
    $badge = fn ($n) => $n ? '<span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-bold text-rose-800">'.$n.' to check</span>' : '<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800">✓ All fine</span>';
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('lic._tabs')

    <section class="grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach([
            ['#c-comm', 'Commission not received', $counts['commission']],
            ['#c-bonus', 'Bonus short / missing', $counts['bonus']],
            ['#c-rate', 'Commission rate lower', $counts['rates']],
            ['#c-missing', 'Months with no bill', $counts['missing']],
            ['#c-tds', 'TDS (194D) to check', $counts['tds']],
        ] as [$href, $t, $n])
        <a href="{{ $href }}" class="rounded-2xl border bg-white p-4 hover:border-slate-400 {{ $n ? 'border-rose-200' : 'border-slate-200' }}">
            <p class="text-xs font-semibold text-slate-500">{{ $t }}</p>
            <p class="mt-1 text-2xl font-bold {{ $n ? 'text-rose-700' : 'text-emerald-700' }}">{{ $n ?: '✓' }}</p>
        </a>
        @endforeach
    </section>

    {{-- 1. commission not received --}}
    <section id="c-comm" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">1. Premium paid – commission received?</h2> {!! $badge($counts['commission']) !!}
            <p class="w-full text-xs text-slate-500">When a client tells you they have paid, mark it with “Client paid” (on Reminders or the policyholder page). If no commission bill carries it within {{ $waitDays }} days of the due date (or the payment date, if later), it turns red here.</p>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-3 py-2">Policyholder</th><th class="px-3 py-2">Policy</th><th class="px-3 py-2">Due</th><th class="px-3 py-2">Client paid on</th>
                <th class="px-3 py-2">Commission expected by</th><th class="px-3 py-2 text-right">Premium</th><th class="px-3 py-2">Status</th><th class="px-3 py-2"></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($commission as $r)
                <tr class="{{ $r['status'] === 'Client paid – commission awaited' ? '' : 'bg-rose-50/50' }}">
                    <td class="px-3 py-2">@if($r['holder_id'])<a class="text-blue-700 hover:underline" href="{{ route('lic.holders.show', $r['holder_id']) }}">{{ $name($r) }}</a>@endif</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r['policy_no'] }} <span class="text-xs text-slate-500">{{ $r['plan_name'] }} · {{ $r['mode'] }}</span></td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r['due']->format('d-m-Y') }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r['paid_on']?->format('d-m-Y') ?? '–' }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ isset($r['commission_by']) ? $r['commission_by']->format('d-m-Y') : '' }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($r['premium']) }}</td>
                    <td class="px-3 py-2">@include('lic._status', ['r' => $r])</td>
                    <td class="px-3 py-2 text-right">@include('lic._client-paid', ['r' => $r])</td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">Every premium that fell due has its commission bill.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    {{-- 2. bonus --}}
    <section id="c-bonus" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">2. Bonus commission on each bill</h2> {!! $badge($counts['bonus']) !!}
            <p class="w-full text-xs text-slate-500">Expected = 40% of first-year commission on bonus (participating) plans in that bill. Bima Jyoti, Jeevan Azad, term and other non-participating plans earn no bonus.</p>
        </div>
        <div class="max-h-[28rem] overflow-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="sticky top-0 bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-3 py-2">Bill</th><th class="px-3 py-2">Processed on</th><th class="px-3 py-2 text-right">First-year comm.</th><th class="px-3 py-2 text-right">On bonus plans</th>
                <th class="px-3 py-2 text-right">Bonus expected</th><th class="px-3 py-2 text-right">Bonus received</th><th class="px-3 py-2 text-right">Difference</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($bonus->sortByDesc('flag') as $b)
                <tr class="{{ $b['flag'] ? 'bg-rose-50/60' : '' }}">
                    <td class="whitespace-nowrap px-3 py-2">{{ $b['bill'] }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $b['processed_on']?->format('d-m-Y') }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($b['fy_commission'], 2) }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($b['par_commission'], 2) }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($b['expected'], 2) }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($b['received'], 2) }}</td>
                    <td class="px-3 py-2 text-right font-semibold {{ $b['flag'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $b['flag'] ? $inr($b['diff'], 2) : '✓' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>

    {{-- 3. rates --}}
    <section id="c-rate" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">3. Commission rate</h2> {!! $badge($counts['rates']) !!}
            <p class="w-full text-xs text-slate-500">Flagged when an instalment got a lower commission % than an earlier instalment of the same policy in the same policy year.</p>
        </div>
        @if($rates['flags']->isNotEmpty())
        <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-3 py-2">Policyholder</th><th class="px-3 py-2">Policy</th><th class="px-3 py-2">Due</th><th class="px-3 py-2 text-right">Policy yr</th>
                <th class="px-3 py-2 text-right">Premium</th><th class="px-3 py-2 text-right">Rate got</th><th class="px-3 py-2 text-right">Earlier rate</th><th class="px-3 py-2 text-right">Short by</th><th class="px-3 py-2">Bill</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($rates['flags'] as $r)
                <tr class="bg-rose-50/50">
                    <td class="px-3 py-2">{{ $name($r) }}</td><td class="px-3 py-2">{{ $r['policy_no'] }}</td><td class="px-3 py-2">{{ $r['due']->format('d-m-Y') }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['policy_year'] }}</td><td class="px-3 py-2 text-right">{{ $inr($r['premium']) }}</td>
                    <td class="px-3 py-2 text-right font-semibold text-rose-700">{{ number_format($r['pct'], 2) }}%</td>
                    <td class="px-3 py-2 text-right">{{ number_format($r['earlier_pct'], 2) }}% <span class="text-xs text-slate-500">({{ $r['earlier_due']->format('d-m-Y') }})</span></td>
                    <td class="px-3 py-2 text-right">{{ $inr($r['short'], 2) }}</td><td class="px-3 py-2 text-xs text-slate-500">{{ $r['bill'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
        <details class="p-4">
            <summary class="cursor-pointer text-sm font-semibold text-slate-700">Every rate LIC paid, by plan and policy year</summary>
            <table class="mt-3 w-full text-sm tabular-nums">
                <thead class="text-left text-xs text-slate-500"><tr><th class="py-1">Plan</th><th class="py-1">Policy year</th><th class="py-1">Type</th><th class="py-1">Rates seen (instalments)</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($rates['table'] as $t)
                    <tr><td class="py-1">{{ $t['plan'] }}</td><td class="py-1">Year {{ $t['policy_year'] }}</td><td class="py-1">{{ $t['fy_ren'] }}</td>
                        <td class="py-1">@foreach($t['rates'] as $rate => $n)<span class="mr-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold {{ count($t['rates']) > 1 ? 'text-amber-800' : 'text-slate-700' }}">{{ $rate }}% × {{ $n }}</span>@endforeach</td></tr>
                @endforeach
                </tbody>
            </table>
        </details>
    </section>

    {{-- 4. missing months --}}
    <section id="c-missing" class="rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-slate-900">4. Months with no commission bill</h2> {!! $badge($counts['missing']) !!}
        </div>
        <p class="mt-1 text-xs text-slate-500">No bill mail or upload at all for these months. Ask LIC / check the branch for the bill PDF and upload it in Settings &amp; bills.</p>
        @if($missing)
            <div class="mt-3 flex flex-wrap gap-2">@foreach($missing as $m)<span class="rounded-full bg-rose-100 px-3 py-1 text-sm font-semibold text-rose-800">{{ $m->format('M Y') }}</span>@endforeach</div>
        @endif
        @if($noMail->isNotEmpty())
            <p class="mt-3 text-sm font-semibold text-slate-700">Instalments that fall in those months (cannot be verified):</p>
            <ul class="mt-1 list-disc pl-5 text-sm text-slate-700">
                @foreach($noMail as $r)<li>{{ $name($r) }} · {{ $r['policy_no'] }} · due {{ $r['due']->format('d-m-Y') }} · ₹{{ $inr($r['premium']) }}</li>@endforeach
            </ul>
        @endif
    </section>

    {{-- 5. TDS --}}
    <section id="c-tds" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">5. TDS on commission (sec. 194D)</h2> {!! $badge($counts['tds']) !!}
            <p class="w-full text-xs text-slate-500">By financial year of the bill. Rate for an individual agent: 5% up to 31-03-2025, 2% from 01-04-2025. No TDS while the year's commission stays within ₹15,000 (₹20,000 from FY 2025-26). Match the TDS with Form 26AS / AIS.</p>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-3 py-2">Financial year</th><th class="px-3 py-2 text-right">Bills</th><th class="px-3 py-2 text-right">Commission + bonus</th><th class="px-3 py-2 text-right">Rate</th>
                <th class="px-3 py-2 text-right">TDS expected</th><th class="px-3 py-2 text-right">TDS deducted</th><th class="px-3 py-2 text-right">Effective %</th><th class="px-3 py-2 text-right">Difference</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($tds as $t)
                <tr class="{{ $t['flag'] ? 'bg-rose-50/60' : '' }}">
                    <td class="px-3 py-2 font-semibold">{{ $t['fy'] }}</td><td class="px-3 py-2 text-right">{{ $t['bills'] }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($t['commission'], 2) }}</td><td class="px-3 py-2 text-right">{{ $t['rate'] }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($t['expected']) }}</td><td class="px-3 py-2 text-right">{{ $inr($t['tds']) }}</td>
                    <td class="px-3 py-2 text-right">{{ $t['pct'] !== null ? number_format($t['pct'], 2).'%' : '–' }}</td>
                    <td class="px-3 py-2 text-right font-semibold {{ $t['flag'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $t['flag'] ? $inr($t['diff']) : '✓' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>
</div>
@endsection
