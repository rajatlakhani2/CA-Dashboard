@extends('layouts.app')

@section('header', $quotation->exists ? 'Edit quotation '.$quotation->quotation_number : 'New quotation')

@php
    $initialItems = old('items', $quotation->items ?? []);
    $isNew = ! $quotation->exists && empty($initialItems) && ! request('copy');
    $clientData = $clients->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'address' => $c->billing_address ?: $c->registered_address, 'gstin_pan' => $c->gstin ?: $c->pan])->values();
    $typedTotal = old('total_amount', $quotation->total_overridden || $quotation->amount_mode === 'total' ? $quotation->total_amount : null);
@endphp

@section('content')
<form method="POST" action="{{ $quotation->exists ? route('quotations.update', $quotation) : route('quotations.store') }}"
      x-data="quotationForm()" x-init="init()" @submit="cleanup()" class="mx-auto max-w-6xl space-y-5 pb-24">
    @csrf
    @if($quotation->exists) @method('PUT') @endif

    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
            <p class="font-semibold">Please fix these before saving:</p>
            <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="space-y-5 min-w-0">
            {{-- 1. Client --}}
            <section class="qf-card">
                <h2 class="qf-h">Client</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="qf-field sm:col-span-2">
                        <span>Pick an existing client (fills the details below)</span>
                        <select name="client_id" x-model="clientId" @change="pickClient()" class="qf-input">
                            <option value="">New client / type below</option>
                            @foreach($clients as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="qf-field sm:col-span-2">
                        <span>Client / business name *</span>
                        <input name="client_name" x-model="clientName" required maxlength="255" class="qf-input" placeholder="e.g. Shree Ganesh Traders">
                    </label>
                    <label class="qf-field sm:col-span-2">
                        <span>Address</span>
                        <textarea name="address" x-model="address" rows="2" class="qf-input" placeholder="Shown under the client name"></textarea>
                    </label>
                    <label class="qf-field">
                        <span>GSTIN / PAN</span>
                        <input name="gstin_pan" x-model="gstinPan" maxlength="40" class="qf-input uppercase">
                    </label>
                    <label class="qf-field">
                        <span>Kind attention (optional)</span>
                        <input name="attention" value="{{ old('attention', $quotation->attention) }}" maxlength="120" class="qf-input" placeholder="e.g. Mr. Mehul Shah">
                    </label>
                </div>
            </section>

            {{-- 2. Services --}}
            <section class="qf-card">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="qf-h">Services</h2>
                    <p class="text-xs text-slate-500">Tick to add. Every line can be edited below.</p>
                </div>
                <div class="qf-groups">
                    @foreach($catalog as $group => $list)
                        <fieldset class="qf-group">
                            <legend>{{ $group }}</legend>
                            @foreach($list as [$svc, $desc, $bill])
                                <label class="qf-check">
                                    <input type="checkbox" :checked="has(@js($svc))" @change="toggle(@js($svc), @js($desc), @js($bill), $event.target.checked)">
                                    <span>{{ $svc }} <em>{{ $bill }}</em></span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>

                <h3 class="mt-5 text-sm font-bold text-slate-800">Selected services <span class="font-normal text-slate-500" x-text="'(' + items.length + ')'"></span></h3>
                <p x-show="!items.length" class="mt-2 rounded-lg border border-dashed border-slate-300 p-4 text-sm text-slate-500">No services yet. Tick some above or add your own.</p>

                <ol class="mt-2 space-y-3">
                    <template x-for="(it, i) in items" :key="it.key">
                        <li class="qf-item">
                            <div class="qf-item__no" x-text="i + 1"></div>
                            <div class="grid min-w-0 flex-1 gap-2 sm:grid-cols-[minmax(0,1fr)_130px_150px]">
                                <input :name="`items[${i}][service]`" x-model="it.service" required maxlength="200" class="qf-input font-semibold" placeholder="Service name">
                                <select :name="`items[${i}][billing]`" x-model="it.billing" class="qf-input">
                                    @foreach($billing as $b)<option>{{ $b }}</option>@endforeach
                                </select>
                                <div class="qf-money" x-show="mode !== 'total'">
                                    <span>₹</span>
                                    <input :name="`items[${i}][amount]`" x-model="it.amount" type="number" min="0" step="1" inputmode="decimal" class="qf-input text-right" placeholder="Fee">
                                </div>
                                <textarea :name="`items[${i}][description]`" x-model="it.description" rows="1" maxlength="500" class="qf-input text-sm sm:col-span-3" placeholder="What is included (shown under the service)"></textarea>
                            </div>
                            <div class="qf-item__tools">
                                <button type="button" @click="move(i, -1)" :disabled="i === 0" title="Move up" aria-label="Move up">↑</button>
                                <button type="button" @click="move(i, 1)" :disabled="i === items.length - 1" title="Move down" aria-label="Move down">↓</button>
                                <button type="button" @click="items.splice(i, 1)" class="is-del" title="Remove" aria-label="Remove">✕</button>
                            </div>
                        </li>
                    </template>
                </ol>
                <button type="button" @click="addCustom()" class="cd-btn-ghost mt-3">+ Add your own service</button>
            </section>

            {{-- 4. Terms --}}
            <section class="qf-card">
                <h2 class="qf-h">Terms and conditions</h2>
                <label class="qf-field">
                    <span>One term per line</span>
                    <textarea name="terms" rows="6" class="qf-input text-sm">{{ old('terms', $quotation->terms) }}</textarea>
                </label>
                <label class="qf-field mt-3">
                    <span>Opening line</span>
                    <input name="intro" value="{{ old('intro', $quotation->intro) }}" maxlength="1000" class="qf-input text-sm"
                           :placeholder="'We are pleased to submit our quotation for the following professional services for FY ' + fy + '.'">
                </label>
                <label class="qf-field mt-3">
                    <span>Internal note (not printed)</span>
                    <textarea name="notes" rows="2" class="qf-input text-sm">{{ old('notes', $quotation->notes) }}</textarea>
                </label>
            </section>
        </div>

        {{-- Right: details + fees (sticky on desktop) --}}
        <aside class="space-y-5 lg:sticky lg:top-20 lg:self-start">
            <section class="qf-card">
                <h2 class="qf-h">Quotation</h2>
                <div class="grid grid-cols-2 gap-3">
                    <label class="qf-field col-span-2">
                        <span>Quotation no.</span>
                        <input name="quotation_number" value="{{ old('quotation_number', $quotation->quotation_number) }}" maxlength="40" class="qf-input">
                    </label>
                    <label class="qf-field">
                        <span>Date</span>
                        <input type="date" name="quote_date" value="{{ old('quote_date', optional($quotation->quote_date)->format('Y-m-d')) }}" required class="qf-input">
                    </label>
                    <label class="qf-field">
                        <span>Valid for (days)</span>
                        <input type="number" name="valid_days" value="{{ old('valid_days', $quotation->valid_days) }}" min="1" max="365" required class="qf-input">
                    </label>
                    <label class="qf-field col-span-2">
                        <span>Financial year</span>
                        <input name="fy" x-model="fy" maxlength="10" class="qf-input" placeholder="2026-27">
                    </label>
                </div>
            </section>

            <section class="qf-card qf-fees">
                <h2 class="qf-h">Fees</h2>
                <fieldset class="space-y-1.5">
                    <legend class="sr-only">How to show fees</legend>
                    @foreach(\App\Models\Quotation::AMOUNT_MODES as $k => $label)
                        <label class="qf-radio"><input type="radio" name="amount_mode" value="{{ $k }}" x-model="mode"> <span>{{ $label }}</span></label>
                    @endforeach
                </fieldset>

                <div class="qf-sum" x-show="mode !== 'total'">
                    <span>Total of service fees</span>
                    <b x-text="inr(sum())"></b>
                </div>

                <div x-show="mode !== 'items'" class="mt-3">
                    <label class="qf-field">
                        <span x-text="mode === 'total' ? 'Total professional fees *' : 'Total to show (leave empty to use the sum)'"></span>
                        <div class="qf-money"><span>₹</span>
                            <input type="number" name="total_amount" x-model="total" min="0" step="1" inputmode="decimal" class="qf-input text-right text-lg font-bold"
                                   :placeholder="mode === 'total' ? 'e.g. 50000' : Math.round(sum())">
                        </div>
                    </label>
                    <p class="mt-1 text-xs text-amber-700" x-show="mode === 'both' && total !== '' && total !== null && Math.abs(Number(total) - sum()) > 0.5">
                        This total is different from the sum of the fees (<span x-text="inr(sum())"></span>). The quotation will show your total.
                    </p>
                </div>

                <div class="qf-final">
                    <span>Quotation total</span>
                    <b x-text="inr(finalTotal())"></b>
                    <small>plus GST as applicable</small>
                </div>
            </section>

            <div class="qf-actions">
                <a href="{{ $quotation->exists ? route('quotations.show', $quotation) : route('quotations.index') }}" class="cd-btn-ghost justify-center">Cancel</a>
                <button type="submit" class="cd-btn-primary justify-center">Save quotation</button>
            </div>
        </aside>
    </div>
</form>

<script>
function quotationForm() {
    const clients = @js($clientData);
    let seq = 0;
    return {
        clientId: @js((string) old('client_id', $quotation->client_id ?? '')),
        clientName: @js(old('client_name', $quotation->client_name ?? '')),
        address: @js(old('address', $quotation->address ?? '')),
        gstinPan: @js(old('gstin_pan', $quotation->gstin_pan ?? '')),
        fy: @js(old('fy', $quotation->fy ?? '')),
        mode: @js(old('amount_mode', $quotation->amount_mode ?? 'both')),
        total: @js($typedTotal !== null ? (string) (0 + $typedTotal) : ''),
        items: [],
        init() {
            const start = @js(array_values($initialItems));
            this.items = start.map(i => ({ key: ++seq, service: i.service || '', description: i.description || '', billing: i.billing || 'Annual', amount: i.amount ?? '' }));
            @if($isNew)
            const cat = @js(collect($catalog)->flatten(1)->values());
            @js($defaults).forEach(name => { const c = cat.find(x => x[0] === name); if (c) this.toggle(c[0], c[1], c[2], true); });
            @endif
        },
        pickClient() {
            const c = clients.find(x => String(x.id) === String(this.clientId));
            if (!c) return;
            this.clientName = c.name; this.address = c.address || ''; this.gstinPan = c.gstin_pan || '';
        },
        has(name) { return this.items.some(i => i.service === name); },
        toggle(name, desc, bill, on) {
            if (on && !this.has(name)) this.items.push({ key: ++seq, service: name, description: desc, billing: bill, amount: '' });
            if (!on) this.items = this.items.filter(i => i.service !== name);
        },
        addCustom() {
            this.items.push({ key: ++seq, service: '', description: '', billing: 'Annual', amount: '' });
            this.$nextTick(() => { const all = this.$root.querySelectorAll('.qf-item input[name$="[service]"]'); all[all.length - 1]?.focus(); });
        },
        move(i, d) { const j = i + d; if (j < 0 || j >= this.items.length) return; const t = this.items[i]; this.items[i] = this.items[j]; this.items[j] = t; },
        sum() { return this.items.reduce((s, i) => s + (Number(i.amount) || 0), 0); },
        finalTotal() {
            if (this.mode === 'items') return this.sum();
            return this.total !== '' && this.total !== null ? Number(this.total) || 0 : this.sum();
        },
        inr(v) { return '₹ ' + Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 }) + '/-'; },
        cleanup() { if (this.mode === 'items') this.total = ''; },
    };
}
</script>
@endsection
