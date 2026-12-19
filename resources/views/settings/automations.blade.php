@extends('layouts.app')

@section('header', 'Automations')

@php
    $types = [
        'daily_digest' => 'Daily summary',
        'morning_brief' => 'Morning brief',
        'payment_reminder' => 'Payment reminder',
        'document_request' => 'Document request',
        'weekly_summary' => 'Weekly summary',
    ];
    $hour = fn ($h) => \Carbon\Carbon::createFromTime((int) $h)->format('g A');
@endphp

@section('content')
<div class="mx-auto flex w-full max-w-5xl flex-col gap-5" data-page="automations">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('settings.index') }}" class="text-sm text-indigo-700 underline">← Settings</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Automations</h1>
            <p class="mt-1 text-sm text-slate-600">Messages the app sends for you. Client messages start switched off. Times are India time. Each message is sent once only.</p>
        </div>
    </div>

    @unless($whatsappReady)
    <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        @if($personalWhatsappReady ?? false)
        <strong>Your own WhatsApp is connected</strong> (daily summary and meeting reminders, via GREEN-API). WhatsApp to <strong>staff and clients</strong> still needs the Meta WhatsApp API keys in the server’s <code>.env</code>.
        @else
        <strong>WhatsApp isn’t connected yet.</strong> For your own reminders, use the free 5-minute setup in <strong>Daily summary to you</strong> below. WhatsApp to staff and clients needs the Meta WhatsApp API keys in the server’s <code>.env</code>.
        @endif
    </div>
    @endunless
    @unless($mailReady)
    <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <strong>Email isn’t connected yet.</strong> The server is set to log emails instead of sending them. Set the <code>MAIL_*</code> values in <code>.env</code> to your cPanel email account so emails actually go out.
    </div>
    @endunless

    <form method="POST" action="{{ route('settings.automations.update') }}" class="flex flex-col gap-4">
        @csrf @method('PUT')

        {{-- WhatsApp limit --}}
        @php $limitOn = $settings['whatsapp_only_to'] !== ''; @endphp
        <section class="rounded-2xl border-2 {{ $limitOn ? 'border-indigo-300 bg-indigo-50/60' : 'border-slate-200 bg-white' }} p-5" x-data="{ on: {{ $limitOn ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-900">Who can receive automatic WhatsApp</h2>
                    <p class="mt-1 text-sm text-slate-600">While this is on, automatic WhatsApp messages (morning briefs, client reminders, the old task reminders and new-task alerts) go <strong>only</strong> to the numbers below. Staff and clients get nothing on WhatsApp. Emails are not affected. WhatsApp you send yourself with a button still works.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <input type="checkbox" name="whatsapp_limit" value="1" x-model="on" class="h-5 w-5 rounded border-slate-300 text-indigo-600"> Only these numbers
                </label>
            </div>
            <label class="mt-3 flex flex-wrap items-center gap-2 text-sm text-slate-700" x-show="on">Numbers
                <input type="text" name="whatsapp_only_to" value="{{ old('whatsapp_only_to', $limitOn ? $settings['whatsapp_only_to'] : auth()->user()->mobile) }}"
                    placeholder="919876543210" class="min-h-10 w-72 max-w-full rounded-lg border border-slate-300 bg-white px-3">
                <span class="text-slate-500">with country code, comma-separated</span>
            </label>
            @error('whatsapp_only_to')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        {{-- Live connection check --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5" x-data="{ busy: false, checks: null, err: '',
            async run() { this.busy = true; this.err = '';
                try { const r = await fetch(@js(route('settings.automations.check')), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                      const j = await r.json(); this.checks = j.checks || null; if (!j.checks) this.err = j.message || 'Check failed.'; }
                catch (e) { this.err = 'Check failed. Try again.'; }
                this.busy = false; } }">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Check connections</h2>
                    <p class="text-sm text-slate-600">Tests WhatsApp and AI writing live, right now. Save your changes first.</p>
                </div>
                <button type="button" class="min-h-11 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60" @click="run()" :disabled="busy" x-text="busy ? 'Checking…' : 'Check now'">Check now</button>
            </div>
            <p class="mt-2 text-sm text-red-700" x-show="err" x-text="err"></p>
            <ul class="mt-3 divide-y divide-slate-100" x-show="checks" x-cloak>
                <template x-for="c in checks || []" :key="c.name">
                    <li class="flex items-start gap-3 py-2.5 text-sm">
                        <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs font-bold"
                              :class="c.ok === true ? 'bg-emerald-100 text-emerald-700' : (c.ok === false ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-500')"
                              x-text="c.ok === true ? '✓' : (c.ok === false ? '✗' : '–')"></span>
                        <span class="min-w-0"><span class="block font-semibold text-slate-900" x-text="c.name"></span><span class="block text-slate-600" x-text="c.detail"></span></span>
                    </li>
                </template>
            </ul>
        </section>

        {{-- Your number + daily summary --}}
        <section class="rounded-2xl border-2 border-indigo-300 bg-indigo-50/60 p-5" x-data="{ on: {{ $settings['auto_daily_digest'] === '1' ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-900">Daily summary to you</h2>
                    <p class="mt-1 text-sm text-slate-600">Every morning on WhatsApp (and email): meetings today, overdue and due-today tasks, high-priority tasks, filings due in 3 days, your personal renewals for the next 7 days, DSCs expiring, who is on leave and the billing queue.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <input type="checkbox" name="auto_daily_digest" value="1" x-model="on" class="h-5 w-5 rounded border-slate-300 text-indigo-600"> On
                </label>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-3 text-sm text-slate-700">
                <label class="flex items-center gap-2">Every day at
                    <select name="auto_daily_digest_hour" class="min-h-10 rounded-lg border border-slate-300 bg-white px-2">
                        @for($h = 5; $h <= 12; $h++)<option value="{{ $h }}" @selected((int) $settings['auto_daily_digest_hour'] === $h)>{{ $hour($h) }}</option>@endfor
                    </select>
                </label>
                <label class="flex flex-wrap items-center gap-2">Your WhatsApp number
                    <input type="text" name="meeting_whatsapp_to" value="{{ old('meeting_whatsapp_to', $meetingWhatsappTo ?? auth()->user()->mobile) }}"
                        placeholder="918655235466" class="min-h-10 w-52 max-w-full rounded-lg border border-slate-300 bg-white px-3">
                </label>
            </div>
            <p class="mt-2 text-xs text-slate-500">This number also gets every client-meeting reminder on WhatsApp. Staff never get these on WhatsApp.</p>
            <div class="mt-4 rounded-xl border {{ ($personalWhatsappReady ?? false) ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-white' }} p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-slate-900">Connect WhatsApp for your own reminders (free, 5 minutes)</h3>
                    @if($personalWhatsappReady ?? false)<span class="rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-bold text-white">Connected</span>@endif
                </div>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-slate-700">
                    <li>Sign up free at <a href="https://console.green-api.com" target="_blank" rel="noopener" class="font-semibold text-indigo-700 underline">console.green-api.com</a> and create an instance on the free <strong>Developer</strong> plan.</li>
                    <li>Scan its QR code from WhatsApp → <em>Linked devices</em> on the phone that should <strong>send</strong> the reminders. Best: your office WhatsApp number, so reminders arrive on your personal number with a notification.</li>
                    <li>Copy <strong>apiUrl</strong>, <strong>idInstance</strong> and <strong>apiTokenInstance</strong> into the boxes below, click <strong>Save automations</strong>, then <strong>Send today’s summary now</strong>.</li>
                </ol>
                <div class="mt-3 grid gap-3 text-sm text-slate-700 sm:grid-cols-3">
                    <label class="flex flex-col gap-1">apiUrl
                        <input type="text" name="greenapi_url" value="{{ old('greenapi_url', $settings['greenapi_url']) }}" autocomplete="off" placeholder="https://7103.api.greenapi.com" class="min-h-10 rounded-lg border border-slate-300 bg-white px-3">
                    </label>
                    <label class="flex flex-col gap-1">idInstance
                        <input type="text" name="greenapi_instance" value="{{ old('greenapi_instance', $settings['greenapi_instance']) }}" autocomplete="off" inputmode="numeric" placeholder="7103123456" class="min-h-10 rounded-lg border border-slate-300 bg-white px-3">
                    </label>
                    <label class="flex flex-col gap-1">apiTokenInstance
                        <input type="password" name="greenapi_token" value="{{ old('greenapi_token', $settings['greenapi_token']) }}" autocomplete="off" placeholder="paste token" class="min-h-10 rounded-lg border border-slate-300 bg-white px-3">
                    </label>
                </div>
                @foreach(['greenapi_url', 'greenapi_instance', 'greenapi_token'] as $f)@error($f)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror @endforeach
                <p class="mt-2 text-xs text-slate-500">Used only for messages to your own number (daily summary and meeting reminders). WhatsApp to staff and clients is unchanged. Keep the sending phone connected to the internet.</p>
            </div>
            @error('meeting_whatsapp_to')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @if($preview['daily_digest'])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-indigo-700">Preview today’s summary</summary>
                <pre class="mt-2 whitespace-pre-wrap rounded-xl bg-white p-4 font-sans text-sm text-slate-800">{{ $preview['daily_digest'] }}</pre>
            </details>
            @endif
        </section>

        {{-- WhatsApp bot --}}
        <section class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold text-slate-900">🤖 WhatsApp bot</h2>
                @if(\App\Services\WhatsApp\WaBotSettings::enabled())<span class="rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-bold text-white">On</span>@endif
            </div>
            <p class="mt-1 text-sm text-slate-600">Type on WhatsApp – “task GST 3B for Shah Traders by 20 Dec”, “today”, “done 12” – and the dashboard is updated; the bot replies with what it saved.</p>
            <a href="{{ route('settings.whatsapp-bot') }}" class="mt-2 inline-block text-sm font-semibold text-emerald-800 underline">Set up the bot and see the conversation →</a>
        </section>

        {{-- AI writing assistant --}}
        <section class="rounded-2xl border border-violet-200 bg-violet-50/50 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold text-slate-900">✨ AI writing assistant</h2>
                @if($aiConnected ?? false)<span class="rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-bold text-white">Connected</span>@endif
            </div>
            <p class="mt-1 text-sm text-slate-600">Drafts and rewrites WhatsApp messages (monthly reminders, meeting reminders) in English or ગુજરાતી, in the tone you pick. You always check the message before it is sent.</p>
            <div class="mt-3 grid gap-3 text-sm text-slate-700 sm:grid-cols-3">
                <label class="flex flex-col gap-1">AI service
                    <select name="ai_provider" class="min-h-10 rounded-lg border border-slate-300 bg-white px-2">
                        <option value="gemini" @selected(($settings['ai_provider'] ?? 'gemini') === 'gemini')>Google Gemini – free key</option>
                        <option value="anthropic" @selected(($settings['ai_provider'] ?? '') === 'anthropic')>Claude (Anthropic) – paid</option>
                        <option value="openai" @selected(($settings['ai_provider'] ?? '') === 'openai')>OpenAI API – paid</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1">API key
                    <input type="password" name="ai_api_key" value="" autocomplete="new-password" placeholder="{{ filled($settings['ai_api_key'] ?? '') ? '•••••••• saved – type to replace' : 'paste your key' }}" class="min-h-10 rounded-lg border border-slate-300 bg-white px-3">
                    @if(filled($settings['ai_api_key'] ?? ''))<span class="flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" name="ai_api_key_remove" value="1"> Remove saved key</span>@endif
                </label>
                <label class="flex flex-col gap-1">Model <span class="text-xs text-slate-500">(optional)</span>
                    <input type="text" name="ai_model" value="{{ old('ai_model', $settings['ai_model'] ?? '') }}" autocomplete="off" placeholder="leave blank for the default" class="min-h-10 rounded-lg border border-slate-300 bg-white px-3">
                </label>
            </div>
            <div class="mt-3 rounded-xl border border-violet-200 bg-white p-3 text-sm text-slate-700">
                <p class="font-semibold text-slate-900">Free, without any key: use ChatGPT</p>
                <p class="mt-0.5">Next to every “✨ AI” button there is <strong>Free ChatGPT ↗</strong>. It opens chatgpt.com with the request already typed; copy ChatGPT’s reply and press <strong>Paste reply</strong>.</p>
                <p class="mt-2 font-semibold text-slate-900">Free one-click AI inside the app: Google Gemini</p>
                <ol class="mt-0.5 list-decimal pl-5">
                    <li>Open <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener" class="font-semibold text-violet-700 underline">aistudio.google.com/apikey</a> and sign in with your Google account.</li>
                    <li>Click <strong>Create API key</strong> (no card needed) and copy it (starts with “AIza”).</li>
                    <li>Choose “Google Gemini – free key” above, paste the key, click <strong>Save automations</strong>.</li>
                </ol>
                <p class="mt-1 text-xs text-slate-500">Google’s free tier has daily limits that are far above a firm’s reminder drafting.</p>
            </div>
        </section>

        {{-- Morning brief --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5" x-data="{ on: {{ $settings['auto_morning_brief'] === '1' ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-900">Morning WhatsApp to each staff member</h2>
                    <p class="mt-1 text-sm text-slate-600">Their overdue items and what’s due today, from the Action inbox. Nobody gets a message on a day with nothing to do. When this is on, it replaces the old morning task reminder.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <input type="checkbox" name="auto_morning_brief" value="1" x-model="on" class="h-5 w-5 rounded border-slate-300 text-indigo-600"> On
                </label>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-slate-700">
                <label class="flex items-center gap-2">Send at
                    <select name="auto_morning_brief_hour" class="min-h-10 rounded-lg border border-slate-300 bg-white px-2">
                        @for($h = 5; $h <= 12; $h++)<option value="{{ $h }}" @selected((int) $settings['auto_morning_brief_hour'] === $h)>{{ $hour($h) }}</option>@endfor
                    </select>
                </label>
            </div>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-indigo-700">Preview your own brief for today</summary>
                <pre class="mt-2 whitespace-pre-wrap rounded-xl bg-slate-50 p-4 font-sans text-sm text-slate-800">{{ $preview['morning_brief'] }}</pre>
            </details>
        </section>

        {{-- Payment reminders --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-900">Payment reminders to clients</h2>
                    <p class="mt-1 text-sm text-slate-600">WhatsApp and email to the client when an unpaid invoice reaches each of these days past its due date. One message per stage.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <input type="checkbox" name="auto_payment_reminders" value="1" @checked($settings['auto_payment_reminders'] === '1') class="h-5 w-5 rounded border-slate-300 text-indigo-600"> On
                </label>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-slate-700">
                <label class="flex items-center gap-2">Days overdue
                    <input type="text" name="auto_payment_reminder_days" value="{{ old('auto_payment_reminder_days', $settings['auto_payment_reminder_days']) }}" class="min-h-10 w-32 rounded-lg border border-slate-300 bg-white px-3" aria-describedby="days-help">
                </label>
                <span id="days-help" class="text-slate-500">e.g. 7,15,30</span>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-slate-700">{{ $counts['payment_reminder'] }} invoice(s) would get a reminder now</span>
            </div>
            @error('auto_payment_reminder_days')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @if($preview['payment_reminder'])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-indigo-700">Preview a reminder</summary>
                <pre class="mt-2 whitespace-pre-wrap rounded-xl bg-slate-50 p-4 font-sans text-sm text-slate-800">{{ $preview['payment_reminder'] }}</pre>
            </details>
            @endif
        </section>

        {{-- Document requests --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-900">Document requests to clients</h2>
                    <p class="mt-1 text-sm text-slate-600">Before a filing is due, ask the client for the documents still missing from that service’s checklist.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <input type="checkbox" name="auto_document_requests" value="1" @checked($settings['auto_document_requests'] === '1') class="h-5 w-5 rounded border-slate-300 text-indigo-600"> On
                </label>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-slate-700">
                <label class="flex items-center gap-2">Days before the due date
                    <input type="number" name="auto_document_request_days" min="1" max="30" value="{{ old('auto_document_request_days', $settings['auto_document_request_days']) }}" class="min-h-10 w-20 rounded-lg border border-slate-300 bg-white px-3">
                </label>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-slate-700">{{ $counts['document_request'] }} request(s) would go out today</span>
            </div>
            @if($preview['document_request'])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-indigo-700">Preview a request</summary>
                <pre class="mt-2 whitespace-pre-wrap rounded-xl bg-slate-50 p-4 font-sans text-sm text-slate-800">{{ $preview['document_request'] }}</pre>
            </details>
            @endif
            <p class="mt-3 text-sm text-slate-600">Client messages go out at
                <select name="auto_client_hour" class="min-h-9 rounded-lg border border-slate-300 bg-white px-2" aria-label="Time for client messages">
                    @for($h = 9; $h <= 19; $h++)<option value="{{ $h }}" @selected((int) $settings['auto_client_hour'] === $h)>{{ $hour($h) }}</option>@endfor
                </select>
                every day, for both payment reminders and document requests.</p>
        </section>

        {{-- Weekly summary --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold text-slate-900">Weekly summary email to partners</h2>
                    <p class="mt-1 text-sm text-slate-600">Every Monday: filings done and overdue, money billed, collected and outstanding, biggest overdue clients, and who is overloaded.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <input type="checkbox" name="auto_weekly_summary" value="1" @checked($settings['auto_weekly_summary'] === '1') class="h-5 w-5 rounded border-slate-300 text-indigo-600"> On
                </label>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-slate-700">
                <label class="flex items-center gap-2">Monday at
                    <select name="auto_weekly_summary_hour" class="min-h-10 rounded-lg border border-slate-300 bg-white px-2">
                        @for($h = 6; $h <= 12; $h++)<option value="{{ $h }}" @selected((int) $settings['auto_weekly_summary_hour'] === $h)>{{ $hour($h) }}</option>@endfor
                    </select>
                </label>
            </div>
            @if($preview['weekly_summary'])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-indigo-700">Preview this week’s summary</summary>
                <pre class="mt-2 whitespace-pre-wrap rounded-xl bg-slate-50 p-4 font-sans text-sm text-slate-800">{{ $preview['weekly_summary'] }}</pre>
            </details>
            @endif
        </section>

        <div class="flex justify-end">
            <button type="submit" class="min-h-11 rounded-xl bg-indigo-600 px-6 text-sm font-semibold text-white hover:bg-indigo-700">Save automations</button>
        </div>
    </form>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Send yourself a test</h2>
                <p class="mt-1 text-sm text-slate-600">Send today’s summary to your number and email now, or the staff morning brief to your own WhatsApp ({{ auth()->user()->mobile ?: 'no mobile saved' }}).</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('settings.automations.test-digest') }}">
                    @csrf
                    <button type="submit" class="min-h-11 rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700">Send today’s summary now</button>
                </form>
                <form method="POST" action="{{ route('settings.automations.test-brief') }}">
                    @csrf
                    <button type="submit" class="min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 hover:border-slate-400">Send test brief</button>
                </form>
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="text-lg font-bold text-slate-900">Clients who don’t get automatic messages</h2>
        <p class="mt-1 text-sm text-slate-600">Turn reminders off for a client from the <strong>Client first</strong> dashboard layout.</p>
        @forelse($optedOut as $c)
            <span class="mr-2 mt-2 inline-block rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-800">{{ $c->name }}</span>
        @empty
            <p class="mt-2 text-sm text-slate-600">None – all clients can receive automatic messages.</p>
        @endforelse
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="text-lg font-bold text-slate-900">Recent automatic messages</h2>
        @if($log->isEmpty())
            <p class="mt-2 text-sm text-slate-600">Nothing sent yet.</p>
        @else
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs uppercase tracking-wide text-slate-600">
                    <tr><th class="py-2 pr-4">When</th><th class="py-2 pr-4">Type</th><th class="py-2 pr-4">To</th><th class="py-2 pr-4">About</th><th class="py-2">Result</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($log as $l)
                    <tr>
                        <td class="py-2 pr-4 whitespace-nowrap text-slate-700">{{ $l->updated_at->timezone(\App\Support\AutomationSettings::TIMEZONE)->format('d M, g:i A') }}</td>
                        <td class="py-2 pr-4 text-slate-900">{{ $types[$l->type] ?? $l->type }} · {{ $l->channel === 'email' ? 'Email' : 'WhatsApp' }}</td>
                        <td class="py-2 pr-4 text-slate-700">{{ $l->recipient }}</td>
                        <td class="py-2 pr-4 text-slate-700">{{ $l->subject_label }}</td>
                        <td class="py-2">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $l->status === 'sent' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-700' }}" title="{{ $l->detail }}">{{ $l->status === 'sent' ? 'Sent' : 'Failed' }}</span>
                            @if($l->detail)<span class="block text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($l->detail, 90) }}</span>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
</div>
@endsection
