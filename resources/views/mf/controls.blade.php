@extends('layouts.app')

@section('header', 'Mutual Funds')

@php
    $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $badge = fn ($n, $ok = '✓ All fine') => $n ? '<span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-bold text-rose-800">'.$n.' to check</span>' : '<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800">'.$ok.'</span>';
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('mf._tabs')

    <section class="grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach([['#c-missing', 'Months with no bill', $counts['missing']], ['#c-bills', 'Bill ≠ its trail lines', $counts['bills']],
                  ['#c-stopped', 'Trail stopped (last 3 months)', $counts['stopped']], ['#c-rates', 'Rate cuts (last 12 months)', $counts['rates']],
                  ['#c-claw', 'Clawbacks', $counts['claws']]] as [$href, $t, $n])
        <a href="{{ $href }}" class="rounded-2xl border bg-white p-4 hover:border-slate-400 {{ $n ? 'border-rose-200' : 'border-slate-200' }}">
            <p class="text-xs font-semibold text-slate-500">{{ $t }}</p>
            <p class="mt-1 text-2xl font-bold {{ $n ? 'text-rose-700' : 'text-emerald-700' }}">{{ $n ?: '✓' }}</p>
        </a>
        @endforeach
    </section>

    <section id="c-missing" class="rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-center gap-2"><h2 class="text-base font-bold text-slate-900">1. Months with no commission bill</h2> {!! $badge($counts['missing']) !!}</div>
        <p class="mt-1 text-xs text-slate-500">Prudent pays each month's trail in the next month. A missing month usually means two months were paid together (look for a bigger bill next to it) or a payment is pending – check the Prudent ledger.</p>
        @if($missing)<div class="mt-3 flex flex-wrap gap-2">@foreach($missing as $m)<span class="rounded-full bg-rose-100 px-3 py-1 text-sm font-semibold text-rose-800">{{ $m->format('M Y') }}</span>@endforeach</div>@endif
    </section>

    <section id="c-bills" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">2. Bill amount v. its trail lines</h2> {!! $badge($counts['bills']) !!}
            <p class="w-full text-xs text-slate-500">Expected bill = (trail − clawback) + 18% GST. “Split” = two bills next to each other that together match.</p>
        </div>
        <div class="max-h-[28rem] overflow-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Bill month</th><th class="px-3 py-2 text-left">Bill id</th><th class="px-3 py-2 text-right">Trail</th><th class="px-3 py-2 text-right">Clawback</th><th class="px-3 py-2 text-right">Expected (+GST)</th><th class="px-3 py-2 text-right">Bill paid</th><th class="px-3 py-2 text-left">Result</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($bills->sortByDesc(fn ($b) => $b['status'] === 'flag')->values() as $b)
                <tr class="{{ $b['status'] === 'flag' ? 'bg-rose-50/60' : '' }}">
                    <td class="px-3 py-1.5">{{ $b['bill']->label() }}</td><td class="px-3 py-1.5 text-xs text-slate-500">{{ $b['bill']->bill_ref }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($b['bill']->trail_total, 2) }}</td><td class="px-3 py-1.5 text-right">{{ $b['bill']->clawback_total ? '−'.$inr($b['bill']->clawback_total, 2) : '' }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($b['expected'], 2) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($b['bill']->amount, 2) }}</td>
                    <td class="px-3 py-1.5 text-xs font-semibold">
                        @switch($b['status'])
                            @case('gst')<span class="text-emerald-700">✓ matches (incl. GST)</span>@break
                            @case('nogst')<span class="text-emerald-700">✓ matches (no GST)</span>@break
                            @case('split')<span class="text-amber-700">✓ paid together with {{ $b['pair'] }}</span>@break
                            @case('unknown')<span class="text-slate-500">bill amount not in the upload</span>@break
                            @default<span class="text-rose-700">differs by ₹{{ $inr($b['diff'], 2) }}</span>
                        @endswitch
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>

    <section id="c-stopped" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">3. Holdings whose trail stopped</h2> {!! $badge($counts['stopped']) !!}
            <p class="w-full text-xs text-slate-500">Folio + scheme that earned trail and then disappeared from the bills (last 24 months). Either redeemed / switched, or moved to another distributor (change of broker) – worth a call to the client.</p>
        </div>
        <div class="max-h-[28rem] overflow-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Client</th><th class="px-3 py-2 text-left">Scheme</th><th class="px-3 py-2 text-left">Folio</th><th class="px-3 py-2 text-left">Last bill with trail</th><th class="px-3 py-2 text-right">AUM then</th><th class="px-3 py-2 text-right">Monthly trail lost</th><th class="px-3 py-2 text-left">Note</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($stopped as $s)
                <tr class="{{ $s['months_gone'] <= 3 ? 'bg-rose-50/50' : '' }}">
                    <td class="px-3 py-1.5"><a class="text-blue-700 hover:underline" href="{{ route('mf.clients.show', $s['client_id']) }}">{{ $s['client'] }}</a></td>
                    <td class="px-3 py-1.5">{{ $s['scheme'] }}</td><td class="px-3 py-1.5">{{ $s['folio'] }}</td><td class="px-3 py-1.5">{{ $s['last_month']->format('M Y') }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($s['aum']) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($s['comm'], 2) }}</td>
                    <td class="px-3 py-1.5 text-xs">{{ $s['redeemed'] ? 'Clawback seen – redeemed early' : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-3 py-6 text-center text-slate-500">No holding stopped paying trail.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <section id="c-rates" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">4. Trail rate cuts by scheme</h2> {!! $badge($counts['rates']) !!}
            <p class="w-full text-xs text-slate-500">The regular trail rate on a scheme fell from one month to the next (AMC or Prudent rate change). Impact = AUM × cut, per year.</p>
        </div>
        <div class="max-h-[24rem] overflow-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Bill month</th><th class="px-3 py-2 text-left">Scheme</th><th class="px-3 py-2 text-right">Rate before</th><th class="px-3 py-2 text-right">Rate now</th><th class="px-3 py-2 text-right">AUM</th><th class="px-3 py-2 text-right">Lost a year</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($rates as $r)
                <tr><td class="px-3 py-1.5">{{ $r['month']->format('M Y') }}</td><td class="px-3 py-1.5">{{ $r['scheme'] }}</td><td class="px-3 py-1.5 text-right">{{ number_format($r['from'], 2) }}%</td>
                    <td class="px-3 py-1.5 text-right font-semibold text-rose-700">{{ number_format($r['to'], 2) }}%</td><td class="px-3 py-1.5 text-right">{{ $inr($r['aum']) }}</td><td class="px-3 py-1.5 text-right">{{ $inr($r['impact'], 0) }}</td></tr>
            @empty
                <tr><td colspan="6" class="px-3 py-6 text-center text-slate-500">No rate cuts.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <section id="c-claw" class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">5. Clawbacks (commission recovered on early redemption)</h2>
            <span class="text-sm font-semibold text-rose-700">−₹{{ $inr($claws->sum('amount'), 2) }}</span>
        </div>
        <div class="max-h-[24rem] overflow-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2 text-left">Bill</th><th class="px-3 py-2 text-left">Client</th><th class="px-3 py-2 text-left">Scheme</th><th class="px-3 py-2 text-left">Bought</th><th class="px-3 py-2 text-left">Redeemed</th><th class="px-3 py-2 text-right">Units</th><th class="px-3 py-2 text-right">Clawback</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($claws as $c)
                <tr><td class="px-3 py-1.5">{{ $c->pay_month->format('M Y') }}</td><td class="px-3 py-1.5">{{ $c->client_name }}</td><td class="px-3 py-1.5">{{ $c->scheme }}</td>
                    <td class="px-3 py-1.5">{{ $c->tran_date?->format('d-m-Y') }}</td><td class="px-3 py-1.5">{{ $c->redeemed_on?->format('d-m-Y') }}</td><td class="px-3 py-1.5 text-right">{{ $c->units }}</td><td class="px-3 py-1.5 text-right text-rose-700">−{{ $inr($c->amount, 2) }}</td></tr>
            @empty
                <tr><td colspan="7" class="px-3 py-6 text-center text-slate-500">No clawbacks.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    @if($zero->isNotEmpty())
    <section class="rounded-2xl border border-slate-200 bg-white p-4">
        <h2 class="text-base font-bold text-slate-900">Holdings with 0% trail in the latest bill</h2>
        <ul class="mt-2 list-disc pl-5 text-sm text-slate-700">@foreach($zero as $z)<li>{{ $z->client_name }} · {{ $z->scheme }} · folio {{ $z->folio }} · AUM ₹{{ $inr($z->aum) }}</li>@endforeach</ul>
    </section>
    @endif
</div>
@endsection
