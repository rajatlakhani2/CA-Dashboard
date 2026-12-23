@php
    $tabs = [
        ['Overview', route('mf.index'), request()->routeIs('mf.index')],
        ['Clients', route('mf.clients'), request()->routeIs('mf.clients*')],
        ['Reports', route('mf.reports'), request()->routeIs('mf.reports*')],
        ['Trail register', route('mf.register'), request()->routeIs('mf.register*')],
        ['Controls', route('mf.controls'), request()->routeIs('mf.controls*')],
        ['Bills & upload', route('mf.settings'), request()->routeIs('mf.settings*')],
    ];
@endphp
<nav class="cd-tabs" aria-label="Mutual fund sections">
    @foreach($tabs as [$label, $url, $on])
        <a href="{{ $url }}" class="{{ $on ? 'cd-tab is-active' : 'cd-tab' }}" @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
@if(session('error'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>@endif
@if($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
