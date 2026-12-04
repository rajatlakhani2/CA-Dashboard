@extends('layouts.app')

@section('header', 'Checklists & notes')

@section('content')
<div class="mx-auto max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('doc-lists.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">← All lists</a>
        @if($canEdit)<a href="{{ route('doc-lists.edit', $list) }}" class="ml-auto inline-flex min-h-10 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:border-slate-400">Edit</a>@endif
    </div>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <section class="ib-card ib-card--pad" x-data="{ lang: 'en' }">
            <div class="flex flex-wrap items-start gap-2">
                <div class="min-w-0 flex-1">
                    <span class="dl-card__cat">{{ $list->category }}</span>
                    <h2 class="ib-title mt-1">{{ $list->title }}</h2>
                </div>
                @if(collect($list->items)->filter(fn ($i) => filled($i['gu'] ?? null))->isNotEmpty())
                <div class="cd-seg" role="group" aria-label="Language">
                    <button type="button" class="cd-seg__btn" :class="lang === 'en' && 'is-on'" @click="lang = 'en'">English</button>
                    <button type="button" class="cd-seg__btn" :class="lang === 'gu' && 'is-on'" @click="lang = 'gu'">ગુજરાતી</button>
                </div>
                @endif
            </div>
            @if(count($list->items ?? []))
            <ol class="dl-items mt-3">
                @foreach($list->items as $item)
                <li><span x-show="lang === 'en'">{{ $item['en'] }}</span><span x-show="lang === 'gu'" x-cloak>{{ ($item['gu'] ?? '') ?: $item['en'] }}</span></li>
                @endforeach
            </ol>
            @endif
            @if($list->notes)
            <div class="mt-4 whitespace-pre-line rounded-xl bg-amber-50 p-3 text-sm text-amber-950"><b>Note:</b> {{ $list->notes }}</div>
            @endif
        </section>

        @if(count($list->items ?? []))
        <aside class="space-y-4">
            <section class="ib-card ib-card--pad" x-data="{ client: '', busy: false, err: '',
                async send() {
                    if (!this.client) { this.err = 'Pick a client first.'; return; }
                    this.busy = true; this.err = '';
                    try {
                        const r = await fetch(@js(route('doc-lists.assign', $list)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ client_id: this.client }) });
                        const j = await r.json();
                        if (j.whatsapp) { window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: j.whatsapp })); window.addEventListener('cd-wa-sent', () => setTimeout(() => location.reload(), 600), { once: true }); }
                        else this.err = j.message || 'Could not add the list.';
                    } catch (e) { this.err = 'Could not add the list.'; }
                    this.busy = false;
                } }">
                <h3 class="cc-card__title">Send to a client</h3>
                <p class="mt-1 text-sm text-slate-600">Adds this list to the client’s page so you can tick what they give, and opens WhatsApp with the list ready (English or ગુજરાતી).</p>
                <select x-model="client" class="mt-3 block min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm" aria-label="Client">
                    <option value="">Choose client…</option>
                    @foreach($clients as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
                <p class="mt-1 text-sm text-red-700" x-show="err" x-text="err"></p>
                <button type="button" class="mr-wa-btn mt-3 w-full" @click="send()" :disabled="busy" x-text="busy ? 'Opening…' : 'Send on WhatsApp'">Send on WhatsApp</button>
            </section>

            <section class="ib-card ib-card--pad">
                <h3 class="cc-card__title">Clients on this list</h3>
                @forelse($tracked as $t)
                <a href="{{ route('clients.show', $t->client_id) }}#doc-lists" class="flex items-center gap-2 border-b border-slate-100 py-2 text-sm last:border-0 hover:underline">
                    <span class="min-w-0 flex-1 truncate font-medium text-slate-900">{{ $t->client->name ?? '—' }}</span>
                    <span class="{{ $t->completed_at ? 'text-emerald-700' : 'text-slate-600' }}">{{ $t->completed_at ? '✓ All received' : $t->progressLabel() }}</span>
                </a>
                @empty
                <p class="mt-2 text-sm text-slate-500">Not sent to any client yet.</p>
                @endforelse
            </section>
        </aside>
        @endif
    </div>
</div>
@endsection
