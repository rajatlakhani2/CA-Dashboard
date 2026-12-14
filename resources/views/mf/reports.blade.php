@extends('layouts.app')

@section('header', 'Mutual Funds')

@php
    $inr = fn ($v, $d = 0) => ($v === null || (float) $v == 0.0) ? '' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $q = fn (array $o) => route('mf.reports', array_merge(['view' => $view, 'fy' => $fy], $o));
@endphp

@section('content')
<div class="mx-auto max-w-[96rem] space-y-5">
    @include('mf._tabs')

    <section class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-sm font-semibold">
            @foreach(['year' => 'Year-wise', 'month' => 'Month-wise'] as $k => $label)
                <a href="{{ $q(['view' => $k]) }}" class="rounded-md px-3 py-1.5 {{ $view === $k ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-white' }}">{{ $label }}</a>
            @endforeach
        </div>
        @if($view === 'month')
        <form method="GET"><input type="hidden" name="view" value="month">
            <label class="text-xs font-semibold text-slate-500">Financial year
                <select name="fy" class="mt-1 block rounded-lg border-slate-300 text-sm" onchange="this.form.submit()">
                    @foreach(array_reverse($years) as $y)<option value="{{ $y }}" @selected($y === $fy)>{{ $y }}</option>@endforeach
                </select></label>
        </form>
        @endif
        <a href="{{ $q(['export' => 'xlsx']) }}" class="ml-auto rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:border-slate-400">⤓ Excel</a>
        <p class="w-full text-xs text-slate-500">Trail commission by bill month (Prudent pays each month's trail in the next month's bill). Clawbacks shown in red under the month they were deducted. Click a client for scheme-wise detail.</p>
    </section>

    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-xs text-slate-500"><tr>
                <th class="sticky left-0 bg-slate-50 px-3 py-2 text-left">Client</th>
                @foreach($grid['cols'] as $label)<th class="px-3 py-2 text-right">{{ $label }}</th>@endforeach
                <th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2 text-right">Clawback</th><th class="px-3 py-2 text-right">AUM (latest)</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($grid['clients'] as $c)
                <tr>
                    <td class="sticky left-0 whitespace-nowrap bg-white px-3 py-2"><a class="font-semibold text-blue-700 hover:underline" href="{{ route('mf.clients.show', $c['id']) }}">{{ $c['name'] }}</a></td>
                    @foreach(array_keys($grid['cols']) as $k)
                        <td class="px-3 py-2 text-right">{{ $inr($c['cells'][$k]['comm'] ?? null, 2) }}@if(! empty($c['cells'][$k]['claw']))<div class="text-xs text-rose-700">−{{ $inr($c['cells'][$k]['claw'], 2) }}</div>@endif</td>
                    @endforeach
                    <td class="px-3 py-2 text-right font-bold">{{ $inr($c['total'], 2) }}</td>
                    <td class="px-3 py-2 text-right text-rose-700">{{ $c['claw'] ? '−'.$inr($c['claw'], 2) : '' }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($c['aum']) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($grid['cols']) + 4 }}" class="px-3 py-6 text-center text-slate-500">No commission in this period.</td></tr>
            @endforelse
            </tbody>
            <tfoot class="border-t-2 border-slate-300 bg-slate-50 font-bold"><tr>
                <td class="sticky left-0 bg-slate-50 px-3 py-2">Total</td>
                @foreach(array_keys($grid['cols']) as $k)<td class="px-3 py-2 text-right">{{ $inr($grid['totals'][$k]['comm'] ?? null, 2) }}@if(! empty($grid['totals'][$k]['claw']))<div class="text-xs text-rose-700">−{{ $inr($grid['totals'][$k]['claw'], 2) }}</div>@endif</td>@endforeach
                <td class="px-3 py-2 text-right">{{ $inr($grid['grand'], 2) }}</td><td class="px-3 py-2 text-right text-rose-700">{{ $grid['grand_claw'] ? '−'.$inr($grid['grand_claw'], 2) : '' }}</td><td class="px-3 py-2 text-right">{{ $inr($grid['grand_aum']) }}</td>
            </tr></tfoot>
        </table>
    </section>
</div>
@endsection
