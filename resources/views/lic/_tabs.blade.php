@php
    $tabs = [
        ['Overview', route('lic.index'), request()->routeIs('lic.index')],
        ['Policyholders', route('lic.holders'), request()->routeIs('lic.holders*')],
        ['Reports', route('lic.reports'), request()->routeIs('lic.reports*')],
        ['Controls', route('lic.controls'), request()->routeIs('lic.controls*')],
        ['Reminders', route('lic.reminders'), request()->routeIs('lic.reminders*')],
        ['Settings & bills', route('lic.settings'), request()->routeIs('lic.settings*')],
    ];
@endphp
<nav class="cd-tabs lic-tabs" aria-label="LIC sections">
    @foreach($tabs as [$label, $url, $on])
        <a href="{{ $url }}" class="{{ $on ? 'cd-tab is-active' : 'cd-tab' }}" @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
@if(session('error'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>@endif
@if($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
