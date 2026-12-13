@extends('layouts.app')

@section('header', 'LIC Agency')

@php
    $inr = fn ($v, $d = 0) => ($v === null || (float) $v == 0.0) ? '' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $q = fn (array $over) => route('lic.reports', array_filter(array_merge(['view' => $view, 'fy' => $fy, 'holder' => $holder], $over), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
<div class="mx-auto max-w-[96rem] space-y-5" x-data="{ open: false }">
    @include('lic._tabs')

    <section class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-sm font-semibold" role="group" aria-label="Report">
            @foreach(['year' => 'Year-wise', 'month' => 'Month-wise', 'register' => 'Detailed register'] as $k => $label)
                <a href="{{ $q(['view' => $k]) }}" class="rounded-md px-3 py-1.5 {{ $view === $k ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-white' }}">{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            @if($view === 'month')
            <label class="text-xs font-semibold text-slate-500">Financial year
                <select name="fy" class="mt-1 block rounded-lg border-slate-300 text-sm" onchange="this.form.submit()">
                    @foreach(array_reverse($years) as $y)<option value="{{ $y }}" @selected($y === $fy)>{{ $y }}</option>@endforeach
                </select>
            </label>
            @endif
            <label class="text-xs font-semibold text-slate-500">Policyholder
                <select name="holder" class="mt-1 block rounded-lg border-slate-300 text-sm" onchange="this.form.submit()">
                    <option value="">All</option>
                    @foreach($holders as $h)<option value="{{ $h->id }}" @selected((string) $holder === (string) $h->id)>{{ $h->displayName() }}</option>@endforeach
                </select>
            </label>
        </form>
        @if($view !== 'register')
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" x-model="open" class="rounded border-slate-300"> Show policies</label>
        @endif
        <a href="{{ $q(['export' => 'xlsx']) }}" class="ml-auto rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:border-slate-400">⤓ Excel</a>
        <p class="w-full text-xs text-slate-500">
            @if($view === 'register')
                Every instalment that has fallen due. Bonus expected = 40% of first-year commission on bonus plans (none on Bima Jyoti and other non-participating plans).
            @else
                Counted in the month / year the premium was paid (the date LIC adjusted it). Each cell: premium paid, commission, bonus.
            @endif
        </p>
    </section>

    @if($view === 'register')
    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-left text-xs text-slate-500">
                <tr>
                    <th class="px-3 py-2">Policyholder</th><th class="px-3 py-2">Policy</th><th class="px-3 py-2 text-right">Inst.</th><th class="px-3 py-2 text-right">Policy yr</th>
                    <th class="px-3 py-2">Due</th><th class="px-3 py-2">Paid on</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Premium</th>
                    <th class="px-3 py-2 text-right">Commission</th><th class="px-3 py-2 text-right">Comm. %</th><th class="px-3 py-2 text-right">Bonus expected</th>
                    <th class="px-3 py-2 text-right">Bonus received</th><th class="px-3 py-2 text-right">Difference</th><th class="px-3 py-2">Bill</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($data as $r)
                <tr class="{{ ($r['bonus_diff'] ?? 0) < -1 ? 'bg-rose-50/60' : '' }}">
                    <td class="px-3 py-2">@if($r['holder_id'])<a class="text-blue-700 hover:underline" href="{{ route('lic.holders.show', $r['holder_id']) }}">{{ \App\Services\Lic\LicPolicyholderName::readable($r['holder']) }}</a>@endif</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r['policy_no'] }} <span class="text-xs text-slate-500">{{ $r['plan_name'] }}</span></td>
                    <td class="px-3 py-2 text-right">{{ $r['inst'] ?? '–' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['policy_year'] }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r['due']->format('d-m-Y') }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r['paid_on']?->format('d-m-Y') }}</td>
                    <td class="px-3 py-2">@include('lic._status', ['r' => $r])</td>
                    <td class="px-3 py-2 text-right">{{ $inr($r['premium']) }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($r['commission'], 2) }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['pct'] !== null ? number_format($r['pct'], 2).'%' : '' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['bonus_expected'] === null ? '' : ($r['bonus_expected'] ? $inr($r['bonus_expected'], 2) : '0') }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['status'] === 'Paid' ? ($r['bonus'] ? $inr($r['bonus'], 2) : '0') : '' }}</td>
                    <td class="px-3 py-2 text-right font-semibold {{ ($r['bonus_diff'] ?? 0) < -1 ? 'text-rose-700' : 'text-slate-400' }}">{{ $r['bonus_diff'] === null ? '' : (abs($r['bonus_diff']) < 0.01 ? '✓' : $inr($r['bonus_diff'], 2)) }}</td>
                    <td class="whitespace-nowrap px-3 py-2 text-xs text-slate-500">{{ $r['bill'] }}</td>
                </tr>
            @empty
                <tr><td colspan="14" class="px-3 py-6 text-center text-slate-500">No instalments.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    @else
    @php
        $cols = $view === 'month' ? collect($data['months'])->pluck('label', 'key')->all() : array_combine($data['years'], $data['years']);
        $key = $view === 'month' ? 'months' : 'years';
        $cell = function ($c) use ($inr) {
            if (! $c || ! $c['count']) return '<span class="text-slate-300">–</span>';
            return '<div class="font-semibold text-slate-900">'.$inr($c['premium']).'</div>'
                .'<div class="text-xs text-emerald-700">'.$inr($c['commission'], 0).'</div>'
                .($c['bonus'] ? '<div class="text-xs text-violet-700">+'.$inr($c['bonus'], 0).'</div>' : '');
        };
    @endphp
    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-xs text-slate-500">
                <tr>
                    <th class="sticky left-0 bg-slate-50 px-3 py-2 text-left">Policyholder {{ $view === 'month' ? '· '.$data['fy'] : '' }}</th>
                    @foreach($cols as $label)<th class="px-3 py-2 text-right">{{ $label }}</th>@endforeach
                    <th class="px-3 py-2 text-right">Total</th>
                    <th class="px-3 py-2 text-right">Comm. + bonus</th>
                </tr>
                <tr class="text-[11px] font-normal">
                    <th class="sticky left-0 bg-slate-50 px-3 pb-2 text-left font-normal">each cell: <b class="text-slate-700">premium</b> · <span class="text-emerald-700">commission</span> · <span class="text-violet-700">+bonus</span></th>
                    <th colspan="{{ count($cols) + 2 }}"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($data['clients'] as $c)
                <tr class="align-top">
                    <td class="sticky left-0 bg-white px-3 py-2 font-semibold">@if($c['holder_id'])<a class="text-blue-700 hover:underline" href="{{ route('lic.holders.show', $c['holder_id']) }}">{{ $c['holder'] }}</a>@else{{ $c['holder'] }}@endif
                        <div class="text-xs font-normal text-slate-500">{{ count($c['policies']) }} {{ count($c['policies']) === 1 ? 'policy' : 'policies' }}</div></td>
                    @foreach(array_keys($cols) as $k)<td class="px-3 py-2 text-right">{!! $cell($c[$key][$k]) !!}</td>@endforeach
                    <td class="px-3 py-2 text-right">{!! $cell($c['total']) !!}</td>
                    <td class="px-3 py-2 text-right font-bold text-slate-900">{{ $inr($c['total']['commission'] + $c['total']['bonus'], 2) }}</td>
                </tr>
                @foreach($c['policies'] as $p)
                <tr class="align-top bg-slate-50/60 text-xs" x-show="open" x-cloak>
                    <td class="sticky left-0 bg-slate-50 px-3 py-2 pl-7 text-slate-600">└ {{ $p['policy_no'] }} · {{ $p['plan'] }}</td>
                    @foreach(array_keys($cols) as $k)<td class="px-3 py-2 text-right">{!! $cell($p[$key][$k]) !!}</td>@endforeach
                    <td class="px-3 py-2 text-right">{!! $cell($p['total']) !!}</td>
                    <td class="px-3 py-2 text-right font-semibold">{{ $inr($p['total']['commission'] + $p['total']['bonus'], 2) }}</td>
                </tr>
                @endforeach
            @empty
                <tr><td colspan="{{ count($cols) + 3 }}" class="px-3 py-6 text-center text-slate-500">No premiums paid in this period.</td></tr>
            @endforelse
            </tbody>
            <tfoot class="border-t-2 border-slate-300 bg-slate-50 font-bold">
                <tr class="align-top">
                    <td class="sticky left-0 bg-slate-50 px-3 py-2">Total</td>
                    @foreach(array_keys($cols) as $k)<td class="px-3 py-2 text-right">{!! $cell($data['totals'][$k]) !!}</td>@endforeach
                    <td class="px-3 py-2 text-right">{!! $cell($data['grand']) !!}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($data['grand']['commission'] + $data['grand']['bonus'], 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>
    @endif
</div>
@endsection
