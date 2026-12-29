@extends('layouts.app')

@section('header')
<div class="flex w-full items-center justify-between gap-2">
    <span>Quotations</span>
    <a href="{{ route('quotations.create') }}" class="cd-btn-primary">+ New quotation</a>
</div>
@endsection

@php
    $stCls = ['draft' => 'bg-slate-100 text-slate-700', 'sent' => 'bg-blue-100 text-blue-800', 'accepted' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800'];
    $firm = \App\Support\QuotationCatalog::firm();
@endphp

@section('content')
<div class="mx-auto max-w-6xl space-y-4">
    <div class="ho ho--flat"><div class="ho-tiles">
        <a href="{{ route('quotations.index', ['status' => 'draft']) }}" class="ho-tile ho-tile--week"><span class="ho-tile__num">{{ $summary['draft']['count'] }}</span><span class="ho-tile__label">Draft</span></a>
        <a href="{{ route('quotations.index', ['status' => 'sent']) }}" class="ho-tile ho-tile--today {{ $summary['sent']['count'] ? '' : 'is-zero' }}"><span class="ho-tile__num">{{ $summary['sent']['count'] }}</span><span class="ho-tile__label">Sent, awaiting reply · ₹{{ \App\Support\IndianNumber::format($summary['sent']['amount']) }}</span></a>
        <a href="{{ route('quotations.index', ['status' => 'accepted']) }}" class="ho-tile ho-tile--done"><span class="ho-tile__num">{{ $summary['accepted']['count'] }}</span><span class="ho-tile__label">Accepted · ₹{{ \App\Support\IndianNumber::format($summary['accepted']['amount']) }}</span></a>
        <a href="{{ route('quotations.index', ['status' => 'rejected']) }}" class="ho-tile ho-tile--overdue is-zero"><span class="ho-tile__num">{{ $summary['rejected']['count'] }}</span><span class="ho-tile__label">Not accepted</span></a>
    </div></div>

    <form method="GET" class="flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search client or quotation no." class="qf-input min-w-0 flex-1">
        @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <button class="cd-btn-ghost">Search</button>
        @if($q || $status)<a href="{{ route('quotations.index') }}" class="cd-btn-ghost">Clear</a>@endif
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        @if($quotations->isEmpty())
            <div class="p-10 text-center">
                <p class="text-base font-bold text-slate-900">{{ $q || $status ? 'No quotations match.' : 'No quotations yet.' }}</p>
                <p class="mt-1 text-sm text-slate-500">Pick a client, tick the services and enter the fees. You get a PDF in your firm's format.</p>
                <a href="{{ route('quotations.create') }}" class="cd-btn-primary mt-4">+ New quotation</a>
            </div>
        @else
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-left">
                <th class="px-4 py-2">Quotation</th><th class="px-4 py-2">Client</th><th class="px-4 py-2">Services</th>
                <th class="px-4 py-2 text-right">Total (₹)</th><th class="px-4 py-2">Status</th><th class="px-4 py-2"></th>
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($quotations as $qt)
                <tr>
                    <td class="px-4 py-2.5"><a href="{{ route('quotations.show', $qt) }}" class="font-semibold text-indigo-700 hover:underline">{{ $qt->quotation_number }}</a>
                        <div class="text-xs text-slate-500">{{ $qt->quote_date->format('d M Y') }}</div></td>
                    <td class="px-4 py-2.5">{{ $qt->client_name }}</td>
                    <td class="px-4 py-2.5 text-slate-600">{{ \Illuminate\Support\Str::limit(collect($qt->items)->pluck('service')->implode(', '), 70) }}</td>
                    <td class="px-4 py-2.5 text-right font-semibold tabular-nums">{{ \App\Support\IndianNumber::format($qt->total_amount) }}</td>
                    <td class="px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $stCls[$qt->status] ?? '' }}">{{ \App\Models\Quotation::STATUSES[$qt->status] ?? $qt->status }}</span></td>
                    <td class="px-4 py-2.5 text-right whitespace-nowrap">
                        <div class="inline-flex gap-1.5">
                            <a href="{{ route('quotations.show', $qt) }}" class="qt-act qt-act--view" title="View quotation">👁 View</a>
                            <a href="{{ route('quotations.pdf', ['quotation' => $qt, 'inline' => 1]) }}" target="_blank" rel="noopener" class="qt-act" title="Open the PDF in a new tab">View PDF</a>
                            <a href="{{ route('quotations.pdf', $qt) }}" class="qt-act" title="Download PDF">⬇</a>
                            <a href="{{ route('quotations.edit', $qt) }}" class="qt-act" title="Edit">Edit</a>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="p-3">{{ $quotations->links() }}</div>
        @endif
    </section>

    <details class="rounded-2xl border border-slate-200 bg-white p-4">
        <summary class="cursor-pointer text-sm font-bold text-slate-800">Letterhead and default terms</summary>
        <form method="POST" action="{{ route('quotations.settings') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
            @csrf
            @foreach([
                'quotation_firm_name' => ['Firm name', $firm['name']], 'quotation_tagline' => ['Line under the name', $firm['tagline']],
                'quotation_email' => ['Email', $firm['email']], 'quotation_phone' => ['Phone', $firm['phone']],
                'quotation_frn' => ['Firm Registration No.', $firm['frn']], 'quotation_membership_no' => ['Membership No.', $firm['membership']],
                'quotation_signatory' => ['Signatory', $firm['signatory']], 'quotation_designation' => ['Designation', $firm['designation']],
            ] as $k => [$label, $val])
                <label class="qf-field"><span>{{ $label }}</span><input name="{{ $k }}" value="{{ $val }}" class="qf-input"></label>
            @endforeach
            <label class="qf-field sm:col-span-2"><span>Address (one line per row)</span><textarea name="quotation_address" rows="3" class="qf-input">{{ $firm['address'] }}</textarea></label>
            <label class="qf-field sm:col-span-2"><span>Default terms (one per line)</span><textarea name="quotation_terms" rows="6" class="qf-input text-sm">{{ $firm['terms'] }}</textarea></label>
            <div class="sm:col-span-2"><button class="cd-btn-primary">Save letterhead</button></div>
        </form>
    </details>
</div>
@endsection
