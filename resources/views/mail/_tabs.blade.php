@php $c = $counts ?? \App\Services\Mail\MailTracker::counts(); @endphp
<nav class="cd-tabs" aria-label="Mail views">
    @foreach(\App\Http\Controllers\MailTrackerController::VIEWS as $k => $label)
        @php $n = ['inbox' => $c['new'], 'action' => $c['action'], 'notices' => $c['notices'], 'awaiting' => $c['awaiting']][$k] ?? null; @endphp
        <a href="{{ route('mail.index', ['view' => $k]) }}" class="{{ request()->routeIs('mail.index') && ($view ?? '') === $k ? 'cd-tab is-active' : 'cd-tab' }}">{{ $label }}@if($n)<span class="ml-1 rounded-full px-1.5 text-xs {{ $k === 'notices' || $k === 'action' ? 'bg-rose-100 text-rose-800' : 'bg-slate-200 text-slate-700' }}">{{ $n }}</span>@endif</a>
    @endforeach
    <a href="{{ route('mail.accounts') }}" class="cd-tab-end {{ request()->routeIs('mail.accounts') ? 'cd-tab is-active' : 'cd-tab' }}">⚙ Mailboxes</a>
</nav>
@if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
@if(session('error'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>@endif
@if($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
