@extends('layouts.app')

@section('header', 'Mail tracker')

@php
    $badge = fn ($cat) => match ($cat) {
        'notice' => 'bg-rose-100 text-rose-800', 'govt' => 'bg-amber-100 text-amber-800', 'client' => 'bg-blue-100 text-blue-800',
        'bulk' => 'bg-slate-100 text-slate-500', default => 'bg-slate-100 text-slate-600' };
    $statusCls = ['new' => 'text-blue-700', 'action' => 'text-rose-700', 'waiting' => 'text-amber-700', 'done' => 'text-emerald-700', 'ignored' => 'text-slate-400'];
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-4">
    @if($accounts->isNotEmpty())
    @php $mc = $counts ?? \App\Services\Mail\MailTracker::counts(); @endphp
    <div class="ho ho--flat"><div class="ho-tiles">
        <a href="{{ route('mail.index', ['view' => 'action']) }}" class="ho-tile ho-tile--overdue {{ $mc['action'] ? '' : 'is-zero' }}"><span class="ho-tile__num">{{ $mc['action'] }}</span><span class="ho-tile__label">Need action</span></a>
        <a href="{{ route('mail.index', ['view' => 'notices']) }}" class="ho-tile ho-tile--today {{ $mc['notices'] ? '' : 'is-zero' }}"><span class="ho-tile__num">{{ $mc['notices'] }}</span><span class="ho-tile__label">Govt notices</span></a>
        <a href="{{ route('mail.index', ['view' => 'awaiting']) }}" class="ho-tile ho-tile--week"><span class="ho-tile__num">{{ $mc['awaiting'] }}</span><span class="ho-tile__label">Awaiting reply</span></a>
        <a href="{{ route('mail.index', ['view' => 'inbox']) }}" class="ho-tile ho-tile--done"><span class="ho-tile__num">{{ $mc['new'] }}</span><span class="ho-tile__label">New mails</span></a>
    </div></div>
    @endif
    @include('mail._tabs')

    @if($accounts->isEmpty())
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900">
            <h2 class="text-base font-bold">No mailbox connected yet</h2>
            <p class="mt-1">Open <a class="font-semibold underline" href="{{ route('mail.accounts') }}">⚙ Mailboxes</a> and connect your Gmail with an App Password. Mails from the last 30 days are read straight away, then every 10 minutes.</p>
        </section>
    @endif

    <form method="GET" class="flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-3 text-sm">
        <input type="hidden" name="view" value="{{ $view }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search subject, sender, text…" class="min-w-[14rem] flex-1 rounded-lg border-slate-300 text-sm">
        <select name="client" class="max-w-[14rem] rounded-lg border-slate-300 text-sm"><option value="">All clients</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected(request('client') == $c->id)>{{ $c->name }}</option>@endforeach</select>
        <select name="category" class="rounded-lg border-slate-300 text-sm"><option value="">All types</option>@foreach(['client' => 'Client', 'notice' => 'Notice', 'govt' => 'Department (info)', 'other' => 'Other', 'bulk' => 'Newsletters'] as $k => $l)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $l }}</option>@endforeach</select>
        @if($accounts->count() > 1)<select name="account" class="rounded-lg border-slate-300 text-sm"><option value="">All mailboxes</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(request('account') == $a->id)>{{ $a->email }}</option>@endforeach</select>@endif
        <button class="rounded-lg bg-slate-900 px-4 py-2 font-semibold text-white">Filter</button>
        @if(request()->hasAny(['q', 'client', 'category', 'account']))<a href="{{ route('mail.index', ['view' => $view]) }}" class="px-2 py-2 text-slate-500 hover:underline">Clear</a>@endif
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <ul class="divide-y divide-slate-100">
        @forelse($mails as $m)
            <li class="flex flex-wrap items-start gap-3 p-3 hover:bg-slate-50 {{ $m->status === 'new' && $m->folder === 'in' ? 'bg-blue-50/30' : '' }}">
                <div class="w-28 shrink-0 text-xs text-slate-500">{{ $m->sent_at?->format('d M, g:i A') }}<br><span class="{{ $m->folder === 'sent' ? 'text-violet-700' : '' }}">{{ $m->folder === 'sent' ? '↗ Sent' : '↙ Received' }}</span></div>
                <a href="{{ route('mail.show', $m) }}" class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="truncate font-semibold text-slate-900">{{ $m->folder === 'sent' ? 'To: '.$m->counterpart() : $m->counterpart() }}</span>
                        <span class="rounded px-1.5 py-0.5 text-[11px] font-semibold {{ $badge($m->category) }}">{{ $m->notice_type ? $m->notice_type.' '.($m->category === 'notice' ? 'notice' : 'mail') : ucfirst($m->category === 'bulk' ? 'newsletter' : $m->category) }}</span>
                        @if($m->client)<span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold text-blue-800">{{ $m->client->name }}</span>@endif
                        @if($m->attachments)<span class="text-xs text-slate-500" title="{{ implode(', ', $m->attachments) }}">📎 {{ count($m->attachments) }}</span>@endif
                    </div>
                    <div class="truncate text-sm text-slate-800">{{ $m->subject }}</div>
                    <div class="truncate text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($m->snippet, 160) }}</div>
                </a>
                <div class="w-56 shrink-0 text-right text-xs">
                    @if($m->folder === 'in')
                        <div class="font-semibold {{ $statusCls[$m->status] ?? '' }}">{{ \App\Models\MailMessage::STATUSES[$m->status] ?? $m->status }}@if($m->due_date) · due {{ $m->due_date->format('d M') }}@endif</div>
                        @if($m->replied_at)<div class="text-emerald-700">✓ replied {{ $m->replied_at->format('d M') }}</div>@endif
                        @if($m->assignee)<div class="text-slate-500">{{ $m->assignee->name }}</div>@endif
                        <div class="mt-1 flex justify-end gap-1">
                            @foreach(['action' => '⚑ Action', 'done' => '✓ Done'] as $s => $l)
                                @if($m->status !== $s)
                                <form method="POST" action="{{ route('mail.status', $m) }}">@csrf<input type="hidden" name="status" value="{{ $s }}"><button class="rounded border border-slate-300 px-2 py-0.5 font-semibold text-slate-700 hover:bg-white">{{ $l }}</button></form>
                                @endif
                            @endforeach
                        </div>
                    @else
                        <div class="font-semibold {{ $m->answered_at ? 'text-emerald-700' : 'text-amber-700' }}">{{ $m->answered_at ? '✓ answered '.$m->answered_at->format('d M') : 'No reply yet · '.$m->sent_at->diffForHumans(null, true) }}</div>
                    @endif
                </div>
            </li>
        @empty
            <li class="p-8 text-center text-sm text-slate-500">Nothing here.</li>
        @endforelse
        </ul>
    </section>
    {{ $mails->links() }}
</div>
@endsection
