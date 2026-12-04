@extends('layouts.app')

@section('header', 'Meetings')

@section('content')
<div class="mx-auto max-w-4xl space-y-4" data-quick-add-refresh>
    <div class="flex flex-wrap items-center gap-2">
        <div class="cd-seg" role="group" aria-label="Which meetings">
            <a href="{{ route('meetings.index') }}" class="cd-seg__btn {{ $show === 'upcoming' ? 'is-on' : '' }}">Upcoming</a>
            <a href="{{ route('meetings.index', ['show' => 'past']) }}" class="cd-seg__btn {{ $show === 'past' ? 'is-on' : '' }}">Past &amp; done</a>
        </div>
        <button type="button" class="ml-auto inline-flex min-h-10 items-center gap-2 rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700"
            onclick="window.dispatchEvent(new CustomEvent('cd-quick-add', { detail: { type: 'meeting' } }))">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Book a meeting
        </button>
    </div>

    @forelse($meetings->groupBy(fn ($m) => $m->starts_at->toDateString()) as $date => $dayMeetings)
    @php $d = \Illuminate\Support\Carbon::parse($date); @endphp
    <section>
        <h2 class="mb-2 text-sm font-bold text-slate-700">
            {{ $d->isToday() ? 'Today' : ($d->isTomorrow() ? 'Tomorrow' : $d->format('l')) }}
            <span class="font-medium text-slate-500">· {{ $d->format('j M Y') }}</span>
        </h2>
        <div class="space-y-2">
            @foreach($dayMeetings as $m)
            <article class="flex flex-wrap items-start gap-3 rounded-2xl border border-slate-200 bg-white p-4 {{ $m->status !== 'scheduled' ? 'opacity-75' : '' }}">
                <div class="w-24 shrink-0">
                    <p class="text-base font-bold text-slate-900">{{ $m->starts_at->format('g:i A') }}</p>
                    @if($m->ends_at)<p class="text-xs text-slate-500">to {{ $m->ends_at->format('g:i A') }}</p>@endif
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-slate-900 {{ $m->status === 'cancelled' ? 'line-through' : '' }}">{{ $m->title }}</p>
                    <p class="text-sm text-slate-600">
                        @if($m->client)<a href="{{ route('clients.show', $m->client) }}" class="hover:underline">{{ $m->client->name }}</a> · @endif
                        {{ $m->user?->name ?? '—' }}
                        @if($m->status === 'done') · <span class="font-semibold text-emerald-700">Done</span>@elseif($m->status === 'cancelled') · <span class="font-semibold text-red-700">Cancelled</span>@endif
                    </p>
                    @if($m->location)
                    <p class="mt-1 text-sm text-slate-700 break-words">
                        @if($m->isOnlineLink())<a href="{{ $m->location }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline">Join online meeting</a>@else{{ $m->location }}@endif
                    </p>
                    @endif
                    @if($m->notes)<p class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ $m->notes }}</p>@endif
                </div>
                @if($m->canBeManagedBy(auth()->user()))
                <div class="flex shrink-0 flex-wrap gap-2">
                    @if($m->status === 'scheduled')
                    <form method="POST" action="{{ route('meetings.status', $m) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="done">
                        <button class="min-h-9 rounded-lg border border-emerald-300 bg-emerald-50 px-3 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">✓ Mark as done</button></form>
                    @endif
                    @if($m->client_id && $m->status === 'scheduled')
                    <span x-data="{ sent: {{ $m->client_whatsapp_at ? 'true' : 'false' }} }" @cd-wa-sent.window="if ($event.detail.url === @js(route('meetings.client-whatsapp', $m))) sent = true" class="contents">
                        <button type="button" class="min-h-9 rounded-lg border px-3 text-sm font-semibold" :class="sent ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-green-300 bg-white text-green-800 hover:bg-green-50'"
                            @click="window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: @js($m->whatsappPayload()) }))" x-text="sent ? '✓ Client reminded' : 'WhatsApp client'">WhatsApp client</button>
                    </span>
                    @endif
                    <a href="{{ route('meetings.edit', $m) }}" class="inline-flex min-h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-700 hover:border-slate-400">Edit</a>
                </div>
                @endif
            </article>
            @endforeach
        </div>
    </section>
    @empty
    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
        <p class="font-semibold text-slate-900">{{ $show === 'past' ? 'No past meetings yet.' : 'No upcoming meetings.' }}</p>
        <p class="mt-1 text-sm text-slate-600">Book one with the button above, from the + tab on the right, or by clicking a day on the dashboard calendar.</p>
    </div>
    @endforelse

    {{ $meetings->links() }}
</div>
@endsection
