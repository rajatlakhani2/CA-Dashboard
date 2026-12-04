{{-- Action inbox list: grouped by when it is due, one tap to finish, quiet secondary actions. Expects $items. --}}
@php
    $today = \Illuminate\Support\Carbon::now('Asia/Kolkata')->startOfDay();
    $bucketOf = function ($item) use ($today) {
        if (! $item['date']) return 'later';
        $d = (int) $today->diffInDays(\Illuminate\Support\Carbon::parse($item['date'], 'Asia/Kolkata'), false);
        return match (true) { $d < 0 => 'over', $d === 0 => 'today', $d === 1 => 'tomorrow', $d <= 7 => 'week', default => 'later' };
    };
    $buckets = [
        'over' => ['Overdue', 'ib-group--over'],
        'today' => ['Today', 'ib-group--today'],
        'tomorrow' => ['Tomorrow', ''],
        'week' => ['Later this week', ''],
        'later' => ['Later', ''],
    ];
    $grouped = $items->groupBy($bucketOf);
    $kinds = [
        'task' => ['Tasks', 'ib-ico--task', '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>'],
        'filing' => ['Filings', 'ib-ico--filing', '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>'],
        'payment' => ['Payments', 'ib-ico--pay', '<path d="M6 4h12M6 9h12M10 4c4 0 4 5 0 5H6l8 11"/>'],
        'dsc' => ['DSC', 'ib-ico--dsc', '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'],
        'docs' => ['Documents', 'ib-ico--docs', '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>'],
    ];
    $kindCounts = $items->countBy('kind');
    $SHOW = 5;
