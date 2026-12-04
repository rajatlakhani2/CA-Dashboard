{{-- Today's and tomorrow's client meetings (home dashboard and My Day). --}}
@php
    $mtUser = auth()->user();
    $mtList = \App\Models\Meeting::visibleTo($mtUser)
        ->when(! $mtUser->managesFirmModules(), fn ($q) => $q->where('user_id', $mtUser->id))
        ->with(['client:id,name,primary_contact_name,primary_contact_phone', 'user:id,name'])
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
        <div class="mt-meet__card min-w-[220px] max-w-[270px] shrink-0 rounded-xl border border-amber-200 bg-white px-3 py-2"
             x-data="{ gone: false, sent: {{ $m->client_whatsapp_at ? 'true' : 'false' }} }" x-show="!gone"
             @cd-wa-sent.window="if ($event.detail.url === @js(route('meetings.client-whatsapp', $m))) sent = true">
            <a href="{{ route('meetings.edit', $m) }}" class="block hover:opacity-80">
                <p class="text-xs font-bold {{ $m->starts_at->isToday() ? 'text-amber-800' : 'text-slate-600' }}">{{ $m->starts_at->isToday() ? 'Today' : 'Tomorrow' }} · {{ $m->timeLabel() }}</p>
                <p class="truncate text-sm font-semibold text-slate-900">{{ $m->title }}</p>
                <p class="truncate text-xs text-slate-600">{{ $m->location ?: ($m->client?->name ?? '') }}@if($mtUser->managesFirmModules() && $m->user && $m->user_id !== $mtUser->id) · {{ $m->user->name }}@endif</p>
            </a>
            @if($m->canBeManagedBy($mtUser))
            <div class="mt-acts">
                <button type="button" class="mt-act mt-act--done" @click="cdMeetingDone(@js(route('meetings.status', $m)), () => gone = true)">✓ Done</button>
                @if($m->client_id)
                <button type="button" class="mt-act mt-act--wa" :class="sent && 'is-sent'" @click="window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: @js($m->whatsappPayload()) }))" x-text="sent ? '✓ Client reminded' : 'WhatsApp client'">WhatsApp client</button>
                @endif
            </div>
            @endif
        </div>
        @endforeach
    </div>
</section>
@endif
