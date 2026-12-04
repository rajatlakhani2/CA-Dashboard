@extends('layouts.app')

@section('header', 'Monthly reminders')

@section('content')
@php
    $prev = $month->copy()->subMonthNoOverflow()->format('Y-m');
    $next = $month->copy()->addMonthNoOverflow()->format('Y-m');
@endphp
<div class="mx-auto max-w-5xl space-y-5" x-data="cdMonthly()" x-init="init()">
    <div class="flex flex-wrap items-center gap-2">
        <div class="flex items-center gap-1 rounded-xl border border-slate-200 bg-white p-1">
            <a href="{{ route('monthly-reminders.index', ['month' => $prev]) }}" class="grid h-9 w-9 place-items-center rounded-lg text-slate-600 hover:bg-slate-100" aria-label="Previous month">‹</a>
            <span class="min-w-32 px-2 text-center text-sm font-bold text-slate-900">{{ $month->format('F Y') }}</span>
            <a href="{{ route('monthly-reminders.index', ['month' => $next]) }}" class="grid h-9 w-9 place-items-center rounded-lg text-slate-600 hover:bg-slate-100" aria-label="Next month">›</a>
        </div>
        @unless($isCurrent)<a href="{{ route('monthly-reminders.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">This month</a>@endunless
        <div class="cd-seg" role="group" aria-label="WhatsApp language">
            <button type="button" class="cd-seg__btn" :class="lang === 'en' && 'is-on'" @click="setLang('en')">English</button>
            <button type="button" class="cd-seg__btn" :class="lang === 'gu' && 'is-on'" @click="setLang('gu')">ગુજરાતી</button>
        </div>
        @if($canManage)
        <a href="{{ route('monthly-reminders.create') }}" class="ml-auto inline-flex min-h-10 items-center gap-2 rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            New monthly reminder
        </a>
        @endif
    </div>

    @forelse($lists as $li => $list)
    @php $r = $list['reminder']; $rows = $list['rows']; @endphp
    <section class="rounded-2xl border border-slate-200 bg-white" x-data="{ rows: @js($rows) }">
        <div class="mr-head flex flex-wrap items-start gap-3 border-b border-slate-100 p-4">
            <div class="mr-grow">
                <h2 class="text-base font-bold text-slate-900">{{ $r->title }}</h2>
                <p class="text-sm text-slate-600">{{ $r->scheduleLabel() }}@if($r->assignee) · {{ $r->assignee->name }}@endif</p>
                <p class="mt-1 text-sm"><span class="font-bold text-emerald-700" x-text="rows.filter(x => x.sent).length"></span><span class="text-slate-600"> of {{ $rows->count() }} sent</span></p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="mr-wa-btn" @click="stepper(rows)" x-show="rows.some(x => !x.sent)">💬 Send one by one</button>
                @if($r->assignee && $r->assignee->mobile && $canManage)
                <a class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:border-slate-400" target="_blank" rel="noopener"
                   href="https://wa.me/{{ \App\Services\WhatsAppService::normalise($r->assignee->mobile) }}?text={{ rawurlencode('Hi '.$r->assignee->name.', please send this month’s “'.$r->title.'” WhatsApp reminders to '.$rows->count().' clients: '.route('monthly-reminders.index')) }}">WhatsApp staff</a>
                @endif
            </div>
        </div>
        <ul class="divide-y divide-slate-100">
            <template x-for="row in rows" :key="row.id">
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <div class="mr-grow">
                        <a :href="row.client_url" class="font-semibold text-slate-900 hover:underline" x-text="row.client"></a>
                        <p class="text-xs text-slate-500">
                            <span x-text="row.phone ? '+' + row.phone : 'No mobile saved – WhatsApp will ask for the contact'" :class="!row.phone && 'text-amber-700'"></span>
                            <template x-if="row.task"><span> · Task: <a :href="row.task_url" class="font-medium text-blue-700 hover:underline" x-text="row.task"></a></span></template>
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
                        <button type="button" class="mr-wa-btn" @click="send(row)">WhatsApp</button>
                    </template>
                </li>
            </template>
        </ul>
    </section>
    @empty
    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center">
        <p class="font-semibold text-slate-800">No reminder lists for {{ $month->format('F Y') }}.</p>
        <p class="mt-1 text-sm text-slate-600">
            @if($reminders->isEmpty())
                Set up a monthly reminder: pick the clients, the day of the month and the WhatsApp message. Each month on that day the list appears here, a task is created for each client, and you are reminded.
            @else
                Lists appear here on each reminder’s day.
            @endif
        </p>
    </div>
    @endforelse

    @if($reminders->isNotEmpty())
    <section class="rounded-2xl border border-slate-200 bg-white p-4">
        <h2 class="text-base font-bold text-slate-900">All monthly reminders</h2>
        <ul class="mt-2 divide-y divide-slate-100">
            @foreach($reminders as $r)
            <li class="flex flex-wrap items-center gap-3 py-3 {{ $r->is_active ? '' : 'opacity-60' }}">
                <div class="mr-grow">
                    <p class="font-semibold text-slate-900">{{ $r->title }} @unless($r->is_active)<span class="ml-1 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-bold text-slate-700">Paused</span>@endunless</p>
                    <p class="text-sm text-slate-600">{{ $r->scheduleLabel() }} · {{ $r->clients_count }} client{{ $r->clients_count === 1 ? '' : 's' }}@if($r->assignee) · {{ $r->assignee->name }}@endif</p>
                </div>
                @if($canManage)
                <div class="flex flex-wrap gap-2">
                    @if($isCurrent && $pendingSetup->contains('id', $r->id))
                    <form method="POST" action="{{ route('monthly-reminders.generate', $r) }}">@csrf
                        <button class="min-h-9 rounded-lg border border-emerald-300 bg-emerald-50 px-3 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">Make this month’s list now</button>
                    </form>
                    @endif
                    <a href="{{ route('monthly-reminders.edit', $r) }}" class="inline-flex min-h-9 items-center rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:border-slate-400">Edit</a>
                    <form method="POST" action="{{ route('monthly-reminders.toggle', $r) }}">@csrf @method('PATCH')
                        <button class="min-h-9 rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:border-slate-400">{{ $r->is_active ? 'Pause' : 'Switch on' }}</button>
                    </form>
                </div>
                @endif
            </li>
            @endforeach
        </ul>
    </section>
    @endif

    {{-- one-by-one stepper, like IPO Manager --}}
    <template x-teleport="body">
    <div x-show="step.open" x-cloak class="mr-step" @keydown.escape.window="step.open = false">
        <div class="mr-step__box" @click.outside="step.open = false">
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm font-semibold text-slate-500" x-text="'Client ' + Math.min(step.i + 1, step.list.length) + ' of ' + step.list.length"></p>
                <div class="cd-seg ml-auto" role="group" aria-label="Message language">
                    <button type="button" class="cd-seg__btn" :class="lang === 'en' && 'is-on'" @click="setLang('en')">English</button>
                    <button type="button" class="cd-seg__btn" :class="lang === 'gu' && 'is-on'" @click="setLang('gu')">ગુજરાતી</button>
                </div>
                <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" @click="step.open = false" aria-label="Close">×</button>
            </div>
            <template x-if="step.list[step.i]">
                <div>
                    <p class="mt-1 text-lg font-bold text-slate-900" x-text="step.list[step.i].client"></p>
                    <p class="text-sm" :class="step.list[step.i].phone ? 'text-slate-600' : 'text-amber-700'" x-text="step.list[step.i].phone ? '+' + step.list[step.i].phone : 'No mobile saved – WhatsApp will ask for the contact'"></p>
                    <textarea x-model="step.text" rows="7" class="mt-3 w-full rounded-xl border border-slate-300 p-3 text-sm"></textarea>
                    <div class="wac-ai">
                        <select x-model="tone" class="wac-ai__tone" aria-label="Tone"><option value="polite">Polite</option><option value="firm">Firm</option><option value="friendly">Friendly</option><option value="short">Short</option></select>
                        <button type="button" class="wac-ai__btn" @click="aiRewrite()" :disabled="aiBusy"><span x-text="aiBusy ? 'Writing…' : '✨ Rewrite with AI'"></span></button>
                        <button type="button" class="wac-free" @click="freeGpt()">Free ChatGPT ↗</button>
                        <button type="button" class="wac-paste" x-show="gptOpened" @click="pasteGpt()">Paste reply</button>
                        <span class="w-full text-xs text-slate-500" x-show="aiNote" x-text="aiNote"></span>
                    </div>
                    <div class="mt-3 flex flex-wrap justify-end gap-2">
                        <button type="button" class="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700" @click="stepNext()">Skip</button>
                        <button type="button" class="mr-wa-btn min-h-11 px-5" @click="stepSend()">Send &amp; next →</button>
                    </div>
                </div>
            </template>
            <template x-if="!step.list[step.i]">
                <div class="py-6 text-center">
                    <p class="text-lg font-bold text-emerald-700">All done ✓</p>
                    <button type="button" class="mt-3 min-h-10 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white" @click="step.open = false">Close</button>
                </div>
            </template>
        </div>
    </div>
    </template>
