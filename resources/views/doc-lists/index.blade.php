@extends('layouts.app')

@section('header', 'Checklists & notes')

@section('content')
<div class="mx-auto max-w-6xl space-y-4" x-data="{ q: '', cat: '' }">
    <div class="flex flex-wrap items-center gap-2">
        <p class="mr-auto text-sm text-slate-600">Standard document lists and firm notes. Send a list to a client on WhatsApp and tick what they give.</p>
        @if($canEdit)
        <a href="{{ route('doc-lists.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">+ New list or note</a>
        @endif
    </div>
    <div class="ib-card ib-card--pad">
        <div class="flex flex-wrap items-center gap-2">
            <label class="ib-search" style="flex: 1 1 240px">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" x-model="q" placeholder="Search lists and notes…" aria-label="Search">
            </label>
            <div class="ib-tabs" style="padding: 0; border: 0">
                <button type="button" class="ib-tab" :class="cat === '' && 'is-on'" @click="cat = ''">All</button>
                @foreach($lists->pluck('category')->unique() as $c)
                <button type="button" class="ib-tab" :class="cat === @js($c) && 'is-on'" @click="cat = @js($c)">{{ $c }}</button>
                @endforeach
            </div>
        </div>
        <div class="dl-grid mt-4">
            @foreach($lists as $l)
            @php $hay = mb_strtolower($l->title.' '.$l->category.' '.collect($l->items)->pluck('en')->implode(' ').' '.$l->notes); @endphp
            <a href="{{ route('doc-lists.show', $l) }}" class="dl-card" x-show="(cat === '' || cat === @js($l->category)) && (q === '' || @js($hay).includes(q.toLowerCase()))">
                <span class="dl-card__cat">{{ $l->category }}</span>
                <span class="dl-card__title">{{ $l->title }}</span>
                <span class="dl-card__meta">
                    @if(count($l->items ?? []))
                        {{ count($l->items) }} documents
                    @else
                        Note
                    @endif
                    @if($l->open_count) · <b>{{ $l->open_count }} client{{ $l->open_count === 1 ? '' : 's' }} pending</b>@endif
                </span>
            </a>
            @endforeach
        </div>
    </div>
</div>
@endsection
