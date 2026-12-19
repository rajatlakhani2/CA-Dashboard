@extends('layouts.app')

@section('header', 'WhatsApp bot')

@section('content')
<div class="mx-auto max-w-6xl space-y-5">
    <a href="{{ route('settings.automations') }}" class="text-sm text-slate-500 underline">← Automations</a>
    @if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>@endif

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-2">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-xl font-bold text-slate-900">🤖 WhatsApp bot</h1>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $enabled ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700' }}">{{ $enabled ? 'On' : 'Off' }}</span>
                <div class="ml-auto flex gap-2">
                    <form method="POST" action="{{ route('settings.whatsapp-bot.connect') }}">@csrf
                        <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50" @disabled(! $gatewayReady)>{{ $enabled ? 'Reconnect' : 'Switch on' }}</button></form>
                    @if($enabled)<form method="POST" action="{{ route('settings.whatsapp-bot.disconnect') }}">@csrf<button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Switch off</button></form>@endif
                </div>
            </div>
            @unless($gatewayReady)<p class="mt-2 text-sm text-rose-700">First connect GREEN-API in <a class="underline" href="{{ route('settings.automations') }}">Automations → Your WhatsApp number</a>.</p>@endunless
            @unless($aiReady)<p class="mt-2 text-sm text-amber-700">Tip: add the free Gemini key (Automations → AI writing) so the bot understands free typing. Without it only fixed words work: <i>today, pending, done 12, task …</i></p>@endunless
            <ul class="mt-4 space-y-1.5 text-sm text-slate-700">
                <li><b>You:</b> open WhatsApp → your own chat (“Message yourself”) and type. The bot answers in the same chat.</li>
                <li><b>Staff:</b> send a WhatsApp to the bot number from the mobile saved in their profile. Unknown numbers are ignored.</li>
                <li>Anything that adds or changes data is shown first – it is saved only after you reply <b>yes</b>.</li>
                <li>Only these chats are read: your own chat and messages from your team's saved mobiles. Your other WhatsApp chats are not stored.</li>
            </ul>
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-bold text-slate-900">Try typing</h2>
            <ul class="mt-2 space-y-1 text-sm text-slate-700">
                <li>help</li><li>today</li><li>pending</li><li>done 12</li>
                <li>task GST 3B Shah Traders by 20 Dec, high</li>
                <li>meeting with Mehul Shah tomorrow 3 pm</li>
                <li>remind me 25 Dec renew DSC</li>
                <li>note Shah Traders: bank statements received</li>
                <li>bill Shah Traders 15000 audit fee</li>
                <li>what is due this week?</li>
                <li>client Shah Traders</li>
            </ul>
            <h2 class="mt-4 text-sm font-bold text-slate-900">Who can use it</h2>
            <ul class="mt-1 space-y-0.5 text-xs text-slate-600">
                @foreach($users as $u)<li>{{ $u->name }} – {{ $u->mobile ?: 'no mobile saved (cannot use)' }}</li>@endforeach
            </ul>
        </section>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 p-4 text-base font-bold text-slate-900">Conversation</h2>
        <div class="divide-y divide-slate-100">
            @forelse($messages as $m)
                <div class="flex gap-3 p-3 {{ $m->direction === 'out' ? 'bg-emerald-50/40' : '' }}">
                    <div class="w-32 shrink-0 text-xs text-slate-500">{{ $m->created_at->timezone('Asia/Kolkata')->format('d M, g:i A') }}<br>{{ $m->direction === 'in' ? ($m->user->name ?? '—') : '🤖 Bot' }}</div>
                    <div class="min-w-0 flex-1 whitespace-pre-wrap text-sm text-slate-800">{{ $m->text }}</div>
                    <div class="w-28 shrink-0 text-right text-xs">
                        @if($m->status)<span class="rounded-full px-2 py-0.5 font-semibold {{ ['saved' => 'bg-emerald-100 text-emerald-800', 'asked' => 'bg-amber-100 text-amber-800', 'error' => 'bg-rose-100 text-rose-800', 'cancelled' => 'bg-slate-100 text-slate-600'][$m->status] ?? 'bg-slate-100 text-slate-600' }}">{{ $m->status }}</span>@endif
                        @if($m->direction === 'out' && ($url = $m->subjectUrl()))<a href="{{ $url }}" class="mt-1 block font-semibold text-blue-700 hover:underline">Open →</a>@endif
                    </div>
                </div>
            @empty
                <p class="p-6 text-center text-sm text-slate-500">No messages yet. Switch the bot on and send “help” on WhatsApp.</p>
            @endforelse
        </div>
    </section>
    {{ $messages->links() }}
</div>
@endsection
