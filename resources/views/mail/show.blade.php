@extends('layouts.app')

@section('header', 'Mail tracker')

@section('content')
<div class="mx-auto max-w-6xl space-y-4">
    @include('mail._tabs', ['view' => null])
    <a href="{{ url()->previous() }}" class="text-sm text-slate-500 underline">← Back</a>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="space-y-3 lg:col-span-2">
            @foreach($thread as $t)
            <article class="rounded-2xl border {{ $t->id === $mail->id ? 'border-slate-400' : 'border-slate-200' }} bg-white p-4">
                <div class="flex flex-wrap items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500">{{ $t->folder === 'sent' ? '↗ You wrote' : '↙ Received' }} · {{ $t->sent_at?->format('D, d M Y, g:i A') }}</p>
                        <p class="font-semibold text-slate-900">{{ $t->from_name }} &lt;{{ $t->from_email }}&gt;</p>
                        <p class="text-xs text-slate-500">To: {{ $t->to_emails }}@if($t->cc_emails) · Cc: {{ $t->cc_emails }}@endif</p>
                    </div>
                    @if($t->webUrl())<a href="{{ $t->webUrl() }}" target="_blank" rel="noopener" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Open in Gmail ↗</a>@endif
                </div>
                <h2 class="mt-2 text-base font-bold text-slate-900">{{ $t->subject }}</h2>
                @if($t->attachments)<p class="mt-1 text-xs text-slate-600">📎 {{ implode(' · ', $t->attachments) }}</p>@endif
                <div class="mt-3 max-h-[28rem] overflow-auto whitespace-pre-wrap break-words text-sm text-slate-800">{{ $t->body_text ?: $t->snippet }}</div>
            </article>
            @endforeach
        </section>

        <aside class="space-y-4">
            <form method="POST" action="{{ route('mail.update', $mail) }}" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4">
                @csrf @method('PUT')
                <h3 class="text-sm font-bold text-slate-900">Tracking</h3>
                @if($mail->folder === 'in')
                <label class="block text-xs font-semibold text-slate-600">Status
                    <select name="status" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">@foreach(\App\Models\MailMessage::STATUSES as $k => $l)<option value="{{ $k }}" @selected($mail->status === $k)>{{ $l }}</option>@endforeach</select></label>
                @endif
                <label class="block text-xs font-semibold text-slate-600">Client
                    <select name="client_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">— none —</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected($mail->client_id == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
                <label class="block text-xs font-semibold text-slate-600">Handled by
                    <select name="assigned_to" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">— nobody —</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($mail->assigned_to == $u->id)>{{ $u->name }}</option>@endforeach</select></label>
                <label class="block text-xs font-semibold text-slate-600">Due date<input type="date" name="due_date" value="{{ $mail->due_date?->toDateString() }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="block text-xs font-semibold text-slate-600">Note<textarea name="note" rows="3" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $mail->note }}</textarea></label>
                <button class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Save</button>
            </form>
            <div class="space-y-2 rounded-2xl border border-slate-200 bg-white p-4 text-sm">
                @if($mail->task)
                    <p>Task: <a href="{{ route('tasks.edit', $mail->task) }}" class="font-semibold text-blue-700 hover:underline">#{{ $mail->task->id }} {{ $mail->task->title }}</a> · {{ $mail->task->status }}</p>
                @else
                    <form method="POST" action="{{ route('mail.task', $mail) }}">@csrf<button class="w-full rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">+ Make a task from this mail</button></form>
                @endif
                @if($mail->client)<p>Client: <a href="{{ route('clients.show', $mail->client) }}" class="font-semibold text-blue-700 hover:underline">{{ $mail->client->name }}</a></p>@endif
                @if($mail->folder === 'in')<p class="text-xs text-slate-500">{{ $mail->replied_at ? '✓ You replied on '.$mail->replied_at->format('d M Y') : 'No reply from you yet.' }}</p>
                @else<p class="text-xs text-slate-500">{{ $mail->answered_at ? '✓ They replied on '.$mail->answered_at->format('d M Y') : 'No reply from them yet.' }}</p>@endif
                <p class="text-xs text-slate-400">Mailbox: {{ $mail->account?->email }}</p>
            </div>
        </aside>
    </div>
</div>
@endsection
