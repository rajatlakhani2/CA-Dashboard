@extends('layouts.app')

@section('header', 'LIC Agency')

@php $inr = fn ($v) => \App\Services\Lic\LicReminders::inr((float) $v); @endphp

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @include('lic._tabs')

    <section class="rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <h2 class="text-base font-bold text-slate-900">Policyholder master <span class="text-sm font-normal text-slate-500">· {{ $holders->count() }}</span></h2>
            <form method="GET" class="ml-auto flex gap-2">
                <input type="search" name="q" value="{{ $q }}" placeholder="Name, mobile, city or policy no." class="w-64 max-w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
            </form>
            <a href="{{ route('lic.holders.create') }}" class="rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700">+ Add</a>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 bg-slate-50 px-4 py-3 text-sm" x-data="{ open: false }">
            <a href="{{ route('lic.holders', ['export' => 'xlsx']) }}" class="font-semibold text-blue-700 hover:underline">⤓ Download master (Excel)</a>
            <button type="button" class="font-semibold text-blue-700 hover:underline" @click="open = !open">⤒ Upload filled master</button>
            <span class="text-xs text-slate-500">Download, fill mobile / email / DOB / address in Excel, upload it back. Rows are matched by the <b>id</b> column; rows without an id are added.</span>
            <form x-show="open" x-cloak method="POST" action="{{ route('lic.holders.import') }}" enctype="multipart/form-data" class="flex w-full flex-wrap items-center gap-2">
                @csrf
                <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="text-sm">
                <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white">Upload</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500">
                    <tr><th class="px-3 py-2">Name</th><th class="px-3 py-2">Mobile</th><th class="px-3 py-2">Email</th><th class="px-3 py-2">Date of birth</th><th class="px-3 py-2">City</th><th class="px-3 py-2 text-right">Policies</th><th class="px-3 py-2 text-right">Premium paid</th><th class="px-3 py-2 text-right">Not paid</th><th class="px-3 py-2">Reminders</th><th class="px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($holders as $h)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2"><a href="{{ route('lic.holders.show', $h) }}" class="font-semibold text-blue-700 hover:underline">{{ $h->displayName() }}</a>@if($h->other_names)<div class="text-xs text-slate-500">also: {{ collect($h->other_names)->map(fn ($n) => \App\Services\Lic\LicPolicyholderName::readable($n))->implode(' · ') }}</div>@endif</td>
                        <td class="whitespace-nowrap px-3 py-2">@if($h->mobile){{ $h->mobile }}@else<span class="text-amber-700">missing</span>@endif</td>
                        <td class="px-3 py-2">{{ $h->email }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $h->dob?->format('d-m-Y') }}</td>
                        <td class="px-3 py-2">{{ $h->city }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $h->policies_count }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $inr($h->stats['premium']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums {{ $h->stats['not_paid'] ? 'font-bold text-rose-700' : '' }}">{{ $h->stats['not_paid'] }}</td>
                        <td class="px-3 py-2">{{ $h->reminders_enabled ? ($h->language === 'gu' ? 'On · ગુજરાતી' : 'On') : 'Off' }}</td>
                        <td class="px-3 py-2 text-right"><a href="{{ route('lic.holders.edit', $h) }}" class="text-xs font-semibold text-slate-600 hover:underline">Edit</a></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-3 py-6 text-center text-slate-500">No policyholders yet. They are created from the commission bills, or add one yourself.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
