@extends('layouts.app')

@section('header', 'Mutual Funds')

@php $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d); @endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('mf._tabs')

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-4">
            <h2 class="text-base font-bold text-slate-900">Upload Prudent commission</h2>
            <p class="mt-1 text-sm text-slate-600">Either file works – bills already saved are skipped:</p>
            <ul class="mt-1 list-disc pl-5 text-sm text-slate-600">
                <li>the full-history file <b>prudent-commission-….csv.gz</b> (or .csv), or</li>
                <li>one month: Prudent Partner Desk → Brokerage Report → <b>Commission Deal Slip</b> → Report Mode “Transaction Wise” → Show Report → on the bill, Export → <b>CSV</b>.</li>
            </ul>
            <form method="POST" action="{{ route('mf.upload') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-center gap-2" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <input type="file" name="files[]" multiple required accept=".csv,.gz,.txt" class="text-sm">
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy" x-text="busy ? 'Reading… (large files take a minute)' : 'Upload'">Upload</button>
            </form>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4">
            <h2 class="text-base font-bold text-slate-900">One-click monthly update <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800">beta</span></h2>
            <p class="mt-1 text-sm text-slate-600">A bookmark that, while you are logged in to the Prudent Partner Desk, sends every new bill straight here – no downloading or uploading.</p>
            @if($token)
                <div class="mt-3 space-y-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">
                    <p><b>1.</b> Drag this button to your Chrome bookmarks bar (show it with Ctrl+Shift+B):</p>
                    @include('mf._bookmarklet', ['token' => $token])
                    <p><b>2.</b> Each month: log in to Prudent, click the bookmark. It opens Commission Deal Slip if needed; click it again there.</p>
                    <p class="text-xs">This button contains a private key for your firm – shown only now. Don't share it. You can switch it off below.</p>
                </div>
            @else
                <form method="POST" action="{{ route('mf.sync-token') }}" class="mt-3">@csrf
                    <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">{{ $hasToken ? 'Create a new sync bookmark' : 'Create sync bookmark' }}</button>
                    @if($hasToken)<span class="ml-2 text-xs text-slate-500">A bookmark is active (key ending …{{ $hint }}). Creating a new one stops the old one.</span>@endif
                </form>
            @endif
            @if($hasToken)
                <form method="POST" action="{{ route('mf.sync-token') }}" class="mt-2">@csrf<input type="hidden" name="action" value="revoke">
                    <button class="text-xs font-semibold text-rose-700 hover:underline">Switch off the sync bookmark</button></form>
            @endif
        </section>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Bills saved ({{ $bills->count() }})</h2>
        <div class="max-h-[36rem] overflow-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="sticky top-0 bg-slate-50 text-xs text-slate-500"><tr>
                <th class="px-3 py-2 text-left">Bill month</th><th class="px-3 py-2 text-left">Bill id</th><th class="px-3 py-2 text-left">Trail period</th><th class="px-3 py-2 text-right">Lines</th>
                <th class="px-3 py-2 text-right">Trail</th><th class="px-3 py-2 text-right">Clawback</th><th class="px-3 py-2 text-right">Bill amount</th><th class="px-3 py-2 text-left">Bank / cheque</th><th class="px-3 py-2"></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($bills as $b)
                <tr>
                    <td class="px-3 py-1.5 font-semibold"><a class="text-blue-700 hover:underline" href="{{ route('mf.register', ['month' => $b->pay_month->format('Y-m')]) }}">{{ $b->label() }}</a></td>
                    <td class="px-3 py-1.5 text-xs text-slate-500">{{ $b->bill_ref }}</td>
                    <td class="px-3 py-1.5 text-xs">{{ $b->period_from?->format('d M y') }} – {{ $b->period_to?->format('d M y') }}</td>
                    <td class="px-3 py-1.5 text-right">{{ number_format($b->line_count) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($b->trail_total, 2) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $b->clawback_total ? '−'.$inr($b->clawback_total, 2) : '' }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $inr($b->amount, 2) }}</td>
                    <td class="px-3 py-1.5 text-xs">{{ $b->bank_name }} {{ $b->cheque_no }}</td>
                    <td class="px-3 py-1.5 text-right"><form method="POST" action="{{ route('mf.bills.destroy', $b) }}" onsubmit="return confirm('Remove bill {{ $b->label() }} and its lines?')">@csrf @method('DELETE')<button class="text-xs text-slate-400 hover:text-rose-700">Remove</button></form></td>
                </tr>
            @empty
                <tr><td colspan="9" class="px-3 py-6 text-center text-slate-500">No bills yet – upload above.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>
</div>
@endsection
