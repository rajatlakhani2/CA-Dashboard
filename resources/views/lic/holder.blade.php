@extends('layouts.app')

@section('header', 'LIC Agency')

@php
    $inr = fn ($v, $d = 0) => $v === null ? '–' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
    $pct = fn ($v) => $v === null ? '–' : number_format($v, 2).'%';
    $wa = $holder->whatsappNumber();
@endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5" x-data="licRemind(@js($reminders))" x-init="init()">
    @include('lic._tabs')

    {{-- who --}}
    <section class="flex flex-wrap items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5">
        <div class="min-w-0 flex-1">
            <h1 class="text-xl font-bold text-slate-900">{{ $holder->displayName() }}</h1>
            @if($holder->other_names)<p class="text-xs text-slate-500">Also on LIC bills as: {{ collect($holder->other_names)->map(fn ($n) => \App\Services\Lic\LicPolicyholderName::readable($n))->implode(' · ') }}</p>@endif
            <p class="mt-1 text-sm text-slate-600">
                @if($holder->mobile){{ $holder->mobile }}@else<span class="text-amber-700">No mobile saved</span>@endif
                @if($holder->email) · {{ $holder->email }}@endif
                @if($holder->dob) · Born {{ $holder->dob->format('d M Y') }} ({{ $holder->dob->age }} yrs)@endif
                @if($holder->city) · {{ $holder->city }}@endif
            </p>
            @if($holder->address)<p class="text-sm text-slate-500">{{ $holder->address }}</p>@endif
            <p class="mt-1 text-xs text-slate-500">Reminders {{ $holder->reminders_enabled ? 'on' : 'off' }} · {{ $holder->language === 'gu' ? 'ગુજરાતી' : 'English' }} · greeted as “{{ $holder->greeting() }}”</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">WhatsApp</a>@endif
            <a href="{{ route('lic.holders.edit', $holder) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:border-slate-400">Edit details</a>
        </div>
    </section>

    {{-- same person under another name --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-4" x-data="{ pick: '' }">
        <div class="flex flex-wrap items-end gap-2">
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-bold text-slate-900">Same person under another name?</h2>
                <p class="text-xs text-slate-500">Moves that record's policies here and keeps its name as “also on LIC bills as”. Logged below — you can undo it.</p>
            </div>
            <form method="POST" action="{{ route('lic.holders.merge', $holder) }}" class="flex flex-wrap items-end gap-2"
                  onsubmit="return confirm('Merge the selected policyholder into {{ addslashes($holder->displayName()) }}? You can undo this later.')">
                @csrf
                <select name="other_id" x-model="pick" required class="rounded-lg border-slate-300 text-sm">
                    <option value="">Choose policyholder to merge in…</option>
                    @foreach($others as $o)<option value="{{ $o->id }}">{{ $o->displayName() }}</option>@endforeach
                </select>
                <button class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white disabled:opacity-40" :disabled="!pick">Merge into this</button>
            </form>
        </div>
        @if($merges->isNotEmpty())
        <ul class="mt-3 divide-y divide-slate-100 border-t border-slate-100 text-sm">
            @foreach($merges as $m)
            <li class="flex flex-wrap items-center gap-2 py-2">
                <span class="min-w-0 flex-1 {{ $m->undone_at ? 'text-slate-400 line-through' : 'text-slate-700' }}">
                    Merged “{{ \App\Services\Lic\LicPolicyholderName::readable($m->merged_name) }}” ({{ count($m->policy_ids ?? []) }} {{ count($m->policy_ids ?? []) === 1 ? 'policy' : 'policies' }})
                    · {{ $m->created_at->timezone('Asia/Kolkata')->format('d M Y, g:i A') }}@if($m->merger) · {{ $m->merger->name }}@endif
                </span>
                @if($m->undone_at)
                    <span class="text-xs text-slate-500">Undone {{ $m->undone_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>
                @else
                    <form method="POST" action="{{ route('lic.merges.undo', $m) }}" onsubmit="return confirm('Undo this merge? The other name becomes a separate policyholder again.')">@csrf
                        <button class="text-xs font-semibold text-rose-700 hover:underline">Undo</button>
                    </form>
                @endif
            </li>
            @endforeach
        </ul>
        @endif
    </section>

    {{-- reminders waiting for this person --}}
    <template x-if="rows.length">
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-amber-900">Premium reminders to send</h2>
            <button type="button" class="ml-auto rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white" @click="stepper(rows)" x-show="rows.some(x => !x.sent)">💬 Send one by one</button>
        </div>
        <ul class="mt-2 divide-y divide-amber-100">
            <template x-for="row in rows" :key="row.key">
                <li class="flex flex-wrap items-center gap-3 py-2 text-sm">
                    <span class="min-w-0 flex-1"><b x-text="row.policy_no"></b> · ₹<span x-text="row.premium"></span> · due <span x-text="row.due_label"></span>
                        <span class="text-xs font-semibold" :class="row.kind === 'overdue' ? 'text-rose-700' : (row.kind === 'grace' ? 'text-orange-700' : 'text-sky-700')" x-text="row.kind === 'overdue' ? 'not paid' : (row.kind === 'grace' ? 'in grace period' : 'due soon')"></span></span>
                    <template x-if="row.sent"><span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800" x-text="'✓ Sent ' + row.sent"></span></template>
                    <button type="button" class="rounded-lg border border-emerald-600 px-3 py-1 text-xs font-semibold text-emerald-700" @click="send(row)" x-text="row.sent ? 'Send again' : 'WhatsApp'"></button>
                </li>
            </template>
        </ul>
    </section>
    </template>

    {{-- totals --}}
    <section class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
        @foreach([
            ['Policies', $holder->policies->count(), $holder->policies->where('status', 'active')->count().' active'],
            ['Premium paid', '₹'.$inr($sum['premium']), $sum['paid'].' instalments'],
            ['Commission earned', '₹'.$inr($sum['commission'], 2), 'First-year ₹'.$inr($sum['fy_commission']).' · Renewal ₹'.$inr($sum['renewal_commission'])],
            ['Bonus commission', '₹'.$inr($sum['bonus'], 2), 'Total with bonus ₹'.$inr($sum['total'], 2)],
            ['Commission %', $pct($sum['pct']), 'With bonus '.$pct($sum['pct_total'])],
            ['Paid within grace', ($sum['on_time_pct'] ?? '–').'%', $sum['within_grace'].' on time · '.$sum['late'].' late'],
            ['Not paid till date', $sum['not_paid'], '₹'.$inr($sum['not_paid_premium']).' premium'],
        ] as [$t, $v, $f])
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">{{ $t }}</p>
            <p class="mt-1 text-xl font-bold tabular-nums {{ $t === 'Not paid till date' && $v ? 'text-rose-700' : 'text-slate-900' }}">{{ $v }}</p>
            <p class="mt-0.5 text-xs text-slate-500">{{ $f }}</p>
        </div>
        @endforeach
    </section>

    {{-- policies --}}
    <section class="rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-4 py-3 text-base font-bold text-slate-900">Policies</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="bg-slate-50 text-left text-xs text-slate-500">
                    <tr><th class="px-3 py-2">Policy no.</th><th class="px-3 py-2">Plan</th><th class="px-3 py-2">Commenced</th><th class="px-3 py-2 text-right">Term</th><th class="px-3 py-2">Mode</th><th class="px-3 py-2 text-right">Instalment</th><th class="px-3 py-2 text-right">Paid</th><th class="px-3 py-2 text-right">Late</th><th class="px-3 py-2 text-right">Not paid</th><th class="px-3 py-2 text-right">Commission</th><th class="px-3 py-2 text-right">Comm. %</th><th class="px-3 py-2 text-right">Bonus</th><th class="px-3 py-2 text-right">Incl. bonus %</th><th class="px-3 py-2">Status</th><th class="px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($holder->policies as $p)
                    @php $ps = $byPolicy[$p->id] ?? \App\Services\Lic\LicSchedule::summarise(collect()); @endphp
                    <tr>
                        <td class="px-3 py-2 font-semibold">{{ $p->policy_no }}</td>
                        <td class="px-3 py-2">{{ $p->planLabel() }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $p->commencement_date?->format('d-m-Y') }}</td>
                        <td class="px-3 py-2 text-right">{{ $p->term }} yrs</td>
                        <td class="px-3 py-2">{{ $p->mode }}@if($p->mode_source === 'assumed') <span class="text-xs text-amber-700" title="Only one instalment billed so far – set the real mode with Edit">(assumed)</span>@endif</td>
                        <td class="px-3 py-2 text-right">{{ $inr($p->premium) }}</td>
                        <td class="px-3 py-2 text-right">{{ $ps['paid'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $ps['late'] }}</td>
                        <td class="px-3 py-2 text-right {{ $ps['not_paid'] ? 'font-bold text-rose-700' : '' }}">{{ $ps['not_paid'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $inr($ps['commission'], 2) }}</td>
                        <td class="px-3 py-2 text-right">{{ $pct($ps['pct']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $ps['bonus'] ? $inr($ps['bonus'], 2) : '–' }}</td>
                        <td class="px-3 py-2 text-right">{{ $pct($ps['pct_total']) }}</td>
                        <td class="px-3 py-2">{{ ucfirst($p->status) }}</td>
                        <td class="px-3 py-2 text-right"><a href="{{ route('lic.policies.edit', $p) }}" class="text-xs font-semibold text-slate-600 hover:underline">Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- year-wise --}}
        <section class="rounded-2xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-100 px-4 py-3 text-base font-bold text-slate-900">Year-wise commission <span class="text-sm font-normal text-slate-500">· financial year of due date</span></h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr><th class="px-3 py-2">Year</th><th class="px-3 py-2 text-right">Paid</th><th class="px-3 py-2 text-right">Premium</th><th class="px-3 py-2 text-right">Commission</th><th class="px-3 py-2 text-right">Comm. %</th><th class="px-3 py-2 text-right">Bonus</th><th class="px-3 py-2 text-right">Incl. bonus %</th><th class="px-3 py-2 text-right">Not paid</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach($byFy as $y)
                        <tr><td class="px-3 py-2 font-semibold">{{ $y['fy'] }}</td><td class="px-3 py-2 text-right">{{ $y['paid'] }}</td><td class="px-3 py-2 text-right">{{ $inr($y['premium']) }}</td><td class="px-3 py-2 text-right">{{ $inr($y['commission'], 2) }}</td><td class="px-3 py-2 text-right">{{ $pct($y['pct']) }}</td><td class="px-3 py-2 text-right">{{ $y['bonus'] ? $inr($y['bonus'], 2) : '–' }}</td><td class="px-3 py-2 text-right">{{ $pct($y['pct_total']) }}</td><td class="px-3 py-2 text-right {{ $y['not_paid'] ? 'font-bold text-rose-700' : '' }}">{{ $y['not_paid'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        {{-- policy-year-wise --}}
        <section class="rounded-2xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-100 px-4 py-3 text-base font-bold text-slate-900">Commission % by policy year</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr><th class="px-3 py-2">Policy year</th><th class="px-3 py-2 text-right">Instalments</th><th class="px-3 py-2 text-right">Premium</th><th class="px-3 py-2 text-right">Commission</th><th class="px-3 py-2 text-right">Comm. %</th><th class="px-3 py-2 text-right">Bonus</th><th class="px-3 py-2 text-right">Incl. bonus %</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach($byPy as $y)
                        <tr><td class="px-3 py-2 font-semibold">Year {{ $y['py'] }} <span class="text-xs font-normal text-slate-500">{{ $y['py'] == 1 ? 'first year' : 'renewal' }}</span></td><td class="px-3 py-2 text-right">{{ $y['paid'] }}</td><td class="px-3 py-2 text-right">{{ $inr($y['premium']) }}</td><td class="px-3 py-2 text-right">{{ $inr($y['commission'], 2) }}</td><td class="px-3 py-2 text-right">{{ $pct($y['pct']) }}</td><td class="px-3 py-2 text-right">{{ $y['bonus'] ? $inr($y['bonus'], 2) : '–' }}</td><td class="px-3 py-2 text-right">{{ $pct($y['pct_total']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- every instalment --}}
    <section class="rounded-2xl border border-slate-200 bg-white" x-data="{ only: '' }">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-3">
            <h2 class="text-base font-bold text-slate-900">Every instalment</h2>
            <p class="text-xs text-slate-500">Paid within grace = LIC adjusted the premium within the grace period ({{ \App\Services\Lic\LicSettings::int('lic_grace_days') }} days, monthly {{ \App\Services\Lic\LicSettings::int('lic_grace_days_monthly') }}).</p>
        </div>
        <div class="max-h-[640px] overflow-auto">
            @include('lic._instalments', ['list' => $rows, 'showHolder' => false])
        </div>
    </section>

    @if($logs->isNotEmpty())
    <section class="rounded-2xl border border-slate-200 bg-white p-4">
        <h2 class="text-base font-bold text-slate-900">Reminders sent</h2>
        <ul class="mt-2 space-y-1 text-sm text-slate-700">
            @foreach($logs as $l)
                <li>{{ $l->sent_at->timezone('Asia/Kolkata')->format('d M Y, g:i A') }} · {{ $holder->policies->firstWhere('id', $l->lic_policy_id)?->policy_no }} · due {{ $l->due_date->format('d-m-Y') }} · {{ $l->lang === 'gu' ? 'ગુજરાતી' : 'English' }}@if($l->sender) · {{ $l->sender->name }}@endif</li>
            @endforeach
        </ul>
    </section>
    @endif

    @include('lic._stepper')
</div>
@include('lic._remind-script')
@endsection
