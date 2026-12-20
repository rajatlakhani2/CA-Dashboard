@extends('layouts.app')

@section('header', 'Mail tracker')

@section('content')
<div class="mx-auto max-w-5xl space-y-4">
    @include('mail._tabs', ['view' => null])

    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Connected mailboxes</h2>
        <ul class="divide-y divide-slate-100 text-sm">
        @forelse($accounts as $a)
            <li class="flex flex-wrap items-center gap-3 p-4">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-slate-900">{{ $a->email }} <span class="ml-1 rounded px-1.5 py-0.5 text-[11px] {{ $a->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $a->is_active ? 'Reading every 10 min' : 'Paused' }}</span></p>
                    <p class="text-xs text-slate-500">{{ $a->host }} · last read {{ $a->last_synced_at ? $a->last_synced_at->timezone('Asia/Kolkata')->format('d M, g:i A') : 'never' }} · {{ $a->messages()->count() }} mails tracked @if($a->sent_folder)· sent folder “{{ $a->sent_folder }}”@endif</p>
                    @if($a->last_error)<p class="mt-1 text-xs text-rose-700">⚠ {{ $a->last_error }}</p>@endif
                </div>
                <form method="POST" action="{{ route('mail.accounts.sync', $a) }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold">Read now</button></form>
                <form method="POST" action="{{ route('mail.accounts.toggle', $a) }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold">{{ $a->is_active ? 'Pause' : 'Resume' }}</button></form>
                <form method="POST" action="{{ route('mail.accounts.destroy', $a) }}" onsubmit="return confirm('Disconnect {{ $a->email }}? Tracked mails are removed from the dashboard; nothing is deleted from the mailbox.')">@csrf @method('DELETE')<button class="text-xs font-semibold text-rose-700 hover:underline">Disconnect</button></form>
            </li>
        @empty
            <li class="p-6 text-center text-slate-500">No mailbox connected yet.</li>
        @endforelse
        </ul>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-4">
        <h2 class="text-base font-bold text-slate-900">Connect a mailbox</h2>
        <div class="mt-2 grid gap-4 md:grid-cols-2">
            <div class="text-sm text-slate-600">
                <p class="font-semibold text-slate-800">Gmail</p>
                <ol class="mt-1 list-decimal space-y-0.5 pl-5">
                    <li>Google Account → Security → turn on <b>2-Step Verification</b>.</li>
                    <li>Open <b>myaccount.google.com/apppasswords</b>, name it “CA Dashboard”, copy the 16 letters.</li>
                    <li>Enter your Gmail address and those 16 letters here.</li>
                </ol>
                <p class="mt-3 font-semibold text-slate-800">Office / hosting mail (cPanel, webmail)</p>
                <p>Enter the address and its normal mailbox password. The server is usually <b>mail.yourdomain</b>, port 993.</p>
                <p class="mt-3 font-semibold text-slate-800">Microsoft 365 / Outlook.com</p>
                <p>Needs a one-time Microsoft approval – coming next.</p>
                <p class="mt-3 text-xs">The dashboard only <b>reads</b>: nothing is marked as read, moved or deleted in your mailbox. The password is stored encrypted. Only partners can see the mail tracker.</p>
            </div>
            <form method="POST" action="{{ route('mail.accounts.store') }}" class="space-y-3" x-data="{ adv: false, busy: false }" @submit="busy = true">
                @csrf
                <label class="block text-xs font-semibold text-slate-600">E-mail address<input type="email" name="email" required value="{{ old('email') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm" placeholder="you@gmail.com"></label>
                <label class="block text-xs font-semibold text-slate-600">App Password / mailbox password<input type="password" name="password" required autocomplete="new-password" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="block text-xs font-semibold text-slate-600">Read mails from the last
                    <select name="first_days" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">@foreach([7 => '7 days', 30 => '30 days', 90 => '3 months', 180 => '6 months'] as $d => $l)<option value="{{ $d }}" @selected($d === 30)>{{ $l }}</option>@endforeach</select></label>
                <button type="button" class="text-xs text-slate-500 underline" @click="adv = !adv">Mail server settings</button>
                <div x-show="adv" x-cloak class="grid grid-cols-3 gap-2">
                    <label class="col-span-2 block text-xs font-semibold text-slate-600">IMAP server<input name="host" value="{{ old('host') }}" placeholder="auto" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="block text-xs font-semibold text-slate-600">Port<input name="port" type="number" value="{{ old('port', 993) }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                </div>
                <button class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50" :disabled="busy" x-text="busy ? 'Connecting and reading…' : 'Connect'">Connect</button>
            </form>
        </div>
    </section>
</div>
@endsection
