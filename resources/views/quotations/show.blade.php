@extends('layouts.app')

@section('header', 'Quotation '.$quotation->quotation_number)

@php
    $stCls = ['draft' => 'bg-slate-100 text-slate-700', 'sent' => 'bg-blue-100 text-blue-800', 'accepted' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800'];
    $waText = "Dear Sir / Madam,\n\nPlease find our quotation {$quotation->quotation_number} for professional services".($quotation->fy ? " for FY {$quotation->fy}" : '').".\nTotal professional fees: ₹".\App\Support\IndianNumber::format($quotation->total_amount)."/- plus GST as applicable.\n\nRegards,\n".$firm['name'];
@endphp

@section('content')
<div class="mx-auto max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center gap-2">
        <span class="rounded-full px-3 py-1 text-xs font-bold {{ $stCls[$quotation->status] ?? '' }}">{{ \App\Models\Quotation::STATUSES[$quotation->status] ?? $quotation->status }}</span>
        <span class="text-sm text-slate-500">{{ $quotation->client_name }} · ₹{{ \App\Support\IndianNumber::format($quotation->total_amount) }}</span>
        <div class="ml-auto flex flex-wrap gap-2">
            <a href="{{ route('quotations.pdf', $quotation) }}" class="cd-btn-primary">Download PDF</a>
            <a href="{{ route('quotations.edit', $quotation) }}" class="cd-btn-ghost">Edit</a>
            <div class="relative" x-data="{ more: false }" @click.outside="more = false" @keydown.escape.window="more = false">
                <button type="button" class="cd-btn-ghost" @click="more = !more" :aria-expanded="more">More
                    <svg class="h-4 w-4 opacity-60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></button>
                <div x-show="more" x-cloak x-transition.opacity class="cd-menu absolute right-0 z-30 mt-2 w-60">
                    <a href="{{ route('quotations.pdf', ['quotation' => $quotation, 'inline' => 1]) }}" target="_blank" class="cd-menu__item">Open PDF to print</a>
                    <a href="https://wa.me/?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener" class="cd-menu__item">Share message on WhatsApp</a>
                    <a href="{{ route('quotations.create', ['copy' => $quotation->id]) }}" class="cd-menu__item">Copy as new quotation</a>
                    @foreach(\App\Models\Quotation::STATUSES as $k => $label)
                        @if($k !== $quotation->status)
                        <form method="POST" action="{{ route('quotations.status', $quotation) }}">@csrf @method('PATCH')
                            <input type="hidden" name="status" value="{{ $k }}">
                            <button class="cd-menu__item">Mark as {{ strtolower($label) }}</button>
                        </form>
                        @endif
                    @endforeach
                    <form method="POST" action="{{ route('quotations.destroy', $quotation) }}" onsubmit="return confirm('Delete quotation {{ $quotation->quotation_number }}?')">@csrf @method('DELETE')
                        <button class="cd-menu__item cd-menu__item--danger">Delete quotation</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if($quotation->notes)
        <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900"><b>Note:</b> {{ $quotation->notes }}</p>
    @endif

    <div class="qd-sheet">
        @include('quotations._doc')
    </div>
</div>
@endsection
