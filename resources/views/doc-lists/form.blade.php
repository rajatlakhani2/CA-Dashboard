@extends('layouts.app')

@section('header', $list->exists ? 'Edit list' : 'New list or note')

@section('content')
<form method="POST" action="{{ $list->exists ? route('doc-lists.update', $list) : route('doc-lists.store') }}" class="mx-auto max-w-4xl space-y-4">
    @csrf
    @if($list->exists) @method('PUT') @endif
    @if($errors->any())<div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>@endif
    <section class="ib-card ib-card--pad space-y-4">
        <div class="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <label class="block text-sm font-semibold text-slate-800">Title
                <input name="title" value="{{ old('title', $list->title) }}" required maxlength="150" placeholder="DSC – Individual (Class 3)" class="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 px-3 font-normal">
            </label>
            <label class="block text-sm font-semibold text-slate-800">Category
                <select name="category" class="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 font-normal">
                    @foreach($categories as $c)<option value="{{ $c }}" @selected(old('category', $list->category) === $c)>{{ $c }}</option>@endforeach
                </select>
            </label>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-800">Documents – English <span class="font-normal text-slate-500">(one per line; leave empty for a note)</span>
                <textarea name="items_en" rows="10" class="mt-1 block w-full rounded-xl border border-slate-300 p-3 text-sm font-normal">{{ old('items_en', collect($list->items)->pluck('en')->implode("\n")) }}</textarea>
            </label>
            <label class="block text-sm font-semibold text-slate-800">ગુજરાતી <span class="font-normal text-slate-500">(same order, optional)</span>
                <textarea name="items_gu" rows="10" class="mt-1 block w-full rounded-xl border border-slate-300 p-3 text-sm font-normal">{{ old('items_gu', collect($list->items)->pluck('gu')->implode("\n")) }}</textarea>
            </label>
        </div>
        <label class="block text-sm font-semibold text-slate-800">Notes <span class="font-normal text-slate-500">(fees, process, timelines – only your team sees this)</span>
            <textarea name="notes" rows="5" class="mt-1 block w-full rounded-xl border border-slate-300 p-3 text-sm font-normal">{{ old('notes', $list->notes) }}</textarea>
        </label>
    </section>
    <div class="flex flex-wrap items-center justify-between gap-3">
        @if($list->exists)
        <button type="submit" form="dl-delete" class="text-sm font-semibold text-red-700 hover:underline" onclick="return confirm('Delete this list? Copies already given to clients are kept.')">Delete</button>
        @else <span></span> @endif
        <div class="flex gap-2">
            <a href="{{ $list->exists ? route('doc-lists.show', $list) : route('doc-lists.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</a>
            <button class="min-h-11 rounded-xl bg-blue-600 px-6 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
        </div>
    </div>
</form>
@if($list->exists)<form id="dl-delete" method="POST" action="{{ route('doc-lists.destroy', $list) }}" class="hidden">@csrf @method('DELETE')</form>@endif
@endsection
