{{-- "Client paid" mark for an instalment with no commission bill yet. Needs $r (a schedule row). --}}
@if(! empty($r['client_paid']))
    <form method="POST" action="{{ route('lic.client-paid.undo', $r['client_payment_id']) }}" class="inline" onsubmit="return confirm('Remove the “client paid” mark?')">
        @csrf @method('DELETE')
        <button class="whitespace-nowrap text-xs font-semibold text-slate-500 hover:text-rose-700">Remove mark</button>
    </form>
@elseif(in_array($r['status'], ['Due – in grace', 'Not paid till date', 'No bill mail that month', 'Upcoming'], true))
    <details class="relative inline-block text-left">
        <summary class="cursor-pointer list-none whitespace-nowrap rounded-lg border border-violet-300 px-2.5 py-1 text-xs font-semibold text-violet-700 hover:bg-violet-50">✓ Client paid</summary>
        <form method="POST" action="{{ route('lic.client-paid') }}" class="absolute right-0 z-20 mt-1 w-64 space-y-2 rounded-xl border border-slate-200 bg-white p-3 text-left shadow-lg">
            @csrf
            <input type="hidden" name="policy_id" value="{{ $r['policy_id'] }}">
            <input type="hidden" name="due" value="{{ $r['due']->toDateString() }}">
            <p class="text-xs text-slate-600">Policy {{ $r['policy_no'] }} · due {{ $r['due']->format('d M Y') }}</p>
            <label class="block text-xs font-semibold text-slate-600">Paid on
                <input type="date" name="paid_on" required max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
            </label>
            <label class="block text-xs font-semibold text-slate-600">Note (optional)
                <input type="text" name="note" maxlength="300" placeholder="e.g. paid online, receipt seen" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
            </label>
            <button class="w-full rounded-lg bg-violet-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-violet-700">Save</button>
        </form>
    </details>
@endif
