@php
    /** @var array $ov */
    $ov = app(\App\Services\Dashboard\HomeOverview::class)->for(auth()->user());
    $t = $ov['tiles'];
    $cal = $ov['calendar'];
    $todayDay = (int) $ov['today']->format('j');
    $hour = (int) now('Asia/Kolkata')->format('G');
    $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->replaceMatches('/^(CA|Mr\.?|Ms\.?|Dr\.?)\s+/i', '')->explode(' ')->first();

    $statusColors = ['Pending' => '#93a8f4', 'In Progress' => '#3e63dd', 'On Hold' => '#e39b1b', 'Review' => '#8b5cf6', 'Waiting for client' => '#0ea5a4'];
    $statusTotal = array_sum($ov['by_status']);
    $inr = function (float $v): string {
        if ($v >= 10000000) return '₹'.rtrim(rtrim(number_format($v / 10000000, 2), '0'), '.').' Cr';
        if ($v >= 100000) return '₹'.rtrim(rtrim(number_format($v / 100000, 2), '0'), '.').' L';
        if ($v >= 1000) return '₹'.rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k';
        return '₹'.number_format($v);
    };
@endphp

<section class="ho" aria-label="Today at a glance">
    <header class="ho-head">
        <div>
            <h2 class="ho-greet">{{ $greet }}, {{ $firstName }}</h2>
            <p class="ho-date">{{ $ov['today']->format('l, j F Y') }}</p>
        </div>
        @if($t['overdue'] + $t['today'] === 0)
            <p class="ho-calm">Nothing overdue or due today.</p>
        @endif
    </header>

    {{-- Four task tiles: tap to open the filtered task list --}}
    <div class="ho-tiles">
        <a href="{{ route('tasks.index', ['due' => 'overdue']) }}" class="ho-tile ho-tile--overdue {{ $t['overdue'] ? '' : 'is-zero' }}">
            <span class="ho-tile__num">{{ $t['overdue'] }}</span>
            <span class="ho-tile__label">Overdue</span>
        </a>
        <a href="{{ route('tasks.index', ['due' => 'due_today']) }}" class="ho-tile ho-tile--today {{ $t['today'] ? '' : 'is-zero' }}">
            <span class="ho-tile__num">{{ $t['today'] }}</span>
            <span class="ho-tile__label">Due today</span>
        </a>
        <a href="{{ route('tasks.index', ['due' => 'next_7']) }}" class="ho-tile ho-tile--week">
            <span class="ho-tile__num">{{ $t['week'] }}</span>
            <span class="ho-tile__label">Next 7 days</span>
        </a>
        <a href="{{ route('tasks.index', ['status' => 'Completed']) }}" class="ho-tile ho-tile--done">
            <span class="ho-tile__num">{{ $t['done'] }}</span>
            <span class="ho-tile__label">Done in {{ $ov['today']->format('F') }}</span>
        </a>
    </div>

    {{-- Signature: this month's statutory calendar --}}
    <div class="ho-card ho-cal">
        <div class="ho-card__head">
            <h3>{{ $ov['today']->format('F') }} filing calendar</h3>
            <span class="ho-legend"><i class="dot dot--open"></i>Open <i class="dot dot--done"></i>Done <i class="dot dot--stat"></i>Statutory date</span>
        </div>
        <ol class="ho-days" data-today="{{ $todayDay }}">
            @for($d = 1; $d <= $cal['count']; $d++)
                @php
                    $info = $cal['days'][$d] ?? null;
                    $stat = $cal['statutory'][$d] ?? null;
                    $date = $ov['today']->copy()->day($d);
                    $names = $info ? collect($info['names'])->sortDesc()->map(fn ($n, $k) => $k.($n > 1 ? ' ×'.$n : ''))->implode(', ') : '';
                    $state = $info ? ($info['open'] > 0 ? ($d < $todayDay ? 'late' : 'open') : 'done') : '';
                    $tip = trim(($stat ? $stat : '').($names ? ($stat ? ' · ' : '').$names : ''));
                @endphp
                <li class="ho-day {{ $d === $todayDay ? 'is-today' : '' }} {{ $d < $todayDay ? 'is-past' : '' }} {{ $date->isSunday() ? 'is-sun' : '' }} {{ $state ? 'has-'.$state : '' }} {{ $stat ? 'is-stat' : '' }}"
                    @if($tip) title="{{ $date->format('D j M') }}: {{ $tip }}" @endif>
                    <span class="ho-day__dow">{{ $date->format('D')[0] }}</span>
                    <span class="ho-day__num">{{ $d }}</span>
                    @if($info)
                        <span class="ho-day__count">{{ $info['open'] ?: '✓' }}</span>
                    @elseif($stat)
                        <span class="ho-day__stat"></span>
                    @endif
                    @if($stat)<span class="ho-day__name">{{ \Illuminate\Support\Str::before($stat, ' ') }}</span>@endif
                </li>
            @endfor
        </ol>
    </div>

    <div class="ho-charts {{ $ov['fees'] ? '' : 'ho-charts--one' }}">
        {{-- Open tasks by status (donut) --}}
        <div class="ho-card">
            <div class="ho-card__head"><h3>Open tasks by status</h3><a href="{{ route('tasks.index') }}" class="ho-link">All tasks</a></div>
            @if($statusTotal === 0)
                <p class="ho-empty">No open tasks. Add one with the + button.</p>
            @else
                <div class="ho-donut-wrap">
                    <svg viewBox="0 0 120 120" class="ho-donut" role="img" aria-label="{{ $statusTotal }} open tasks">
                        @php $acc = 0; $c = 2 * M_PI * 48; @endphp
                        <circle cx="60" cy="60" r="48" fill="none" stroke="var(--ho-track)" stroke-width="16"/>
                        @foreach($ov['by_status'] as $st => $n)
                            @php $len = $n / $statusTotal * $c; @endphp
                            <circle cx="60" cy="60" r="48" fill="none" stroke="{{ $statusColors[$st] ?? '#64748b' }}" stroke-width="16"
                                    stroke-dasharray="{{ round($len, 2) }} {{ round($c - $len, 2) }}" stroke-dashoffset="{{ round(-$acc, 2) }}" transform="rotate(-90 60 60)"/>
                            @php $acc += $len; @endphp
                        @endforeach
                        <text x="60" y="58" text-anchor="middle" class="ho-donut__num">{{ $statusTotal }}</text>
                        <text x="60" y="74" text-anchor="middle" class="ho-donut__lbl">open</text>
                    </svg>
                    <ul class="ho-keys">
                        @foreach($ov['by_status'] as $st => $n)
                            <li><a href="{{ route('tasks.index', ['status' => $st]) }}"><i style="background: {{ $statusColors[$st] ?? '#64748b' }}"></i>{{ $st }}<b>{{ $n }}</b></a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        {{-- Fees billed vs collected (partners / managers) --}}
        @if($ov['fees'])
            @php
                $fm = $ov['fees']['months'];
                $max = max(1, max(array_map(fn ($m) => max($m['billed'], $m['collected']), $fm)));
            @endphp
            <div class="ho-card">
                <div class="ho-card__head"><h3>Fees, last 6 months</h3>@if(auth()->user()->canViewPortfolioInvoices())<a href="{{ route('invoices.index') }}" class="ho-link">Invoices</a>@endif</div>
                <div class="ho-fee-sum">
                    <div><span>Billed this month</span><b>{{ $inr($ov['fees']['billed_month']) }}</b></div>
                    <div><span>Collected</span><b class="is-green">{{ $inr($ov['fees']['collected_month']) }}</b></div>
                    <div><span>Outstanding</span><b class="is-red">{{ $inr($ov['fees']['outstanding']) }}</b></div>
                </div>
                <div class="ho-bars" role="img" aria-label="Fees billed and collected by month">
                    @foreach($fm as $m)
                        <div class="ho-bar" title="{{ $m['label'] }}: billed {{ $inr($m['billed']) }}, collected {{ $inr($m['collected']) }}">
                            <div class="ho-bar__pair">
                                <span class="ho-bar__b" style="height: {{ max(2, round($m['billed'] / $max * 100)) }}%"></span>
                                <span class="ho-bar__c" style="height: {{ max(2, round($m['collected'] / $max * 100)) }}%"></span>
                            </div>
                            <span class="ho-bar__lbl">{{ $m['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="ho-legend ho-legend--bars"><i class="sq sq--b"></i>Billed <i class="sq sq--c"></i>Collected</p>
            </div>
        @endif
    </div>
</section>

<script>
    // keep today visible in the calendar strip on phones
    document.addEventListener('DOMContentLoaded', () => {
        const t = document.querySelector('.ho-day.is-today');
        const strip = document.querySelector('.ho-days');
        if (t && strip && strip.scrollWidth > strip.clientWidth) strip.scrollLeft = t.offsetLeft - strip.clientWidth / 2 + t.clientWidth / 2;
    });
</script>
