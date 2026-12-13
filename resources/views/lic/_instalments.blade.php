@php
    $inr = fn ($v, $d = 0) => $v === null ? '' : \App\Services\Lic\LicReminders::inr((float) $v, $d);
@endphp
<table class="w-full text-sm tabular-nums">
    <thead class="sticky top-0 bg-slate-50 text-left text-xs text-slate-500">
        <tr>
            <th class="px-3 py-2">Due date</th>
            @if($showHolder)<th class="px-3 py-2">Policyholder</th>@endif
            <th class="px-3 py-2">Policy</th>
            <th class="px-3 py-2 text-right">Inst.</th>
            <th class="px-3 py-2 text-right">Policy yr</th>
            <th class="px-3 py-2">Status</th>
            <th class="px-3 py-2">Paid on</th>
            <th class="px-3 py-2 text-right">Days after due</th>
            <th class="px-3 py-2 text-right">Premium</th>
            <th class="px-3 py-2 text-right">Commission</th>
            <th class="px-3 py-2 text-right">Comm. %</th>
            <th class="px-3 py-2 text-right">Bonus</th>
            <th class="px-3 py-2 text-right">Incl. bonus %</th>
            <th class="px-3 py-2">FY / Renewal</th>
            <th class="px-3 py-2">Bill</th>
            <th class="px-3 py-2"></th>
        </tr>
    </thead>
    <tbody class="divide-y divide-slate-100">
    @forelse($list as $r)
        <tr class="{{ in_array($r['status'], ['Not paid till date', 'Client paid – commission not received'], true) ? 'bg-rose-50/60' : '' }}">
            <td class="whitespace-nowrap px-3 py-2">{{ $r['due']->format('d-m-Y') }}</td>
            @if($showHolder)
            <td class="px-3 py-2">@if($r['holder_id'])<a class="text-blue-700 hover:underline" href="{{ route('lic.holders.show', $r['holder_id']) }}">{{ \App\Services\Lic\LicPolicyholderName::readable($r['holder']) }}</a>@else{{ $r['holder'] }}@endif</td>
            @endif
            <td class="whitespace-nowrap px-3 py-2">{{ $r['policy_no'] }} <span class="text-xs text-slate-500">{{ $r['plan_name'] }}</span></td>
            <td class="px-3 py-2 text-right">{{ $r['inst'] ?? '–' }}</td>
            <td class="px-3 py-2 text-right">{{ $r['policy_year'] }}</td>
            <td class="px-3 py-2">@include('lic._status', ['r' => $r])</td>
            <td class="whitespace-nowrap px-3 py-2">{{ $r['paid_on']?->format('d-m-Y') }}</td>
            <td class="px-3 py-2 text-right {{ ($r['delay'] ?? 0) > 30 ? 'text-rose-700 font-semibold' : '' }}">{{ $r['delay'] ?? '' }}</td>
            <td class="px-3 py-2 text-right">{{ $inr($r['premium']) }}</td>
            <td class="px-3 py-2 text-right">{{ $inr($r['commission'], 2) }}</td>
            <td class="px-3 py-2 text-right">{{ $r['pct'] !== null ? number_format($r['pct'], 2).'%' : '' }}</td>
            <td class="px-3 py-2 text-right">{{ $r['bonus'] ? $inr($r['bonus'], 2) : '' }}</td>
            <td class="px-3 py-2 text-right">{{ $r['bonus'] && $r['pct_total'] !== null ? number_format($r['pct_total'], 2).'%' : '' }}</td>
            <td class="px-3 py-2">{{ $r['fy_ren'] }}</td>
            <td class="whitespace-nowrap px-3 py-2 text-xs text-slate-500">{{ $r['bill'] }}</td>
            <td class="px-3 py-2 text-right">@include('lic._client-paid', ['r' => $r])</td>
        </tr>
    @empty
        <tr><td colspan="16" class="px-3 py-6 text-center text-slate-500">No instalments match these filters.</td></tr>
    @endforelse
    </tbody>
</table>
