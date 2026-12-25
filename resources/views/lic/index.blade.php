@extends('layouts.app')

@section('header', 'LIC Agency')

@php
    $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $pct = fn ($v) => $v === null ? '–' : number_format($v, 2).'%';
    $labels = ['holder' => 'Policyholder', 'policy' => 'Policy no.', 'plan' => 'Plan', 'fy' => 'Financial year (due)', 'quarter' => 'Quarter (due)',
        'fy_ren' => 'First-year / Renewal', 'policy_year' => 'Policy year', 'mode' => 'Payment mode', 'status' => 'Status', 'timing' => 'Paid on time?'];
    $active = array_filter($filters, fn ($v) => $v !== null && $v !== '');
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('lic._tabs')

    @if($totals['bills'] === 0)
    <section class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center">
        <p class="text-lg font-bold text-slate-900">No LIC commission bills yet</p>
        <p class="mt-1 text-sm text-slate-600">Open <a class="font-semibold text-blue-700 hover:underline" href="{{ route('lic.settings') }}">Settings &amp; bills</a>: connect the agent’s Gmail (the bills are read automatically every day) or upload the bill PDFs / a ZIP of them.</p>
    </section>
    @else
    <p class="text-sm text-slate-600">
        {{ $totals['bills'] }} commission bills, {{ \Carbon\Carbon::parse($totals['first_bill'])->format('M Y') }} – {{ \Carbon\Carbon::parse($totals['last_bill'])->format('M Y') }}
        · {{ $totals['holders'] }} policyholders · {{ $totals['active'] }} active of {{ $totals['policies'] }} policies · as of {{ $asOf->format('d M Y') }}
    </p>

    {{-- filters --}}
    <form method="GET" action="{{ route('lic.index') }}" class="rounded-2xl border border-slate-200 bg-white p-4" x-data @change="$el.requestSubmit()">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach($labels as $key => $label)
            <label class="flex min-w-0 flex-col gap-1 text-xs font-semibold text-slate-500">{{ $label }}
                <select name="{{ $key }}" class="min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm font-normal text-slate-900">
                    <option value="">All</option>
                    @foreach($options[$key] as $v => $t)
                        <option value="{{ $v }}" @selected((string) ($filters[$key] ?? '') === (string) $v)>{{ $t }}</option>
                    @endforeach
                </select>
            </label>
            @endforeach
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-500">Due from
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm font-normal text-slate-900">
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-500">Due to
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm font-normal text-slate-900">
            </label>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
            <noscript><button class="rounded-lg bg-slate-900 px-3 py-1.5 font-semibold text-white">Apply</button></noscript>
            @if($active)
                <span class="text-slate-500">{{ count($active) }} filter{{ count($active) > 1 ? 's' : '' }} on ·</span>
                <a href="{{ route('lic.index') }}" class="font-semibold text-blue-700 hover:underline">Clear all</a>
            @endif
            <a href="{{ route('lic.index', array_merge($active, ['export' => 'xlsx'])) }}" class="ml-auto rounded-lg border border-slate-300 px-3 py-1.5 font-semibold text-slate-700 hover:border-slate-400">⤓ Excel of these instalments</a>
        </div>
    </form>

    {{-- headline numbers --}}
    <section class="cd-kpis grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
        @foreach([
            ['Premium paid', '₹'.$inr($sum['premium']), $sum['paid'].' instalments'],
            ['Commission', '₹'.$inr($sum['commission'], 2), 'First-year ₹'.$inr($sum['fy_commission']).' · Renewal ₹'.$inr($sum['renewal_commission'])],
            ['Bonus commission', '₹'.$inr($sum['bonus'], 2), 'Total with bonus ₹'.$inr($sum['total'], 2)],
            ['Commission %', $pct($sum['pct']), 'With bonus '.$pct($sum['pct_total'])],
            ['Paid within grace', ($sum['on_time_pct'] ?? '–').'%', $sum['within_grace'].' on time · '.$sum['late'].' late'],
            ['Not paid till date', $sum['not_paid'], '₹'.$inr($sum['not_paid_premium']).' premium'],
            ['Due now / upcoming', $sum['due'].' / '.$sum['upcoming'], 'in grace · next 3 months'],
        ] as [$t, $v, $f])
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">{{ $t }}</p>
            <p class="mt-1 text-xl font-bold text-slate-900 tabular-nums">{{ $v }}</p>
            <p class="mt-0.5 text-xs text-slate-500">{{ $f }}</p>
        </div>
        @endforeach
    </section>
    @if(! $active)
    <p class="text-xs text-slate-500">Bonus: LIC prints it once per bill (₹{{ $inr($totals['bonus'], 2) }} in all); it is credited to each first-year policy at 40% of its first-year commission (participating plans only – Bima Jyoti and other non-participating plans get none).@if($totals['bonus_unallocated'] > 0) ₹{{ $inr($totals['bonus_unallocated'], 2) }} could not be tied to a policy.@endif TDS deducted on all bills: ₹{{ $inr($totals['tds']) }}.</p>
    @endif

    {{-- client-wise --}}
    <x-cd-bar-chart title="Commission by bill month" color="#1b2a4a" :items="$monthly ?? []" note="Total commission on each LIC bill, last 24 months." />

    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-4 py-3 text-base font-bold text-slate-900">Client-wise <span class="text-sm font-normal text-slate-500">· click a name for every instalment</span></h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="bg-slate-50 text-left text-xs text-slate-500">
                    <tr><th class="px-3 py-2">Policyholder</th><th class="px-3 py-2 text-right">Policies</th><th class="px-3 py-2 text-right">Paid</th><th class="px-3 py-2 text-right">Within grace</th><th class="px-3 py-2 text-right">Late</th><th class="px-3 py-2 text-right">Not paid</th><th class="px-3 py-2 text-right">Premium paid</th><th class="px-3 py-2 text-right">First-year comm.</th><th class="px-3 py-2 text-right">Renewal comm.</th><th class="px-3 py-2 text-right">Comm. %</th><th class="px-3 py-2 text-right">Bonus</th><th class="px-3 py-2 text-right">Comm. + bonus</th><th class="px-3 py-2 text-right">Incl. bonus %</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($byHolder as $h)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2">@if($h['holder_id'])<a class="font-semibold text-blue-700 hover:underline" href="{{ route('lic.holders.show', $h['holder_id']) }}">{{ \App\Services\Lic\LicPolicyholderName::readable($h['holder']) }}</a>@else{{ $h['holder'] }}@endif</td>
                        <td class="px-3 py-2 text-right">{{ $h['policies'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $h['paid'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $h['within_grace'] }}</td>
                        <td class="px-3 py-2 text-right {{ $h['late'] ? 'text-amber-700 font-semibold' : '' }}">{{ $h['late'] }}</td>
                        <td class="px-3 py-2 text-right {{ $h['not_paid'] ? 'text-rose-700 font-bold' : '' }}">{{ $h['not_paid'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($h['premium']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($h['fy_commission'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($h['renewal_commission'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $pct($h['pct']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $h['bonus'] ? $inr($h['bonus'], 2) : '–' }}</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ $inr($h['total'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $pct($h['pct_total']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="13" class="px-3 py-6 text-center text-slate-500">No instalments match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- year-wise --}}
    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-4 py-3 text-base font-bold text-slate-900">Year-wise commission <span class="text-sm font-normal text-slate-500">· by financial year of the due date</span></h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="bg-slate-50 text-left text-xs text-slate-500">
                    <tr><th class="px-3 py-2">Financial year</th><th class="px-3 py-2 text-right">Paid</th><th class="px-3 py-2 text-right">Premium paid</th><th class="px-3 py-2 text-right">First-year comm.</th><th class="px-3 py-2 text-right">Renewal comm.</th><th class="px-3 py-2 text-right">Total comm.</th><th class="px-3 py-2 text-right">Comm. %</th><th class="px-3 py-2 text-right">Bonus</th><th class="px-3 py-2 text-right">Comm. + bonus</th><th class="px-3 py-2 text-right">Incl. bonus %</th><th class="px-3 py-2 text-right">Not paid</th>@unless($active)<th class="px-3 py-2 text-right">TDS (bills)</th>@endunless</tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($byFy as $y)
                    <tr>
                        <td class="px-3 py-2 font-semibold"><a class="hover:underline" href="{{ route('lic.index', array_merge($active, ['fy' => $y['fy']])) }}">{{ $y['fy'] }}</a></td>
                        <td class="px-3 py-2 text-right">{{ $y['paid'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($y['premium']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($y['fy_commission'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($y['renewal_commission'], 2) }}</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ $inr($y['commission'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $pct($y['pct']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $y['bonus'] ? $inr($y['bonus'], 2) : '–' }}</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ $inr($y['total'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $pct($y['pct_total']) }}</td>
                        <td class="px-3 py-2 text-right {{ $y['not_paid'] ? 'text-rose-700 font-bold' : '' }}">{{ $y['not_paid'] }}</td>
                        @unless($active)
                        <td class="px-3 py-2 text-right">{{ $inr($billFy[$y['fy']]['tds'] ?? null) }}</td>
                        @endunless
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @unless($active)<p class="px-4 pb-3 text-xs text-slate-500">The TDS column is by the financial year of the bill month; the others by the due date of the instalment.</p>@endunless
    </section>

    {{-- every instalment --}}
    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-4 py-3 text-base font-bold text-slate-900">Every instalment <span class="text-sm font-normal text-slate-500">· {{ $rows->count() }} shown</span></h2>
        <div class="max-h-[640px] overflow-auto">
            @include('lic._instalments', ['list' => $rows, 'showHolder' => true])
        </div>
    </section>
    @endif
</div>
@endsection
