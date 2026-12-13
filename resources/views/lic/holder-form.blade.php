@extends('layouts.app')

@section('header', 'LIC Agency')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    @include('lic._tabs')
    <form method="POST" action="{{ $holder->exists ? route('lic.holders.update', $holder) : route('lic.holders.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
        @csrf
        @if($holder->exists) @method('PUT') @endif
        <h2 class="text-lg font-bold text-slate-900">{{ $holder->exists ? 'Edit policyholder' : 'Add policyholder' }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">Name (as on the policy)
                <input name="name" required value="{{ old('name', $holder->name) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Greet as in messages <span class="text-xs font-normal text-slate-500">e.g. “Rajatbhai”. Blank = from the name</span>
                <input name="greet_as" value="{{ old('greet_as', $holder->greet_as) }}" placeholder="{{ \App\Services\Lic\LicPolicyholderName::greeting($holder->name) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Mobile (WhatsApp)
                <input name="mobile" inputmode="tel" value="{{ old('mobile', $holder->mobile) }}" placeholder="10-digit mobile" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Email
                <input name="email" type="email" value="{{ old('email', $holder->email) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Date of birth
                <input name="dob" type="date" value="{{ old('dob', $holder->dob?->format('Y-m-d')) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">Address
                <input name="address" value="{{ old('address', $holder->address) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">City
                <input name="city" value="{{ old('city', $holder->city) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">PAN
                <input name="pan" maxlength="10" value="{{ old('pan', $holder->pan) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-normal uppercase">
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">Reminder language
                <select name="language" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">
                    <option value="en" @selected(old('language', $holder->language) === 'en')>English</option>
                    <option value="gu" @selected(old('language', $holder->language) === 'gu')>ગુજરાતી</option>
                </select>
            </label>
            <label class="flex items-center gap-2 self-end text-sm font-semibold text-slate-700">
                <input type="checkbox" name="reminders_enabled" value="1" @checked(old('reminders_enabled', $holder->reminders_enabled)) class="h-4 w-4"> Send premium reminders
            </label>
            <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700 sm:col-span-2">Notes
                <textarea name="notes" rows="3" class="rounded-lg border border-slate-300 px-3 py-2 font-normal">{{ old('notes', $holder->notes) }}</textarea>
            </label>
        </div>
        <div class="flex flex-wrap gap-2">
            <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
            <a href="{{ $holder->exists ? route('lic.holders.show', $holder) : route('lic.holders') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</a>
        </div>
    </form>
    @if($holder->exists && $holder->policies()->doesntExist())
    <form method="POST" action="{{ route('lic.holders.destroy', $holder) }}">@csrf @method('DELETE')
        <button class="text-sm font-semibold text-rose-700 hover:underline">Remove this policyholder</button>
    </form>
    @endif
</div>
@endsection
