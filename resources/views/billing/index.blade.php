@extends('layouts.app')

@section('header')
<div class="flex flex-wrap justify-between items-center w-full gap-2">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Billing Queue</h1>
        <p class="text-sm text-gray-500">Finished work waiting to be billed.</p>
    </div>
    <div class="flex gap-2">
        <form action="{{ route('billing.apply-rules') }}" method="POST">@csrf
            <button type="submit" class="px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-sm font-medium">Apply billing rules</button>
        </form>
        <a href="{{ route('billing-rules.index') }}" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700">Manage rules</a>
    </div>
</div>
@endsection

@section('content')
{{-- Finished tasks: invoice, mark billed (outside), or free of cost --}}
<section class="bq-tasks mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white" id="finished-tasks">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 sm:px-5">
        <div>
            <h2 class="text-lg font-bold text-slate-900">Finished tasks <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-sm font-semibold text-slate-700">{{ $tasks->count() }}</span></h2>
            <p class="text-sm text-slate-600">Every task marked Done lands here until it is invoiced, marked billed, or marked free of cost.</p>
        </div>
    </div>
    @forelse($tasks as $task)
    <div class="bq-row flex flex-wrap items-center gap-3 border-b border-slate-100 px-4 py-3 last:border-b-0 sm:px-5" x-data="{ billOpen: false }">
        <div class="min-w-0 flex-1">
            <a href="{{ route('tasks.edit', $task) }}" class="font-semibold text-slate-900 hover:underline">{{ $task->title }}</a>
            <p class="text-sm text-slate-600">
                {{ $task->client?->name ?? 'Internal task' }}
                @if($task->assignee) · {{ $task->assignee->name }}@endif
                · done {{ $task->updated_at?->diffForHumans() }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($task->client_id)
            <a href="{{ route('invoices.create', ['task_id' => $task->id, 'client_id' => $task->client_id]) }}" class="bq-btn bq-btn--primary">Create invoice</a>
            @endif
            <button type="button" class="bq-btn" @click="billOpen = !billOpen" :aria-expanded="billOpen">Mark billed</button>
            <form method="POST" action="{{ route('tasks.mark-foc', $task) }}" onsubmit="return confirm('Mark as free of cost? It leaves the Billing Queue.')">
                @csrf @method('PATCH')
                <button type="submit" class="bq-btn">Free of cost</button>
            </form>
        </div>
        <form x-show="billOpen" x-cloak method="POST" action="{{ route('tasks.mark-billed', $task) }}" class="flex w-full flex-wrap items-center gap-2 rounded-xl bg-slate-50 p-3">
            @csrf @method('PATCH')
            <label for="bill-{{ $task->id }}" class="text-sm font-semibold text-slate-700">Billed outside CA Dashboard. Bill / invoice no. (optional)</label>
            <input id="bill-{{ $task->id }}" name="billing_reference" maxlength="100" class="min-h-10 flex-1 rounded-lg border border-slate-300 bg-white px-3 text-sm" placeholder="e.g. Tally 2026-27/145">
            <button type="submit" class="bq-btn bq-btn--primary">Save as billed</button>
        </form>
    </div>
    @empty
    <p class="px-5 py-6 text-sm text-slate-600">No finished tasks waiting. When a task is marked Done it appears here.</p>
    @endforelse
</section>

<h2 class="mb-3 text-lg font-bold text-slate-900">Completed service dues and worksheets</h2>
<div class="space-y-6">
    @forelse($clients as $client)
    <div class="bg-white shadow sm:rounded-lg overflow-hidden">
        <form action="{{ route('billing.process') }}" method="POST">
            @csrf

            <div class="px-4 py-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
                <div class="flex items-center space-x-2">
                    <h3 class="text-lg font-semibold leading-6 text-gray-900">{{ $client->name }}</h3>
                    <span class="text-xs text-gray-500">({{ $client->client_code }})</span>
                </div>
                <div class="flex gap-2">
                    <form action="{{ route('billing.create-draft') }}" method="POST" class="inline">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $client->id }}">
                        <button type="submit" class="bg-white border border-indigo-300 text-indigo-700 hover:bg-indigo-50 px-3 py-1.5 rounded text-sm font-medium">
                            Create draft invoice
                        </button>
                    </form>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded text-sm font-medium">
                        Generate Invoice
                    </button>
                </div>
            </div>

            <ul role="list" class="divide-y divide-gray-200">
                @foreach($client->services as $clientService)
                @foreach($clientService->dues as $due)
                <li class="px-4 py-4 sm:px-6 hover:bg-gray-50">
                    <div class="flex items-center">
                        <input type="checkbox" name="dues[]" value="{{ $due->id }}" class="h-4 w-4 text-indigo-600 focus:ring-indigo-500 border-gray-300 rounded mr-4">
                        <div class="flex-1">
                            <p class="text-sm font-medium text-indigo-600">{{ $clientService->service->name }}</p>
                            <p class="text-xs text-gray-500">Due: {{ $due->due_date->format('d M Y') }} | Completed: {{ $due->completed_at->format('d M Y') }}</p>
                        </div>
                        <div class="text-right">
                            <span class="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">
                                ₹ {{ number_format($due->billing_amount, 2) }}
                            </span>
                        </div>
                    </div>
                </li>
                @endforeach
                @endforeach

                @foreach($client->worksheets as $ws)
                <li class="px-4 py-4 sm:px-6 hover:bg-gray-50 bg-gray-50/50">
                    <div class="flex items-center">
                        <input type="checkbox" name="worksheets[]" value="{{ $ws->id }}" class="h-4 w-4 text-indigo-600 focus:ring-indigo-500 border-gray-300 rounded mr-4">
                        <div class="flex-1">
                            <p class="text-sm font-medium text-indigo-800">{{ $ws->description }} (Ad-hoc Worksheet)</p>
                            <p class="text-xs text-gray-500">Date: {{ $ws->date->format('d M Y') }}</p>
                        </div>
                        <div class="text-right">
                            <span class="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">
                                ₹ {{ number_format($ws->amount, 2) }}
                            </span>
                        </div>
                    </div>
                </li>
                @endforeach
            </ul>
        </form>
    </div>
    @empty
    @include('partials.empty-state', [
        'title' => 'No service dues waiting',
        'description' => 'Completed service dues and worksheets appear here, ready to invoice.',
        'icon' => 'inbox',
    ])
    @endforelse
</div>
@endsection