</div>

<script>
function cdMonthly() {
    return {
        lang: 'en',
        step: { open: false, list: [], i: 0, text: '' }, tone: 'polite', aiBusy: false, aiNote: '', gptOpened: false,
        async freeGpt() {
            this.gptOpened = await cdFreeChatGpt({ purpose: 'rewrite', text: this.step.text, tone: this.tone, lang: this.lang });
            this.aiNote = this.gptOpened ? 'ChatGPT opened in a new tab. Copy its reply and press “Paste reply”.' : 'Could not open ChatGPT.';
        },
        async pasteGpt() {
            const t = await cdPasteReply();
            if (t) { this.step.text = t; this.aiNote = 'Pasted from ChatGPT – check before sending.'; } else this.aiNote = 'Clipboard not allowed – click in the box and paste.';
        },
        async aiRewrite() {
            this.aiBusy = true; this.aiNote = '';
            try {
                const res = await fetch(@js(route('ai.draft')), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ purpose: 'rewrite', text: this.step.text, tone: this.tone, lang: this.lang }) });
                const j = await res.json();
                if (j.ok && j.text) { this.step.text = j.text; this.aiNote = 'Written by AI – check before sending.'; } else this.aiNote = j.error || j.message || 'AI could not write this.';
            } catch (e) { this.aiNote = 'AI could not be reached.'; }
            this.aiBusy = false;
        },
        init() { try { this.lang = localStorage.getItem('cd_wa_lang') === 'gu' ? 'gu' : 'en'; } catch (e) {} },
        setLang(v) { this.lang = v; try { localStorage.setItem('cd_wa_lang', v); } catch (e) {} if (this.step.open) this.loadStep(); },
        link(row, text) { return 'https://wa.me/' + (row.phone || '') + '?text=' + encodeURIComponent(text); },
        async mark(row, undo = false) {
            try {
                const res = await fetch(@js(url('monthly-reminders/runs')) + '/' + row.id + '/sent', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ lang: this.lang, undo: undo ? 1 : 0 }),
                });
                const j = await res.json();
                row.sent = j.sent; row.sent_by = j.sent_by;
            } catch (e) {}
        },
        send(row, text = null) { window.open(this.link(row, text ?? row[this.lang]), '_blank', 'noopener'); this.mark(row); },
        undo(row) { this.mark(row, true); },
        stepper(rows) { this.step = { open: true, list: rows.filter(x => !x.sent), i: 0, text: '' }; this.loadStep(); },
        loadStep() { const r = this.step.list[this.step.i]; this.step.text = r ? r[this.lang] : ''; this.aiNote = ''; this.gptOpened = false; },
        stepSend() { const r = this.step.list[this.step.i]; if (r) this.send(r, this.step.text); this.stepNext(); },
        stepNext() { this.step.i++; this.loadStep(); },
    };
}
</script>
@endsection
