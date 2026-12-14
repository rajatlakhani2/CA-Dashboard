@php
    // Warn partners when the last WhatsApp to their own number (daily summary) failed — otherwise reminders stop silently.
    $waFail = null;
    $u = auth()->user();
    if ($u && in_array($u->role, ['partner', 'ceo'], true) && ! request()->routeIs('settings.automations*')) {
        try {
            $last = \App\Models\AutomationLog::query()->where('organization_id', $u->organization_id)
                ->where('channel', 'whatsapp')->where('type', 'daily_digest')->latest('updated_at')->first();
            if ($last && $last->status === \App\Models\AutomationLog::STATUS_FAILED && $last->updated_at->gt(now()->subDays(3))) {
                $waFail = $last;
            }
        } catch (\Throwable) {
        }
    }
@endphp
@if($waFail)
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
        <b>Your WhatsApp reminders are not being delivered.</b>
        <span class="min-w-0 flex-1">{{ \Illuminate\Support\Str::limit((string) $waFail->detail, 160) }}</span>
        <a href="{{ route('settings.automations') }}" class="font-semibold underline">Fix in Automations</a>
    </div>
@endif
