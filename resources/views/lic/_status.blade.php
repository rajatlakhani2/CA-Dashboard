@php
    $s = $r['status'];
    $cls = match (true) {
        $s === 'Paid' && ($r['timing'] ?? null) === 'Late' => 'bg-amber-100 text-amber-800',
        $s === 'Paid' => 'bg-emerald-100 text-emerald-800',
        $s === 'Not paid till date' => 'bg-rose-100 text-rose-800',
        $s === 'Client paid – commission not received' => 'bg-rose-100 text-rose-800',
        $s === 'Client paid – commission awaited' => 'bg-violet-100 text-violet-800',
        $s === 'Due – in grace' => 'bg-orange-100 text-orange-800',
        $s === 'Upcoming' => 'bg-sky-100 text-sky-800',
        default => 'bg-slate-100 text-slate-600',
    };
    $label = $s === 'Paid' ? 'Paid · '.strtolower($r['timing'] ?? 'on record') : $s;
@endphp
<span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-bold {{ $cls }}">{{ $label }}</span>
