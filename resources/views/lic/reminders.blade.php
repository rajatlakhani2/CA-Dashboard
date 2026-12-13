@extends('layouts.app')

@section('header', 'LIC Agency')

@section('content')
<div class="mx-auto max-w-5xl space-y-5" x-data="licRemind(@js($rows))" x-init="init()">
    @include('lic._tabs')

    <div class="flex flex-wrap items-center gap-2">
        <div class="flex rounded-lg border border-slate-200 bg-white p-0.5 text-sm font-semibold" role="group" aria-label="WhatsApp language">
            <button type="button" class="rounded-md px-3 py-1.5" :class="lang === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600'" @click="setLang('en')">English</button>
            <button type="button" class="rounded-md px-3 py-1.5" :class="lang === 'gu' ? 'bg-slate-900 text-white' : 'text-slate-600'" @click="setLang('gu')">ગુજરાતી</button>
        </div>
        <p class="text-sm text-slate-600">Due in the next {{ $daysBefore }} days, in the grace period, or not paid (last 6 months).</p>
        <form method="POST" action="{{ route('lic.reminders.digest') }}" class="ml-auto">@csrf
            <button class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:border-slate-400" @if(! $digestReady) title="Set your WhatsApp number in Settings → Automations first" @endif>Send this list to my WhatsApp</button>
        </form>
    </div>

    @foreach(['overdue' => ['Not paid till date', 'text-rose-700'], 'grace' => ['Due – in grace period', 'text-orange-700'], 'before' => ['Due soon', 'text-sky-700']] as $kind => [$title, $color])
    <section class="rounded-2xl border border-slate-200 bg-white" x-show="rows.some(x => x.kind === '{{ $kind }}')">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold {{ $color }}">{{ $title }}</h2>
            <span class="text-sm text-slate-600"><span class="font-bold text-emerald-700" x-text="rows.filter(x => x.kind === '{{ $kind }}' && x.sent).length"></span> of <span x-text="rows.filter(x => x.kind === '{{ $kind }}').length"></span> sent</span>
            <button type="button" class="ml-auto rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-700" @click="stepper(rows.filter(x => x.kind === '{{ $kind }}'))" x-show="rows.some(x => x.kind === '{{ $kind }}' && !x.sent)">💬 Send one by one</button>
        </div>
        <ul class="divide-y divide-slate-100">
            <template x-for="row in rows.filter(x => x.kind === '{{ $kind }}')" :key="row.key">
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <a :href="row.holder_url" class="font-semibold text-slate-900 hover:underline" x-text="row.holder"></a>
                        <p class="text-xs text-slate-500">
                            <span x-text="row.policy_no + ' · ' + row.plan + ' · ₹' + row.premium + ' · due ' + row.due_label"></span> ·
                            <span x-text="row.phone ? '+' + row.phone : 'No mobile saved'" :class="!row.phone && 'text-amber-700'"></span>
                        </p>
                    </div>
                    <template x-if="row.sent">
                        <div class="flex items-center gap-2">
                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-800" x-text="'✓ Sent ' + row.sent + (row.sent_by ? ' · ' + row.sent_by : '')"></span>
                            <button type="button" class="text-xs font-semibold text-slate-500 hover:text-slate-800" @click="undo(row)">Undo</button>
                            <button type="button" class="text-xs font-semibold text-emerald-700 hover:underline" @click="send(row)">Send again</button>
                        </div>
                    </template>
                    <template x-if="!row.sent">
                        <button type="button" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-700" @click="send(row)">WhatsApp</button>
                    </template>
                </li>
            </template>
        </ul>
    </section>
    @endforeach

    <div x-show="!rows.length" class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center">
        <p class="font-semibold text-slate-800">No premiums to remind about right now.</p>
    </div>

    @include('lic._stepper')
</div>
@include('lic._remind-script')
@endsection
