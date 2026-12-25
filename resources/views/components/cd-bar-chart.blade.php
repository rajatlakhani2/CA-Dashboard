@props(['items' => [], 'title' => '', 'color' => '#1b2a4a', 'unit' => '₹', 'note' => null])
@php
    // items: [['label' => 'Apr', 'value' => 123.4, 'tip' => 'Apr 2026: ₹123'], ...]
    $items = array_values($items);
    $n = count($items);
    $max = max(1, ...array_map(fn ($i) => (float) $i['value'], $items ?: [['value' => 1]]));
    $fmt = function (float $v) use ($unit) {
        if ($v >= 10000000) return $unit.rtrim(rtrim(number_format($v / 10000000, 2), '0'), '.').' Cr';
        if ($v >= 100000) return $unit.rtrim(rtrim(number_format($v / 100000, 2), '0'), '.').' L';
        if ($v >= 1000) return $unit.rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k';
        return $unit.number_format($v);
    };
    $every = max(1, (int) ceil($n / 8)); // label at most ~12 months
    $peak = $n ? array_search(max(array_column($items, 'value')), array_column($items, 'value')) : null;
@endphp
@if($n)
<section {{ $attributes->merge(['class' => 'ho-card cd-chart']) }} style="--bar: {{ $color }}">
    <div class="ho-card__head">
        <h3>{{ $title }}</h3>
        <span class="cd-chart__peak">Best: {{ $items[$peak]['label'] }} · {{ $fmt((float) $items[$peak]['value']) }}</span>
    </div>
    <div class="cd-chart__plot" role="img" aria-label="{{ $title }}">
        <div class="cd-chart__grid"><span>{{ $fmt($max) }}</span><span>{{ $fmt($max / 2) }}</span><span>0</span></div>
        <div class="cd-chart__bars" style="grid-template-columns: repeat({{ $n }}, minmax(0, 1fr))">
            @foreach($items as $k => $i)
                <div class="cd-chart__col" title="{{ $i['tip'] ?? ($i['label'].': '.$fmt((float) $i['value'])) }}">
                    <span class="cd-chart__track"><span class="cd-chart__bar {{ $k === $n - 1 ? 'is-last' : '' }}" style="height: {{ max(1, round((float) $i['value'] / $max * 100, 1)) }}%"></span></span>
                    <span class="cd-chart__lbl">{{ (($n - 1 - $k) % $every === 0) ? $i['label'] : '' }}</span>
                </div>
            @endforeach
        </div>
    </div>
    @if($note)<p class="cd-chart__note">{{ $note }}</p>@endif
</section>
@endif
