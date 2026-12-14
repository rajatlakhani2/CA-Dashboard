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
<nav class="flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1" aria-label="Mutual fund sections">
    @foreach($tabs as [$label, $url, $on])
        <a href="{{ $url }}" class="rounded-lg px-3 py-2 text-sm font-semibold {{ $on ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}" @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
@if(session('error'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>@endif
@if($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
