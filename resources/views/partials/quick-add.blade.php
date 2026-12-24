{{--
    Quick add: one panel for Task / Client meeting / Personal reminder / Leave.
    Opened by the + tab on the right edge (laptop), the phone's bottom "Add" button,
    or a calendar day ("cd-quick-add" event with { type, date }).
--}}
@auth
@php $qaUser = auth()->user(); @endphp
@unless($qaUser->isArticle())
<div x-data="cdQuickAdd()" x-init="init()" @cd-quick-add.window="open($event.detail || {})" @open-mobile-fab.window="open({})" @keydown.escape.window="close()" class="qa-root">
    {{-- round floating + button (bottom-right, every page) --}}
    <button type="button" class="qa-fab" :class="show && 'is-open'" @click="show ? close() : open({})" aria-label="Quick add: task, meeting, reminder or leave" title="Quick add">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
    </button>

    <div x-show="show" x-cloak class="qa-backdrop" @click="close()" x-transition.opacity></div>
    <section x-show="show" x-cloak class="qa-panel" role="dialog" aria-modal="true" aria-labelledby="qa-title"
        x-transition:enter="qa-enter" x-transition:enter-start="qa-enter-start" x-transition:enter-end="qa-enter-end">
        <header class="qa-head">
            <div class="min-w-0">
                <h2 id="qa-title" class="qa-h">Quick add</h2>
                <p class="qa-sub" x-text="dateLabel()"></p>
            </div>
            <button type="button" class="qa-x" @click="close()" aria-label="Close">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </header>

        <div class="qa-tabs" role="tablist">
            <template x-for="t in types" :key="t">
                <button type="button" role="tab" class="qa-tabbtn" :class="type === t && 'is-on'" :aria-selected="type === t" @click="setType(t)">
                    <span x-html="icons[t]"></span><span x-text="labels[t]"></span>
                </button>
            </template>
        </div>

        <div class="qa-body">
            <p x-show="loading" class="qa-muted">Loading…</p>
            <div x-show="error" class="qa-error" role="alert" x-text="error"></div>

            {{-- TASK --}}
            <form x-show="type === 'task' && !loading" @submit.prevent="submit('{{ route('tasks.store') }}', task)" class="qa-form">
                <label class="qa-label" for="qa-t-title">What needs to be done? <span class="qa-req">*</span></label>
                <input id="qa-t-title" class="qa-input" x-model="task.title" required maxlength="255" placeholder="e.g. Collect bank statements from client" x-ref="taskTitle">
                <div class="qa-grid">
                    <div>
                        <label class="qa-label" for="qa-t-client">Client</label>
                        <select id="qa-t-client" class="qa-input" x-model="task.client_id">
                            <option value="">Internal (no client)</option>
                            <template x-for="c in clients" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                        </select>
                    </div>
                    <div>
                        <label class="qa-label" for="qa-t-date">Due date</label>
                        <input id="qa-t-date" type="date" class="qa-input" x-model="task.due_date">
                    </div>
                </div>
                <div x-show="team.length > 1">
                    <label class="qa-label" for="qa-t-user">Assign to</label>
                    <select id="qa-t-user" class="qa-input" x-model="task.assigned_to">
                        <option value="">Unassigned</option>
                        <template x-for="u in team" :key="u.id"><option :value="u.id" x-text="u.name + (u.id === me ? ' (me)' : '')"></option></template>
                    </select>
                </div>
                <div>
                    <span class="qa-label">Priority</span>
                    <div class="qa-seg">
                        <template x-for="p in ['Auto','High','Medium','Low']" :key="p">
                            <button type="button" class="qa-segbtn" :class="task.priority === p && ('is-on is-' + p.toLowerCase())" @click="task.priority = p" x-text="p"></button>
                        </template>
                    </div>
                    <p class="qa-hint" x-text="task.priority === 'Auto' ? 'Auto: ' + autoPriority(task.due_date) + ' now, from the due date.' : 'Fixed at ' + task.priority + '.'"></p>
                </div>
                <button type="submit" class="qa-submit" :disabled="saving"><span x-text="saving ? 'Saving…' : 'Add task'"></span></button>
                <a href="{{ route('tasks.create') }}" class="qa-more">More options (templates, notes, checklist)</a>
            </form>

            {{-- MEETING --}}
            <form x-show="type === 'meeting' && !loading" @submit.prevent="submit('{{ route('meetings.store') }}', meeting)" class="qa-form">
                <label class="qa-label" for="qa-m-client">Client</label>
                <select id="qa-m-client" class="qa-input" x-model="meeting.client_id">
                    <option value="">No client / internal</option>
                    <template x-for="c in clients" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                </select>
                <label class="qa-label" for="qa-m-title">Purpose</label>
                <input id="qa-m-title" class="qa-input" x-model="meeting.title" maxlength="255" :placeholder="meeting.client_id ? 'Meeting with ' + clientName(meeting.client_id) : 'e.g. Tax planning discussion'">
                <div class="qa-grid qa-grid--3">
                    <div><label class="qa-label" for="qa-m-date">Date <span class="qa-req">*</span></label><input id="qa-m-date" type="date" class="qa-input" x-model="meeting.date" required></div>
                    <div><label class="qa-label" for="qa-m-start">From <span class="qa-req">*</span></label><input id="qa-m-start" type="time" class="qa-input" x-model="meeting.start_time" required @change="autoEnd()"></div>
                    <div><label class="qa-label" for="qa-m-end">To</label><input id="qa-m-end" type="time" class="qa-input" x-model="meeting.end_time"></div>
                </div>
                <label class="qa-label" for="qa-m-loc">Where</label>
                <input id="qa-m-loc" class="qa-input" x-model="meeting.location" maxlength="500" placeholder="Office, client's address or a Meet/Zoom link">
                <div class="qa-grid">
                    <div>
                        <label class="qa-label" for="qa-m-remind">Remind me</label>
                        <select id="qa-m-remind" class="qa-input" x-model="meeting.remind_minutes">
                            <template x-for="r in remind" :key="r.value"><option :value="r.value" x-text="r.label"></option></template>
                        </select>
                    </div>
                    <div x-show="team.length > 1">
                        <label class="qa-label" for="qa-m-user">Who attends</label>
                        <select id="qa-m-user" class="qa-input" x-model="meeting.user_id">
                            <template x-for="u in team" :key="u.id"><option :value="u.id" x-text="u.name + (u.id === me ? ' (me)' : '')"></option></template>
                        </select>
                    </div>
                </div>
                <label class="qa-label" for="qa-m-notes">Notes</label>
                <textarea id="qa-m-notes" class="qa-input qa-textarea" x-model="meeting.notes" rows="2" placeholder="Agenda, documents to carry…"></textarea>
                <p class="qa-hint">Reminder by phone notification, WhatsApp and email. It also shows on the calendar, home and My Day.</p>
                <label class="qa-check" x-show="meeting.client_id"><input type="checkbox" x-model="meeting.whatsapp_client"> Send WhatsApp to the client after booking</label>
                <button type="submit" class="qa-submit" :disabled="saving"><span x-text="saving ? 'Saving…' : 'Book meeting'"></span></button>
            </form>

            {{-- PERSONAL REMINDER --}}
            <form x-show="type === 'reminder' && !loading" @submit.prevent="submit('{{ route('personal-renewals.store') }}', reminder)" class="qa-form">
                <label class="qa-label" for="qa-r-title">Remind me to <span class="qa-req">*</span></label>
                <input id="qa-r-title" class="qa-input" x-model="reminder.title" required maxlength="255" placeholder="e.g. Pay LIC premium, call bank manager">
                <label class="qa-label" for="qa-r-date">On <span class="qa-req">*</span></label>
                <input id="qa-r-date" type="date" class="qa-input" x-model="reminder.due_date" required>
                <label class="qa-label" for="qa-r-time">At</label>
                <input id="qa-r-time" type="time" class="qa-input" x-model="reminder.remind_time">
                <label class="qa-label" for="qa-r-notes">Notes</label>
                <textarea id="qa-r-notes" class="qa-input qa-textarea" x-model="reminder.notes" rows="2"></textarea>
                <p class="qa-hint">Private to you. Sent to your WhatsApp on the day at this time (9:00 AM if empty).</p>
                <button type="submit" class="qa-submit" :disabled="saving"><span x-text="saving ? 'Saving…' : 'Save reminder'"></span></button>
            </form>

            {{-- LEAVE --}}
            <form x-show="type === 'leave' && !loading" @submit.prevent="submit('{{ route('leaves.store') }}', leave)" class="qa-form">
                <label class="qa-label" for="qa-l-date">Leave on <span class="qa-req">*</span></label>
                <input id="qa-l-date" type="date" class="qa-input" x-model="leave.leave_date" required>
                <label class="qa-label" for="qa-l-reason">Reason <span class="qa-req">*</span></label>
                <input id="qa-l-reason" class="qa-input" x-model="leave.reason" required maxlength="255" placeholder="e.g. Family function">
                <p class="qa-hint">Records your own leave. Partners see it in Leaves and the workload planner.</p>
                <button type="submit" class="qa-submit" :disabled="saving"><span x-text="saving ? 'Saving…' : 'Record leave'"></span></button>
            </form>

            {{-- other shortcuts (were on the phone's Add menu) --}}
            <div class="qa-links">
                @can('create', App\Models\Client::class)<a href="{{ route('clients.create') }}">+ Client</a>@endcan
                @can('create', App\Models\Invoice::class)<a href="{{ route('invoices.create') }}">+ Invoice</a>@endcan
                @if($qaUser->managesFirmModules() && $qaUser->canAccessModule('payments'))<a href="{{ route('payments.create') }}">+ Payment</a>@endif
                <a href="{{ route('meetings.index') }}">All meetings</a>
            </div>
        </div>

        <div x-show="done" x-cloak class="qa-done" role="status" x-text="done"></div>
    </section>
</div>

<script>
function cdQuickAdd() {
    const today = () => { const d = new Date(), z = n => String(n).padStart(2, '0'); return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()); };
    const blank = (date) => ({
        task: { title: '', client_id: '', assigned_to: '', due_date: date, priority: 'Auto' },
        meeting: { client_id: '', title: '', date: date, start_time: '11:00', end_time: '12:00', location: '', remind_minutes: '30', user_id: '', notes: '', whatsapp_client: true },
        reminder: { title: '', due_date: date, remind_time: '', notes: '', category: 'Other', amount: 0 },
        leave: { leave_date: date, reason: '', informed_at: today() },
    });
    return {
        show: false, loading: false, loaded: false, saving: false, error: '', done: '',
        type: 'task', date: today(), types: [], clients: [], team: [], remind: [], me: null,
        task: {}, meeting: {}, reminder: {}, leave: {},
        labels: { task: 'Task', meeting: 'Meeting', reminder: 'Reminder', leave: 'Leave' },
        icons: {
            task: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
            meeting: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            reminder: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>',
            leave: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M9 15l6 0"/></svg>',
        },
        init() { Object.assign(this, blank(this.date)); },
        async load() {
            if (this.loaded) return;
            this.loading = true;
            try {
                const r = await fetch('{{ route('quick-add.options') }}', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                const d = await r.json();
                this.types = d.types; this.clients = d.clients; this.team = d.team; this.remind = d.remind; this.me = d.me;
                this.loaded = true;
                if (!this.types.includes(this.type)) this.type = this.types[0];
                this.task.assigned_to = String(this.me); this.meeting.user_id = String(this.me);
                // selects whose options arrive after the value was set: set the value again once they exist
                this.$nextTick(() => { const r = this.meeting.remind_minutes; this.meeting.remind_minutes = ''; this.$nextTick(() => { this.meeting.remind_minutes = r; }); });
            } catch (e) { this.error = 'Could not load. Check your connection and try again.'; }
            this.loading = false;
        },
        open(opts) {
            this.error = ''; this.done = '';
            if (opts.date) { this.date = opts.date; Object.assign(this, blank(opts.date)); if (this.me) { this.task.assigned_to = String(this.me); this.meeting.user_id = String(this.me); } }
            if (opts.type) this.type = opts.type;
            this.show = true;
            document.documentElement.classList.add('qa-open');
            this.load().then(() => this.$nextTick(() => { const f = this.$root.querySelector('.qa-form:not([style*="display: none"]) .qa-input'); f && f.focus({ preventScroll: true }); }));
        },
        close() { this.show = false; document.documentElement.classList.remove('qa-open'); },
        setType(t) { this.type = t; this.error = ''; },
        dateLabel() {
            const d = new Date(this.date + 'T00:00:00');
            return isNaN(d) ? '' : 'For ' + d.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });
        },
        clientName(id) { const c = this.clients.find(x => String(x.id) === String(id)); return c ? c.name : ''; },
        autoPriority(due) {
            if (!due) return 'Low';
            const t = new Date(); t.setHours(0, 0, 0, 0);
            const n = Math.round((new Date(due + 'T00:00:00') - t) / 86400000);
            return n <= 3 ? 'High' : (n <= 6 ? 'Medium' : 'Low');
        },
        autoEnd() {
            if (!this.meeting.start_time) return;
            const [h, m] = this.meeting.start_time.split(':').map(Number);
            const e = (h + 1) % 24;
            this.meeting.end_time = String(e).padStart(2, '0') + ':' + String(m).padStart(2, '0');
        },
        async submit(url, data) {
            this.saving = true; this.error = '';
            try {
                const r = await fetch(url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify(data),
                });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) {
                    this.error = d.errors ? Object.values(d.errors).flat().join(' ') : (d.message || 'Could not save. Please try again.');
                } else {
                    this.done = d.message || 'Saved.';
                    const keepDate = this.date;
                    Object.assign(this, blank(keepDate)); this.task.assigned_to = String(this.me); this.meeting.user_id = String(this.me);
                    if (d.whatsapp) {
                        setTimeout(() => { this.close(); this.done = ''; window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: d.whatsapp })); }, 700);
                    } else {
                        setTimeout(() => { this.close(); this.done = ''; if (document.querySelector('[data-quick-add-refresh]')) window.location.reload(); }, 1100);
                    }
                }
            } catch (e) { this.error = 'Could not save. Check your connection and try again.'; }
            this.saving = false;
        },
    };
}
</script>
@endunless
@endauth
