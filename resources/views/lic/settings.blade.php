@extends('layouts.app')

@section('header', 'LIC Agency')

@php $inr = fn ($v, $d = 0) => \App\Services\Lic\LicReminders::inr((float) $v, $d); @endphp

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    @include('lic._tabs')

    {{-- read bills --}}
    <section class="grid gap-5 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-base font-bold text-slate-900">Read bills from Gmail</h2>
            <p class="mt-1 text-sm text-slate-600">Every day at the hour below, the commission bill mails from <i>automailer.sdc@licindia.com</i> and the “Policy Number … allotted” mails are read, and new bills are added.</p>
            <p class="mt-2 text-sm">
                @if($lastSync)Last read: {{ \Carbon\Carbon::parse($lastSync)->timezone('Asia/Kolkata')->format('d M Y, g:i A') }} – {{ $lastSyncMessage }}@else<span class="text-slate-500">Not read yet.</span>@endif
            </p>
            <form method="POST" action="{{ route('lic.sync') }}" class="mt-3">@csrf
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" @disabled(! ($s['lic_gmail_user'] && $hasPassword))>Read Gmail now</button>
            </form>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-base font-bold text-slate-900">Or upload bill PDFs</h2>
            <p class="mt-1 text-sm text-slate-600">Commission bill PDFs, or one ZIP of them. Bills already saved are skipped.</p>
            <form method="POST" action="{{ route('lic.upload') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-center gap-2">@csrf
                <input type="file" name="files[]" multiple accept=".pdf,.zip" required class="text-sm">
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Upload</button>
            </form>
        </div>
    </section>

    {{-- settings --}}
    <form method="POST" action="{{ route('lic.settings.save') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
        @csrf
        <h2 class="text-base font-bold text-slate-900">Settings</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Agent code(s) <span class="text-xs font-normal text-slate-500">comma-separated, e.g. LIC02495839</span>
                <input name="lic_agent_codes" value="{{ $s['lic_agent_codes'] }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Agent name
                <input name="lic_agent_name" value="{{ $s['lic_agent_name'] }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Name at the end of reminders
                <input name="lic_sender_name" value="{{ $s['lic_sender_name'] }}" placeholder="e.g. Priya Rajpopat, LIC Agent" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Gmail address the bills come to
                <input name="lic_gmail_user" type="email" value="{{ $s['lic_gmail_user'] }}" placeholder="name@gmail.com" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">Gmail App Password
                <span class="text-xs font-normal text-slate-500">Not the Gmail password. In that Google account: Security → 2-Step Verification (on) → App passwords → create one named “CA Dashboard” and paste the 16 letters here. It is stored encrypted. @if($hasPassword)<b>One is saved</b> – leave blank to keep it.@endif</span>
                <input name="lic_gmail_app_password" type="password" autocomplete="new-password" placeholder="{{ $hasPassword ? '•••• •••• •••• ••••' : 'abcd efgh ijkl mnop' }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
                @if($hasPassword)<label class="flex items-center gap-2 text-xs font-normal text-slate-600"><input type="checkbox" name="forget_password" value="1"> Remove the saved App Password</label>@endif
            </label>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                <input type="checkbox" name="lic_sync_enabled" value="1" @checked($s['lic_sync_enabled'] === '1') class="h-4 w-4"> Read Gmail every day at
                <select name="lic_sync_hour" class="rounded-lg border border-slate-300 px-2 py-1 font-normal">@for($h = 0; $h < 24; $h++)<option value="{{ $h }}" @selected((int) $s['lic_sync_hour'] === $h)>{{ sprintf('%02d:00', $h) }}</option>@endfor</select>
            </label>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                <input type="checkbox" name="lic_digest_enabled" value="1" @checked($s['lic_digest_enabled'] === '1') class="h-4 w-4"> Send me the day’s list on WhatsApp at
                <select name="lic_digest_hour" class="rounded-lg border border-slate-300 px-2 py-1 font-normal">@for($h = 0; $h < 24; $h++)<option value="{{ $h }}" @selected((int) $s['lic_digest_hour'] === $h)>{{ sprintf('%02d:00', $h) }}</option>@endfor</select>
            </label>
            @unless($digestReady)<p class="text-xs text-amber-700 sm:col-span-2">Your own WhatsApp number is not set yet: Settings → Automations & reminders → “Your WhatsApp number”.</p>@endunless
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Grace period (days) <span class="text-xs font-normal text-slate-500">yearly, half-yearly, quarterly</span>
                <input name="lic_grace_days" type="number" min="0" max="90" value="{{ $s['lic_grace_days'] }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Grace period for monthly (days)
                <input name="lic_grace_days_monthly" type="number" min="0" max="60" value="{{ $s['lic_grace_days_monthly'] }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Remind this many days before the due date
                <input name="lic_remind_days_before" type="number" min="0" max="60" value="{{ $s['lic_remind_days_before'] }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
        </div>
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save settings</button>
    </form>

    {{-- problems --}}
    @if($failed->isNotEmpty())
    <section class="rounded-2xl border border-rose-200 bg-rose-50 p-5">
        <h2 class="text-base font-bold text-rose-800">PDFs that could not be read ({{ $failed->count() }})</h2>
        <ul class="mt-2 space-y-1 text-sm text-rose-800">
            @foreach($failed as $f)<li>{{ $f->created_at->format('d M Y') }} · {{ $f->file_name }} – {{ $f->message }}</li>@endforeach
        </ul>
    </section>
    @endif
    @php $checks = $bills->filter(fn ($b) => $b->issues); @endphp
    @if($checks->isNotEmpty())
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
        <h2 class="text-base font-bold text-amber-900">Bills to check</h2>
        <ul class="mt-2 space-y-1 text-sm text-amber-900">@foreach($checks as $b)<li>{{ $b->label() }} – {{ implode(' ', $b->issues) }}</li>@endforeach</ul>
    </section>
    @endif

    {{-- bills --}}
    <section class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-3">
            <h2 class="text-base font-bold text-slate-900">Commission bills saved ({{ $bills->count() }})</h2>
            <form method="POST" action="{{ route('lic.rebuild') }}" class="ml-auto">@csrf
                <button class="text-xs font-semibold text-slate-600 hover:underline">Work out modes &amp; policyholders again</button>
            </form>
        </div>
        <div class="max-h-[480px] overflow-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="sticky top-0 bg-slate-50 text-left text-xs text-slate-500"><tr><th class="px-3 py-2">Bill</th><th class="px-3 py-2">Processed on</th><th class="px-3 py-2 text-right">Premium</th><th class="px-3 py-2 text-right">Commission</th><th class="px-3 py-2 text-right">Bonus</th><th class="px-3 py-2 text-right">TDS</th><th class="px-3 py-2 text-right">Net paid</th><th class="px-3 py-2">From</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($bills as $b)
                    <tr><td class="px-3 py-2">{{ $b->label() }}</td><td class="px-3 py-2">{{ $b->processed_on?->format('d-m-Y') }}</td><td class="px-3 py-2 text-right">{{ $inr($b->total_premium) }}</td><td class="px-3 py-2 text-right">{{ $inr($b->total_commission, 2) }}</td><td class="px-3 py-2 text-right">{{ $b->bonus ? $inr($b->bonus, 2) : '' }}</td><td class="px-3 py-2 text-right">{{ $inr($b->tds) }}</td><td class="px-3 py-2 text-right">{{ $b->net_payable !== null ? $inr($b->net_payable) : '' }}</td><td class="px-3 py-2 text-xs text-slate-500">{{ $b->source === 'gmail' ? 'Gmail' : 'Upload' }}</td></tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">No bills yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
