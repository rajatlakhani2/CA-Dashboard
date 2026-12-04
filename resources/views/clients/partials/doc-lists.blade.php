{{-- Client page: document lists sent to this client, tick what they've given. --}}
@php
    $cdl = \App\Models\ClientDocList::query()->where('client_id', $client->id)->latest()->get();
    $cdlLibrary = \App\Models\DocList::query()->whereNotNull('items')->orderBy('category')->orderBy('title')->get(['id', 'title', 'items'])->filter(fn ($l) => count($l->items ?? []))->values();
@endphp
<div id="doc-lists" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="flex flex-wrap items-center gap-2">
        <h3 class="mr-auto text-base font-semibold text-slate-900">Document lists</h3>
        @if($cdlLibrary->isNotEmpty())
        <form x-data="{ list: '' }" class="flex flex-wrap gap-2" @submit.prevent="if (!list) return; fetch(@js(url('checklists')) + '/' + list + '/assign', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ client_id: {{ $client->id }} }) }).then(r => r.json()).then(j => { window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: j.whatsapp })); window.addEventListener('cd-wa-sent', () => setTimeout(() => location.reload(), 600), { once: true }); })">
            <select x-model="list" class="min-h-10 rounded-lg border border-slate-300 bg-white px-2 text-sm" aria-label="Add a list">
                <option value="">Add a list…</option>
                @foreach($cdlLibrary as $l)<option value="{{ $l->id }}">{{ $l->title }}</option>@endforeach
            </select>
            <button class="mr-wa-btn" style="min-height: 40px">Send on WhatsApp</button>
        </form>
        @endif
    </div>
    @forelse($cdl as $row)
    <div class="mt-3 rounded-xl border border-slate-200 p-3" x-data="{ got: @js($row->receivedIdx()), progress: @js($row->progressLabel()), done: {{ $row->completed_at ? 'true' : 'false' }}, wa: @js($row->whatsappPayload()),
        async tick(i) {
            const r = await fetch(@js(route('client-doc-lists.toggle', $row)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ index: i }) });
            const j = await r.json(); if (j.ok) { this.got = j.received; this.progress = j.progress; this.done = j.done; this.wa = j.whatsapp; }
        } }">
        <div class="flex flex-wrap items-center gap-2">
            <p class="min-w-0 flex-1 text-sm font-semibold text-slate-900">{{ $row->title }}</p>
            <span class="text-xs font-semibold" :class="done ? 'text-emerald-700' : 'text-slate-600'" x-text="done ? '✓ All received' : progress"></span>
            <button type="button" class="mt-act mt-act--wa" x-show="!done" @click="window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: wa }))">{{ $row->sent_at ? 'Remind (pending only)' : 'Send on WhatsApp' }}</button>
            <form method="POST" action="{{ route('client-doc-lists.remove', $row) }}" onsubmit="return confirm('Remove this list from the client?')">@csrf @method('DELETE')<button class="mt-act" title="Remove">✕</button></form>
        </div>
        @if($row->sent_at)<p class="text-xs text-slate-500">Sent {{ $row->sent_at->format('j M Y') }}</p>@endif
        <ul class="mt-2 grid gap-1 sm:grid-cols-2">
            @foreach($row->items as $i => $item)
            <li><label class="dl-tick"><input type="checkbox" :checked="got.includes({{ $i }})" @change="tick({{ $i }})"><span>{{ $item['en'] }}</span></label></li>
            @endforeach
        </ul>
    </div>
    @empty
    <p class="mt-2 text-sm text-slate-500">No lists yet. Pick one above (DSC, GST registration, ITR…) to send it on WhatsApp and track what the client gives.</p>
    @endforelse
</div>
