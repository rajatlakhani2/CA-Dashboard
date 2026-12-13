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
<nav class="lic-tabs flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1" aria-label="LIC sections">
    @foreach($tabs as [$label, $url, $on])
        <a href="{{ $url }}" class="rounded-lg px-3 py-2 text-sm font-semibold {{ $on ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}" @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
@if(session('error'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>@endif
@if($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