@endphp
<div class="ib-card" id="action-inbox"
     x-data="{ tab: 'all', q: '', more: {}, hidden: {}, focus: '',
        go(k) {
            this.q = '';
            if (k === 'filing') { this.tab = 'filing'; this.focus = ''; this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' })); return; }
            this.tab = 'all';
            const id = k === 'week' ? (['tomorrow', 'week', 'later'].find(b => document.getElementById('ib-group-' + b)) || '') : k;
            if (!id) return;
            this.focus = id; this.more[id] = true; this.hidden[id] = false;
            this.$nextTick(() => document.getElementById('ib-group-' + id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            setTimeout(() => this.focus = '', 1600);
        } }"
     @ib-focus.window="go($event.detail)">
    <div class="ib-head">
        <div class="min-w-0">
            <h2 class="ib-title">Today’s action inbox</h2>
            <p class="ib-sub">{{ $items->count() }} {{ \Illuminate\Support\Str::plural('item', $items->count()) }} · overdue first</p>
        </div>
        <label class="ib-search">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" x-model="q" placeholder="Search client or work…" aria-label="Search the inbox">
        </label>
    </div>

    @if($kindCounts->count() > 1)
    <div class="ib-tabs" role="tablist" aria-label="Type of work">
        <button type="button" role="tab" class="ib-tab" :class="tab === 'all' && 'is-on'" @click="tab = 'all'">All <span>{{ $items->count() }}</span></button>
        @foreach($kinds as $k => [$label])
        @if(($kindCounts[$k] ?? 0) > 0)
        <button type="button" role="tab" class="ib-tab" :class="tab === '{{ $k }}' && 'is-on'" @click="tab = '{{ $k }}'">{{ $label }} <span>{{ $kindCounts[$k] }}</span></button>
        @endif
        @endforeach
    </div>
    @endif

    @if($items->isEmpty())
    <div class="ib-empty">
        <div class="ib-empty__icon">✓</div>
        <p class="font-semibold text-slate-900">All clear</p>
        <p class="text-sm text-slate-600">Nothing overdue or due in the next 7 days for this view.</p>
    </div>
    @else
    @foreach($buckets as $b => [$bLabel, $bCls])
    @php $rows = $grouped->get($b, collect())->values(); @endphp
    @if($rows->isNotEmpty())
    <section class="ib-group {{ $bCls }}" id="ib-group-{{ $b }}" :class="focus === '{{ $b }}' && 'is-focus'">
        <button type="button" class="ib-group__head" @click="hidden['{{ $b }}'] = !hidden['{{ $b }}']" :aria-expanded="!hidden['{{ $b }}']">
            <svg class="ib-chev" :class="hidden['{{ $b }}'] && 'is-closed'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            <span>{{ $bLabel }}</span>
            <span class="ib-count">{{ $rows->count() }}</span>
        </button>
        <ul class="ib-list" x-show="!hidden['{{ $b }}']">
            @foreach($rows as $i => $item)
            @php
                [$kLabel, $kCls, $kIcon] = $kinds[$item['kind']] ?? $kinds['task'];
                $search = mb_strtolower($item['title'].' '.$item['client_name'].' '.($item['who'] ?? ''));
                $pri = $item['priority'] ?? null;
                $dueLabel = $b === 'over' ? ($item['days_over'] ? $item['days_over'].'d late' : 'Late') : \Illuminate\Support\Str::before($item['due_text'], ' ·');
            @endphp
            <li data-dash-item class="ib-row"
                x-show="(tab === 'all' || tab === '{{ $item['kind'] }}') && (q === '' || @js($search).includes(q.toLowerCase())) && (q !== '' || tab !== 'all' || more['{{ $b }}'] || {{ $i }} < {{ $SHOW }})">
                @if($item['complete_url'])
                <button type="button" class="ib-check" title="{{ $item['complete_label'] }}" aria-label="{{ $item['complete_label'] }}: {{ $item['title'] }}"
                    data-dash-action="complete" data-url="{{ $item['complete_url'] }}" data-method="{{ $item['complete_method'] }}"
                    data-payload='@json($item['complete_payload'])' data-label="{{ $item['title'] }}">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>
                </button>
                @elseif(!empty($item['pay']))
                <button type="button" class="ib-check ib-check--pay" title="Record payment" aria-label="Record payment: {{ $item['title'] }}" data-dash-action="pay" data-pay='@json($item['pay'])' data-label="{{ $item['title'] }}">₹</button>
                @else
                <span class="ib-ico {{ $kCls }}" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $kIcon !!}</svg></span>
                @endif

                <a href="{{ $item['open_url'] }}" class="ib-main">
                    <span class="ib-line1">
                        @if($item['complete_url'] || !empty($item['pay']))<span class="ib-ico ib-ico--sm {{ $kCls }}" title="{{ $kLabel }}" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $kIcon !!}</svg></span>@endif
                        <span class="ib-name">{{ $item['title'] }}</span>
                        @if($pri === 'High')<span class="ib-pri" title="High priority">High</span>@endif
                    </span>
                    <span class="ib-meta"><span class="ib-due ib-due--inline ib-due--{{ $item['urgency'] }}">{{ $dueLabel }}</span>{{ $item['client_name'] !== '—' ? $item['client_name'] : $kLabel }}@if($item['who']) · {{ $item['who'] }}@endif</span>
                </a>

                <span class="ib-due ib-due--{{ $item['urgency'] }}">{{ $dueLabel }}</span>

                <div class="ib-more" x-data="{ o: false }" @click.outside="o = false" @keydown.escape="o = false">
                    <button type="button" class="ib-more__btn" @click="o = !o" :aria-expanded="o" aria-label="More actions for {{ $item['title'] }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                    </button>
                    <div class="ib-menu" x-show="o" x-cloak x-transition.opacity.duration.100ms>
                        <a href="{{ $item['open_url'] }}">Open</a>
                        @if($item['start_payload'])
                        <button type="button" data-dash-action="start" data-url="{{ $item['complete_url'] }}" data-method="PATCH" data-payload='@json($item['start_payload'])' data-label="{{ $item['title'] }}" @click="o = false">Start working</button>
                        @endif
                        @if($item['link_url'] && ! $item['complete_url'])
                        <a href="{{ $item['link_url'] }}">{{ $item['complete_label'] }}</a>
                        @endif
                        @if($item['remind_url'])
                        <form method="POST" action="{{ $item['remind_url'] }}">@csrf<button type="submit">WhatsApp client</button></form>
                        @endif
                        <button type="button" data-dash-action="snooze" data-key="{{ $item['key'] }}" data-label="{{ $item['title'] }}" @click="o = false">Snooze till tomorrow</button>
                    </div>
                </div>
            </li>
            @endforeach
        </ul>
        @if($rows->count() > $SHOW)
        <button type="button" class="ib-showall" x-show="!hidden['{{ $b }}'] && tab === 'all' && q === ''" @click="more['{{ $b }}'] = !more['{{ $b }}']"
            x-text="more['{{ $b }}'] ? 'Show fewer' : 'Show all {{ $rows->count() }}'">Show all {{ $rows->count() }}</button>
        @endif
    </section>
    @endif
    @endforeach
    @endif
</div>
