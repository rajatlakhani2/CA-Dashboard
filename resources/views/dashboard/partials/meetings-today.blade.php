{{-- Today's and tomorrow's client meetings (home dashboard and My Day). --}}
@php
    $mtUser = auth()->user();
    $mtList = \App\Models\Meeting::visibleTo($mtUser)
        ->when(! $mtUser->managesFirmModules(), fn ($q) => $q->where('user_id', $mtUser->id))
        ->with(['client:id,name', 'user:id,name'])
        ->where('status', \App\Models\Meeting::STATUS_SCHEDULED)
        ->whereBetween('starts_at', [now()->startOfDay(), now()->addDay()->endOfDay()])
        ->orderBy('starts_at')->limit(8)->get();
@endphp
@if($mtList->isNotEmpty())
<section class="mt-meet {{ $mtClass ?? '' }} rounded-2xl border border-amber-200 bg-amber-50/60 p-3 sm:p-4" aria-label="Meetings today and tomorrow">
    <div class="mb-2 flex items-center justify-between gap-2">
        <h2 class="text-sm font-bold text-slate-900">Meetings</h2>
        <a href="{{ route('meetings.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">All meetings</a>
    </div>
    <div class="flex gap-2 overflow-x-auto pb-1">
        @foreach($mtList as $m)
        <a href="{{ route('meetings.edit', $m) }}" class="mt-meet__card min-w-[210px] max-w-[260px] shrink-0 rounded-xl border border-amber-200 bg-white px-3 py-2 hover:border-amber-400">
            <p class="text-xs font-bold {{ $m->starts_at->isToday() ? 'text-amber-800' : 'text-slate-600' }}">{{ $m->starts_at->isToday() ? 'Today' : 'Tomorrow' }} · {{ $m->timeLabel() }}</p>
            <p class="truncate text-sm font-semibold text-slate-900">{{ $m->title }}</p>
            <p class="truncate text-xs text-slate-600">{{ $m->location ?: ($m->client?->name ?? '') }}@if($mtUser->managesFirmModules() && $m->user && $m->user_id !== $mtUser->id) · {{ $m->user->name }}@endif</p>
        </a>
        @endforeach
    </div>
</section>
@endif
