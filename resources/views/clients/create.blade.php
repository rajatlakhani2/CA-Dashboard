@extends('layouts.app')

@section('header')
<div class="flex items-center gap-4">
    <a href="{{ auth()->user()?->isArticle() ? route('tasks.index') : route('clients.index') }}" class="text-text-secondary hover:text-text-main">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
        </svg>
    </a>
    <span>{{ auth()->user()?->isArticle() ? 'Submit New Client' : 'Add New Client' }}</span>
</div>
@endsection

@section('content')
@if(auth()->user()?->isArticle())
<div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
    This client will be sent to <strong>Rajat</strong> for approval. You will not see it in the client list until it is approved.
</div>
@elseif(auth()->user()?->isAssociate())
<div class="mb-4 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
    New clients you add are assigned to <strong>your portfolio</strong> and appear in your client list immediately.
</div>
@endif
<div class="gq-card mb-4" x-data="cdGstinQuick()">
    <div class="flex flex-wrap items-center gap-2">
        <h2 class="gq-title">Create from GSTIN</h2>
        <span class="text-xs text-slate-500">Type the GSTIN – PAN, state and entity type fill in. Paste the GST portal page for name and address.</span>
    </div>
    <div class="mt-3 flex flex-wrap items-start gap-2">
        <input type="text" x-model="gstin" @input.debounce.400ms="lookup()" @keydown.enter.prevent="lookup()" maxlength="20" placeholder="24ABCDE1234F1Z5" autocomplete="off"
               class="gq-input" aria-label="GSTIN">
        <button type="button" class="gq-btn" @click="openPortal()" :disabled="!info || !info.pan">Get name &amp; address from GST portal ↗</button>
    </div>
    <p class="mt-2 text-sm" x-show="info" x-cloak :class="info && info.valid ? 'text-emerald-700' : 'text-amber-700'">
        <span x-show="info && info.valid">✓ Valid GSTIN · PAN <b x-text="info?.pan"></b> · <span x-text="info?.state"></span><span x-show="info?.entity_type"> · <span x-text="info?.entity_type"></span></span></span>
        <span x-show="info && !info.valid" x-text="info?.error"></span>
    </p>
    <p class="mt-1 text-sm text-red-700" x-show="info?.existing" x-cloak>
        Already in your clients: <a :href="info?.existing?.url" class="font-semibold underline" x-text="info?.existing?.name"></a>
        <span x-text="info?.existing?.same_gstin ? '(same GSTIN)' : '(same PAN, different GSTIN)'"></span>
    </p>
    <div class="mt-3" x-show="portalOpened || pasted" x-cloak>
        <label class="block text-sm font-semibold text-slate-800">Paste the GST portal result here <span class="font-normal text-slate-500">(on that page: enter the captcha, Search, then Ctrl+A, Ctrl+C)</span></label>
        <textarea rows="3" x-model="paste" @paste="setTimeout(() => parse(), 50)" @input.debounce.600ms="parse()" class="gq-paste" placeholder="Legal Name of Business … Trade Name … Principal Place of Business …"></textarea>
    </div>
    <div class="mt-3 flex flex-wrap gap-1.5" x-show="filled.length" x-cloak>
        <template x-for="f in filled" :key="f"><span class="gq-chip" x-text="'✓ ' + f"></span></template>
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-2" x-show="info && info.pan" x-cloak>
        <button type="submit" form="client-create-form" class="gq-create" :disabled="!nameSet" x-text="nameSet ? 'Create client' : 'Paste the portal page or type the name below'"></button>
        <span class="text-xs text-slate-500">You can still check every tab below before creating.</span>
    </div>
