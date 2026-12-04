@extends('layouts.app')

@section('header', $reminder->exists ? 'Edit monthly reminder' : 'New monthly reminder')

@section('content')
@php
    $days = range(1, 31);
    $label = fn ($d) => \App\Models\RecurringReminder::dayLabel($d).($d >= 29 ? ' (or last day)' : '');
@endphp
<form method="POST" action="{{ $reminder->exists ? route('monthly-reminders.update', $reminder) : route('monthly-reminders.store') }}"
      class="mx-auto max-w-4xl space-y-4"
      x-data="cdReminderForm(@js($clients->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => (bool) $c->primary_contact_phone])->values()), @js(array_map('intval', $selected)), @js($services))">
    @csrf
    @if($reminder->exists) @method('PUT') @endif

    @if($errors->any())
    <div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block sm:col-span-2 text-sm font-semibold text-slate-800">What is it for?
                <input name="title" value="{{ old('title', $reminder->title) }}" required maxlength="150" placeholder="e.g. GST data for GSTR-1 / GSTR-3B"
                       class="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 px-3 font-normal">
            </label>
            <label class="block text-sm font-semibold text-slate-800">Send reminder every month on
                <select name="send_day" class="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 px-3 font-normal">
                    @foreach($days as $d)<option value="{{ $d }}" @selected((int) old('send_day', $reminder->send_day) === $d)>{{ $label($d) }}</option>@endforeach
                </select>
            </label>
            <label class="block text-sm font-semibold text-slate-800">Deadline for the client <span class="font-normal text-slate-500">(optional, shown in message)</span>
                <select name="due_day" class="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 px-3 font-normal">
                    <option value="">No deadline</option>
                    @foreach($days as $d)<option value="{{ $d }}" @selected((int) old('due_day', $reminder->due_day) === $d)>{{ $label($d) }}</option>@endforeach
                </select>
                <span class="mt-1 block text-xs font-normal text-slate-500">If it is earlier than the reminder day, it means next month.</span>
            </label>
            <div class="sm:col-span-2 text-sm font-semibold text-slate-800">Which months <span class="font-normal text-slate-500">(none ticked = every month)</span>
                @php $mSel = array_map('intval', old('months', $reminder->months ?? [])); @endphp
                <div class="mt-1 flex flex-wrap gap-1.5">
                    @foreach([4,5,6,7,8,9,10,11,12,1,2,3] as $m)
                    <label class="mr-month"><input type="checkbox" name="months[]" value="{{ $m }}" @checked(in_array($m, $mSel, true))><span>{{ \Illuminate\Support\Carbon::create(2000, $m, 1)->format('M') }}</span></label>
                    @endforeach
                </div>
            </div>
            <label class="block text-sm font-semibold text-slate-800">Staff responsible
                <select name="assigned_to" class="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 px-3 font-normal">
                    <option value="">Nobody (me)</option>
                    @foreach($team as $u)<option value="{{ $u->id }}" @selected((int) old('assigned_to', $reminder->assigned_to) === $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </label>
            <div class="space-y-2 text-sm text-slate-800">
                @foreach([
                    'create_task' => 'Create a task for each client every month',
                    'notify_staff' => 'Tell the staff member (phone notification + email)',
                    'notify_me' => 'WhatsApp me on that day',
                    'is_active' => 'Switched on',
                ] as $f => $text)
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="{{ $f }}" value="1" @checked(old($f, $reminder->{$f})) class="h-5 w-5 rounded border-slate-300 text-blue-600"> {{ $text }}
                </label>
                @endforeach
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold text-slate-900">Clients <span class="font-semibold text-blue-700" x-text="'(' + picked.length + ' selected)'"></span></h2>
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <select x-model="svc" @change="pickService()" class="min-h-10 rounded-lg border border-slate-300 px-2">
                    <option value="">Add all clients of a service…</option>
                    <template x-for="s in services" :key="s.id"><option :value="s.id" x-text="s.name + ' (' + s.clients.length + ')'"></option></template>
                </select>
                <button type="button" class="min-h-10 rounded-lg border border-slate-300 px-3 font-semibold text-slate-700" @click="all(true)">Select shown</button>
                <button type="button" class="min-h-10 rounded-lg border border-slate-300 px-3 font-semibold text-slate-700" @click="all(false)">Clear</button>
            </div>
        </div>
        <input type="search" x-model="q" placeholder="Search clients…" class="mt-3 block min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm">
        <div class="mt-2 max-h-80 overflow-y-auto rounded-xl border border-slate-200">
            <template x-for="c in shown()" :key="c.id">
                <label class="flex cursor-pointer items-center gap-3 border-b border-slate-100 px-3 py-2 text-sm last:border-0 hover:bg-slate-50">
                    <input type="checkbox" name="client_ids[]" :value="c.id" :checked="picked.includes(c.id)" @change="flip(c.id)" class="h-5 w-5 rounded border-slate-300 text-blue-600">
                    <span class="min-w-0 flex-1 truncate font-medium text-slate-800" x-text="c.name"></span>
                    <span x-show="!c.phone" class="text-xs text-amber-700">no mobile</span>
                </label>
            </template>
        </div>
        {{-- keep ticked clients that are hidden by the search --}}
        <template x-for="id in picked.filter(id => !shown().some(c => c.id === id))" :key="'h' + id"><input type="hidden" name="client_ids[]" :value="id"></template>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold text-slate-900">WhatsApp message</h2>
            <div class="wac-ai" style="margin-top:0">
                <select x-model="tone" class="wac-ai__tone" aria-label="Tone">
                    <option value="polite">Polite</option><option value="firm">Firm</option><option value="friendly">Friendly</option><option value="short">Short</option>
                </select>
                <button type="button" class="wac-ai__btn" @click="aiDraft()" :disabled="aiBusy"><span x-text="aiBusy ? 'Writing…' : '✨ Draft with AI'"></span></button>
                <button type="button" class="wac-free" @click="freeGpt()">Free ChatGPT ↗</button>
                <button type="button" class="wac-paste" x-show="gptOpened" @click="pasteGpt()">Paste reply</button>
            </div>
        </div>
        <p class="mt-1 text-xs font-medium text-violet-700" x-show="aiNote" x-text="aiNote" x-cloak></p>
        <p class="mt-1 text-xs text-slate-500">You can use: <code>{client}</code> contact name, <code>{title}</code>, <code>{month}</code> this month, <code>{prev_month}</code> last month, <code>{prev_quarter}</code> last quarter, <code>{due_date}</code> deadline, <code>{firm}</code> your firm name. You choose English or ગુજરાતી when sending.</p>
        <div class="mt-3 grid gap-4 md:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-800">English
                <textarea name="message_en" x-ref="en" rows="8" required class="mt-1 block w-full rounded-xl border border-slate-300 p-3 text-sm font-normal">{{ old('message_en', $reminder->message_en) }}</textarea>
            </label>
            <label class="block text-sm font-semibold text-slate-800">ગુજરાતી
                <textarea name="message_gu" x-ref="gu" rows="8" class="mt-1 block w-full rounded-xl border border-slate-300 p-3 text-sm font-normal">{{ old('message_gu', $reminder->message_gu) }}</textarea>
            </label>
        </div>
    </section>

    <div class="flex flex-wrap items-center justify-between gap-3">
        @if($reminder->exists)
        <button type="submit" form="mr-delete" class="text-sm font-semibold text-red-700 hover:underline" onclick="return confirm('Delete this monthly reminder? Tasks already created are kept.')">Delete reminder</button>
        @else <span></span> @endif
        <div class="flex gap-2">
            <a href="{{ route('monthly-reminders.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</a>
            <button type="submit" class="min-h-11 rounded-xl bg-blue-600 px-6 text-sm font-semibold text-white hover:bg-blue-700">Save reminder</button>
        </div>
    </div>
</form>
@if($reminder->exists)
<form id="mr-delete" method="POST" action="{{ route('monthly-reminders.destroy', $reminder) }}" class="hidden">@csrf @method('DELETE')</form>
@endif

<script>
function cdReminderForm(clients, picked, services) {
    return {
        clients, picked, services, q: '', svc: '', tone: 'polite', aiBusy: false, aiNote: '', gptOpened: false,
        gptBody() {
            const f = this.$root;
            const months = [...f.querySelectorAll('[name="months[]"]:checked')].length;
            return { purpose: 'template', title: f.querySelector('[name=title]').value.trim(), tone: this.tone, due_day: f.querySelector('[name=due_day]').value || null, quarterly: months > 0 && months <= 4 };
        },
        async freeGpt() {
            const b = this.gptBody();
            if (!b.title) { this.aiNote = 'Type what the reminder is for first.'; return; }
            this.gptOpened = await cdFreeChatGpt(b);
            this.aiNote = this.gptOpened ? 'ChatGPT opened in a new tab. Copy its whole reply, come back and press “Paste reply”.' : 'Could not open ChatGPT.';
        },
        async pasteGpt() {
            const t = await cdPasteReply();
            if (!t) { this.aiNote = 'Clipboard not allowed here – paste the English part into the English box and the Gujarati part into the ગુજરાતી box.'; return; }
            const r = cdSplitReply(t);
            this.$refs.en.value = r.en; if (r.gu) this.$refs.gu.value = r.gu;
            this.aiNote = 'Pasted from ChatGPT – check the {client}, {due_date} words are still there, then save.';
        },
        async aiDraft() {
            const f = this.$root;
            const title = f.querySelector('[name=title]').value.trim();
            if (!title) { this.aiNote = 'Type what the reminder is for first.'; return; }
            const months = [...f.querySelectorAll('[name="months[]"]:checked')].length;
            this.aiBusy = true; this.aiNote = '';
            try {
                const res = await fetch(@js(route('ai.draft')), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ purpose: 'template', title, tone: this.tone, due_day: f.querySelector('[name=due_day]').value || null, quarterly: months > 0 && months <= 4 }) });
                const j = await res.json();
                if (j.ok) { this.$refs.en.value = j.en; if (j.gu) this.$refs.gu.value = j.gu; this.aiNote = j.notice || 'Written by AI – check and edit before saving.'; }
                else this.aiNote = j.error || j.message || 'AI could not write this.';
            } catch (e) { this.aiNote = 'AI could not be reached.'; }
            this.aiBusy = false;
        },
        shown() { const q = this.q.trim().toLowerCase(); return q ? this.clients.filter(c => c.name.toLowerCase().includes(q)) : this.clients; },
        flip(id) { this.picked = this.picked.includes(id) ? this.picked.filter(x => x !== id) : [...this.picked, id]; },
        all(on) { const ids = this.shown().map(c => c.id); this.picked = on ? [...new Set([...this.picked, ...ids])] : this.picked.filter(x => !ids.includes(x)); },
        pickService() { const s = this.services.find(x => String(x.id) === String(this.svc)); if (s) this.picked = [...new Set([...this.picked, ...s.clients.map(Number)])]; this.svc = ''; },
    };
}
</script>
@endsection
