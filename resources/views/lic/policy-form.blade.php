@extends('layouts.app')

@section('header', 'LIC Agency')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    @include('lic._tabs')
    <form method="POST" action="{{ route('lic.policies.update', $policy) }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
        @csrf @method('PUT')
        <h2 class="text-lg font-bold text-slate-900">Policy {{ $policy->policy_no }}</h2>
        <p class="text-sm text-slate-600">On the bills as “{{ $policy->holder_name }}” · plan {{ $policy->plan_no }} · {{ $policy->term }} years · commenced {{ $policy->commencement_date?->format('d-m-Y') }} · instalment ₹{{ \App\Services\Lic\LicReminders::inr($policy->premium) }}</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">Policyholder
                <select name="lic_policyholder_id" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
                    @foreach($holders as $h)
                        <option value="{{ $h->id }}" @selected($policy->lic_policyholder_id === $h->id)>{{ \App\Services\Lic\LicPolicyholderName::readable($h->name) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">…or move it to a new policyholder
                <input name="new_holder" placeholder="Full name" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Plan name
                <input name="plan_name" value="{{ old('plan_name', $policy->plan_name) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Premium paying term (years)
                <input name="term" type="number" min="1" max="100" value="{{ old('term', $policy->term) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Payment mode
                <select name="mode" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
                    <option value="auto" @selected($policy->mode_source !== 'manual')>Work out from bills (now: {{ $policy->mode }}{{ $policy->mode_source === 'assumed' ? ', assumed' : '' }})</option>
                    @foreach(array_keys(\App\Models\LicPolicy::MODES) as $m)
                        <option value="{{ $m }}" @selected($policy->mode_source === 'manual' && $policy->mode === $m)>{{ $m }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Status
                <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
                    @foreach(['active' => 'Active', 'lapsed' => 'Lapsed', 'surrendered' => 'Surrendered', 'matured' => 'Matured', 'claimed' => 'Death claim'] as $v => $t)
                        <option value="{{ $v }}" @selected($policy->status === $v)>{{ $t }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 sm:col-span-2">
                <input type="checkbox" name="reminders_enabled" value="1" @checked($policy->reminders_enabled) class="h-4 w-4"> Premium reminders for this policy
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">Notes
                <textarea name="notes" rows="3" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">{{ old('notes', $policy->notes) }}</textarea>
            </label>
        </div>
        <div class="flex gap-2">
            <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
            <a href="{{ $policy->lic_policyholder_id ? route('lic.holders.show', $policy->lic_policyholder_id) : route('lic.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</a>
        </div>
    </form>
</div>
@endsection
