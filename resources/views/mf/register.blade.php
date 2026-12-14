@extends('layouts.app')

@section('header', 'Mutual Funds')

@php $inr = fn ($v, $d = 0) => $v === null ? '' : \App\Services\Lic\LicReminders::inr((float) $v, $d); @endphp

@section('content')
<div class="mx-auto max-w-[96rem] space-y-5">
    @include('mf._tabs')

    <form method="GET" class="flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-4 text-sm">
        <label class="text-xs font-semibold text-slate-500">Client<select name="client" class="mt-1 block max-w-[14rem] rounded-lg border-slate-300 text-sm"><option value="">All</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected(($f['client'] ?? '') == $c->id)>{{ $c->displayName() }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-slate-500">Scheme<select name="scheme" class="mt-1 block max-w-[18rem] rounded-lg border-slate-300 text-sm"><option value="">All</option>@foreach($schemes as $s)<option value="{{ $s }}" @selected(($f['scheme'] ?? '') === $s)>{{ $s }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-slate-500">Folio<input name="folio" value="{{ $f['folio'] ?? '' }}" class="mt-1 block w-32 rounded-lg border-slate-300 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">FY<select name="fy" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All</option>@foreach($years->reverse() as $y)<option value="{{ $y }}" @selected(($f['fy'] ?? '') === $y)>{{ $y }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-slate-500">Bill month<input type="month" name="month" value="{{ $f['month'] ?? '' }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label>
        <label class="text-xs font-semibold text-slate-500">Pay type<select name="pay_type" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All</option>@foreach(['Normal', 'B30'] as $p)<option @selected(($f['pay_type'] ?? '') === $p)>{{ $p }}</option>@endforeach</select></label>
        <button class="rounded-lg bg-slate-900 px-4 py-2 font-semibold text-white">Show</button>
        <a href="{{ route('mf.register') }}" class="px-2 py-2 text-slate-500 hover:underline">Clear</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="ml-auto rounded-lg border border-slate-300 px-3 py-2 font-semibold text-slate-700 hover:border-slate-400">⤓ CSV of these lines</a>
        <p class="w-full text-xs text-slate-500">{{ number_format($totals->n ?? 0) }} lines · commission ₹{{ $inr($totals->comm ?? 0, 2) }} · average assets ₹{{ $inr($totals->aum ?? 0) }}. B30 = extra trail for investors from beyond the top 30 cities.</p>
    </form>

    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="w-full text-sm tabular-nums">
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-3 py-2">Bill</th><th class="px-3 py-2">Client</th><th class="px-3 py-2">Scheme</th><th class="px-3 py-2">Folio</th><th class="px-3 py-2">Type</th>
                <th class="px-3 py-2">Purchase</th><th class="px-3 py-2 text-right">Amount</th><th class="px-3 py-2">Period</th><th class="px-3 py-2 text-right">Avg assets</th>
                <th class="px-3 py-2 text-right">Rate %</th><th class="px-3 py-2 text-right">Brokerage</th><th class="px-3 py-2">Pay</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($lines as $l)
                <tr>
                    <td class="whitespace-nowrap px-3 py-1.5">{{ $l->pay_month->format('M Y') }}</td>
                    <td class="px-3 py-1.5">@if($l->mf_client_id)<a class="text-blue-700 hover:underline" href="{{ route('mf.clients.show', $l->mf_client_id) }}">{{ $l->client_name }}</a>@else{{ $l->client_name }}@endif</td>
                    <td class="px-3 py-1.5">{{ $l->scheme }}</td>
                    <td class="whitespace-nowrap px-3 py-1.5">{{ $l->folio }}</td>
                    <td class="px-3 py-1.5">{{ $l->tran_type }}</td>
                    <td class="whitespace-nowrap px-3 py-1.5">{{ $l->tran_date?->format('d-m-Y') }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($l->tran_amount) }}</td>
                    <td class="whitespace-nowrap px-3 py-1.5 text-xs">{{ $l->date_from?->format('d M') }} – {{ $l->date_to?->format('d M y') }} ({{ $l->days }}d)</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($l->avg_assets) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ number_format($l->rate, 2) }}</td>
                    <td class="px-3 py-1.5 text-right font-semibold">{{ $inr($l->brokerage, 2) }}</td>
                    <td class="px-3 py-1.5 text-xs">{{ $l->pay_type }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="px-3 py-6 text-center text-slate-500">No trail lines match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    {{ $lines->links() }}
</div>
@endsection