</div>
<script>
function cdGstinQuick() {
    const $f = (id) => document.getElementById(id);
    const setVal = (id, v) => { const el = $f(id); if (el && v) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return true; } return false; };
    const setSelect = (id, v) => { const el = $f(id); if (!el || !v) return false; let opt = [...el.options].find(o => (o.value || o.text) === v); if (!opt) { opt = new Option(v, v); el.add(opt); } el.value = opt.value || opt.text; el.dispatchEvent(new Event('change', { bubbles: true })); return true; };
    return {
        gstin: '', info: null, paste: '', portalOpened: false, pasted: false, filled: [], nameSet: false,
        mark(label) { if (!this.filled.includes(label)) this.filled.push(label); },
        async lookup() {
            const g = this.gstin.replace(/[^a-z0-9]/gi, '').toUpperCase();
            if (g.length < 15) { this.info = g.length ? { valid: false, error: 'A GSTIN has 15 characters (' + g.length + ' so far).' } : null; return; }
            try {
                const r = await fetch(@js(route('clients.gstin-lookup')) + '?gstin=' + encodeURIComponent(g), { headers: { 'Accept': 'application/json' } });
                this.info = await r.json();
            } catch (e) { this.info = { valid: false, error: 'Could not check the GSTIN.' }; return; }
            if (this.info.pan) {
                setVal('gstin', this.info.gstin) && this.mark('GSTIN');
                setVal('pan', this.info.pan) && this.mark('PAN');
                setSelect('entity_type', this.info.entity_type) && this.mark('Entity type');
                if (this.info.state) this.mark('State: ' + this.info.state);
            }
        },
        async openPortal() {
            try { await navigator.clipboard.writeText(this.info.gstin); } catch (e) {}
            window.open('https://services.gst.gov.in/services/searchtp', '_blank', 'noopener');
            this.portalOpened = true;
        },
        async parse() {
            if (this.paste.trim().length < 20) return;
            const r = await fetch(@js(route('clients.gstin-parse')), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ text: this.paste }) });
            const j = await r.json(); const f = j.fields || {};
            if (!j.ok) return;
            this.pasted = true;
            if (f.gstin && f.gstin !== this.info?.gstin) { this.gstin = f.gstin; await this.lookup(); }
            const isProp = (f.entity_type || this.info?.entity_type) === 'Proprietorship';
            const name = isProp ? (f.trade_name || f.legal_name) : (f.legal_name || f.trade_name);
            if (setVal('name', name)) { this.mark('Name'); this.nameSet = true; }
            if (isProp && f.legal_name) setVal('primary_contact_name', f.legal_name) && this.mark('Proprietor name');
            setSelect('entity_type', f.entity_type) && this.mark('Constitution');
            setVal('registered_address', f.address) && this.mark('Address');
            setVal('industry', f.business_activity) && this.mark('Business activity');
            if (f.status && !/active/i.test(f.status)) this.mark('⚠ GST status: ' + f.status);
        },
        init() { const n = $f('name'); if (n) n.addEventListener('input', () => { this.nameSet = n.value.trim() !== ''; }); },
    };
}
</script>
<div class="bg-bg-card shadow rounded-lg">
    <!-- Form Header/Tabs -->
    <div class="border-b border-line">
        <nav class="-mb-px flex space-x-8 px-6" aria-label="Tabs" id="formTabs">
            <button type="button" onclick="switchTab('basic')" class="tab-btn border-primary-500 text-primary-600 whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium" id="tab-basic">
                Basic Info
            </button>
            <button type="button" onclick="switchTab('contact')" class="tab-btn border-transparent text-text-secondary hover:border-line hover:text-text-main whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium" id="tab-contact">
                Contact & Address
            </button>
            <button type="button" onclick="switchTab('engagement')" class="tab-btn border-transparent text-text-secondary hover:border-line hover:text-text-main whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium" id="tab-engagement">
                Engagement & Billing
            </button>
            <button type="button" onclick="switchTab('services')" class="tab-btn border-transparent text-text-secondary hover:border-line hover:text-text-main whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium" id="tab-services">
                Services
            </button>
        </nav>
    </div>

    <form action="{{ route('clients.store') }}" method="POST" class="p-6" id="client-create-form">
        @csrf

        <!-- Tab 1: Basic Info -->
        <div id="panel-basic" class="tab-panel space-y-6">
            <div class="grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-6">
                <!-- Name -->
                <div class="sm:col-span-3">
                    <label for="name" class="block text-sm font-medium leading-6 text-text-main">Client Name *</label>
                    <div class="mt-2">
                        <input type="text" name="name" id="name" required class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <!-- Group Name / Reference -->
                <div class="sm:col-span-3">
                    <label for="group_name" class="block text-sm font-medium leading-6 text-text-main">Group Name / Reference</label>
                    <div class="mt-2">
                        <input type="text" name="group_name" id="group_name" placeholder="e.g. Portfolio A, Corporate" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <!-- Entity Type -->
                <div class="sm:col-span-3">
                    <label for="entity_type" class="block text-sm font-medium leading-6 text-text-main">Entity Type</label>
                    <div class="mt-2">
                        <select name="entity_type" id="entity_type" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                            <option>Individual</option>
                            <option>Proprietorship</option>
                            <option>Partnership</option>
                            <option>LLP</option>
                            <option>Private Limited</option>
                            <option>Public Limited</option>
                            <option>HUF</option>
                            <option>Trust</option>
                            <option>AOP / BOI</option>
                            <option>Others</option>
                        </select>
                    </div>
                </div>

                <!-- PAN -->
                <div class="sm:col-span-3">
                    <label for="pan" class="block text-sm font-medium leading-6 text-text-main">PAN Number *</label>
                    <div class="mt-2">
                        <input type="text" name="pan" id="pan" required class="uppercase block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <!-- GSTIN -->
                <div class="sm:col-span-3">
                    <label for="gstin" class="block text-sm font-medium leading-6 text-text-main">GSTIN</label>
                    <div class="mt-2">
                        <input type="text" name="gstin" id="gstin" class="uppercase block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <!-- Industry -->
                <div class="sm:col-span-3">
                    <label for="industry" class="block text-sm font-medium leading-6 text-text-main">Industry</label>
                    <div class="mt-2">
                        <input type="text" name="industry" id="industry" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <!-- Status -->
                <div class="sm:col-span-3">
                    <label for="status" class="block text-sm font-medium leading-6 text-text-main">Status *</label>
                    <div class="mt-2">
                        <select name="status" id="status" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                            <option value="Active">Active</option>
                            <option value="On-Hold">On-Hold</option>
                            <option value="Closed">Closed</option>
                        </select>
                    </div>
                </div>

                <!-- Tags -->
                <div class="sm:col-span-6">
                    <label for="tags" class="block text-sm font-medium leading-6 text-text-main">Tags (comma separated)</label>
                    <div class="mt-2">
                        <input type="text" name="tags" id="tags" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3 border-t pt-6">
                <a href="{{ route('clients.index') }}" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Close</a>
                <button type="button" onclick="switchTab('contact')" class="rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500">Next: Contact Info</button>
            </div>
        </div>

        <!-- Tab 2: Contact Info -->
        <div id="panel-contact" class="tab-panel hidden space-y-6">
            <div class="grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-6">
                <!-- Primary Contact -->
                <div class="sm:col-span-6">
                    <h3 class="text-base font-semibold leading-7 text-text-main">Primary Contact Person</h3>
                </div>

                <div class="sm:col-span-2">
                    <label for="primary_contact_name" class="block text-sm font-medium leading-6 text-text-main">Name</label>
                    <div class="mt-2">
                        <input type="text" name="primary_contact_name" id="primary_contact_name" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <label for="primary_contact_phone" class="block text-sm font-medium leading-6 text-text-main">Phone</label>
                    <div class="mt-2">
                        <input type="text" name="primary_contact_phone" id="primary_contact_phone" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <label for="primary_contact_email" class="block text-sm font-medium leading-6 text-text-main">Email</label>
                    <div class="mt-2">
                        <input type="email" name="primary_contact_email" id="primary_contact_email" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                    </div>
                </div>

                <div class="sm:col-span-6 border-t pt-4">
                    <h3 class="text-base font-semibold leading-7 text-text-main">Address Details</h3>
                </div>

                <div class="sm:col-span-3">
                    <label for="registered_address" class="block text-sm font-medium leading-6 text-text-main">Registered Address</label>
                    <div class="mt-2">
                        <textarea name="registered_address" id="registered_address" rows="3" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6"></textarea>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center border-t pt-6">
                <button type="button" onclick="switchTab('basic')" class="text-sm font-semibold text-text-main">Back</button>
                <div class="flex gap-3">
                    <a href="{{ route('clients.index') }}" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Close</a>
                    <button type="button" onclick="switchTab('engagement')" class="rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500">Next: Engagement</button>
                </div>
            </div>
        </div>

        <!-- Tab 3: Engagement -->
        <div id="panel-engagement" class="tab-panel hidden space-y-6">
            <div class="grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-6">
                <!-- Category -->
                <div class="sm:col-span-2">
                    <label for="category" class="block text-sm font-medium leading-6 text-text-main">Client Category *</label>
                    <div class="mt-2">
                        <select name="category" id="category" required class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                            <option value="A">Category A (Premium)</option>
                            <option value="B">Category B (Standard)</option>
                            <option value="C" selected>Category C (Basic)</option>
                        </select>
                    </div>
                </div>

                <!-- Billing Cycle -->
                <div class="sm:col-span-2">
                    <label for="billing_cycle" class="block text-sm font-medium leading-6 text-text-main">Billing Cycle</label>
                    <div class="mt-2">
                        <select name="billing_cycle" id="billing_cycle" class="block w-full rounded-md border-0 py-1.5 text-text-main shadow-sm ring-1 ring-inset ring-line focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6">
                            <option>Monthly</option>
                            <option>Quarterly</option>
                            <option>Annual</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center border-t pt-6">
                <button type="button" onclick="switchTab('contact')" class="text-sm font-semibold text-text-main">Back</button>
                <div class="flex gap-3">
                    <a href="{{ route('clients.index') }}" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Close</a>
                    <button type="button" onclick="switchTab('services')" class="rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500">Next: Services</button>
                </div>
            </div>
        </div>

        <!-- Tab 4: Services -->
        <div id="panel-services" class="tab-panel hidden space-y-6">
            <div class="border-b border-line pb-4">
                <h3 class="text-base font-semibold leading-6 text-text-main">Opted Services</h3>
                <p class="mt-2 text-sm text-text-secondary">Select the recurring compliance services for this client.</p>
            </div>

            <fieldset>
                <div class="space-y-4">
                    @foreach($services as $service)
                    <div class="relative flex items-center py-2">
                        <div class="flex h-6 items-center">
                            <input id="service-{{ $service->id }}" aria-describedby="service-{{ $service->id }}-description" name="services[]" value="{{ $service->id }}" type="checkbox"
                                class="h-4 w-4 rounded border-line text-primary-600 focus:ring-primary-600">
                        </div>
                        <div class="ml-3 text-sm leading-6 flex-1 flex items-center justify-between">
                            <div>
                                <label for="service-{{ $service->id }}" class="font-medium text-text-main">{{ $service->name }}</label>
                                <span id="service-{{ $service->id }}-description" class="text-text-secondary mx-2">- {{ $service->description }} (Default: {{ $service->due_day }}th {{ $service->frequency }})</span>
                            </div>
                            <!-- Custom Day Input -->
                            <div class="flex items-center gap-2">
                                <label for="custom-day-{{ $service->id }}" class="text-xs text-text-secondary">Custom Day:</label>
                                <input type="number" min="1" max="31"
                                    name="custom_due_days[{{ $service->id }}]"
                                    id="custom-day-{{ $service->id }}"
                                    class="w-16 rounded-md border-0 py-1 text-text-main shadow-sm ring-1 ring-inset ring-line placeholder:text-text-secondary focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-xs sm:leading-6"
                                    placeholder="Day">
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </fieldset>

            <div class="flex justify-between items-center border-t pt-6">
                <button type="button" onclick="switchTab('engagement')" class="text-sm font-semibold text-text-main">Back</button>
                <div class="flex gap-3">
                    <a href="{{ route('clients.index') }}" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Close</a>
                    <button type="submit" class="rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500">Create Client</button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const tabsContainer = document.getElementById('formTabs');

        if (tabsContainer) {
            tabsContainer.addEventListener('click', function(e) {
                // Handle clicks on buttons or elements inside buttons
                const btn = e.target.closest('.tab-btn');

                if (!btn) return;

                // Get tab name from ID (tab-basic -> basic)
                const tabName = btn.id.replace('tab-', '');

                // Reset all tabs
                document.querySelectorAll('.tab-btn').forEach(b => {
                    b.classList.remove('border-primary-500', 'text-primary-600');
                    b.classList.add('border-transparent', 'text-text-secondary');
                });

                document.querySelectorAll('.tab-panel').forEach(panel => {
                    panel.classList.add('hidden');
                });

                // Activate selected
                btn.classList.remove('border-transparent', 'text-text-secondary');
                btn.classList.add('border-primary-500', 'text-primary-600');

                const panel = document.getElementById('panel-' + tabName);
                if (panel) {
                    panel.classList.remove('hidden');
                }
            });
        }
    });
</script>
@endsection

@section('scripts')
<script>
    function switchTab(tabName) {
        // Hide all panels
        document.querySelectorAll('.tab-panel').forEach(panel => {
            panel.classList.add('hidden');
        });

        // Show selected panel
        document.getElementById('panel-' + tabName).classList.remove('hidden');

        // Reset all buttons
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.remove('border-primary-500', 'text-primary-600');
            btn.classList.add('border-transparent', 'text-text-secondary');
        });

        // Highlight selected button
        const activeBtn = document.getElementById('tab-' + tabName);
        activeBtn.classList.remove('border-transparent', 'text-text-secondary');
        activeBtn.classList.add('border-primary-500', 'text-primary-600');
    }

    // Initialize first tab
    document.addEventListener('DOMContentLoaded', function() {
        switchTab('basic');
    });
</script>
@endsection