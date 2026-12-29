{{-- The quotation page, matching the firm's format. Plain tables + inline CSS so DomPDF and the browser render it the same. --}}
@php
    $q = $quotation;
    $items = $q->items ?? [];
    $showAmt = $q->showItemAmounts();
    $showTotal = $q->showTotal();
    $n = count($items);
    $intro = $q->intro ?: 'We are pleased to submit our quotation for the following professional services'.($q->fy ? ' for FY '.$q->fy : '').'.';
    $terms = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $q->terms))));
    $money = fn ($v) => '₹ '.\App\Support\IndianNumber::format((float) $v).'/-';
@endphp
<div class="qd">
<style>
    .qd { font-family: 'DejaVu Sans', 'Noto Sans', Arial, sans-serif; color: #1f2937; font-size: 10.5px; line-height: 1.35; background: #fff; }
    .qd table { border-collapse: collapse; width: 100%; }
    .qd-band { background: #17284a; color: #fff; }
    .qd-band td { padding: 15px 28px; vertical-align: middle; }
    .qd-firm { font-size: 19px; font-weight: bold; letter-spacing: .2px; }
    .qd-tag { margin-top: 4px; font-size: 9.5px; letter-spacing: 2.5px; color: #e2b55a; text-transform: uppercase; }
    .qd-addr { text-align: right; font-size: 9.5px; line-height: 1.5; }
    .qd-gold { height: 3px; background: #c9a14a; }
    .qd-body { padding: 16px 28px 18px; }
    .qd-title { font-size: 24px; font-weight: bold; letter-spacing: 2px; color: #17284a; }
    .qd-meta { text-align: right; font-size: 10px; line-height: 1.6; vertical-align: top; }
    .qd-to { margin-top: 10px; background: #f1f3f7; padding: 10px 12px; font-size: 10px; line-height: 1.6; }
    .qd-p { margin-top: 10px; }
    .qd-items { margin-top: 10px; }
    .qd-items th { background: #17284a; color: #fff; text-align: left; font-size: 10px; padding: 7px 8px; }
    .qd-items td { border-bottom: 1px solid #e5e7eb; padding: 5px 8px; vertical-align: top; }
    .qd-svc { font-weight: bold; color: #111827; }
    .qd-desc { font-size: 9px; color: #4b5563; margin-top: 1px; }
    .qd-r { text-align: right; white-space: nowrap; }
    .qd-total td { background: #f6efdc; padding: 10px 8px; border-bottom: 0; }
    .qd-total-l { font-weight: bold; font-size: 11.5px; color: #17284a; }
    .qd-total-w { font-size: 9.5px; color: #374151; }
    .qd-total-a { font-weight: bold; font-size: 15px; color: #17284a; text-align: right; white-space: nowrap; }
    .qd-terms-h { margin-top: 12px; font-size: 9.5px; font-weight: bold; letter-spacing: 1.2px; color: #a07a22; }
    .qd-terms { margin: 4px 0 0; padding-left: 14px; font-size: 9.5px; line-height: 1.5; }
    .qd-sign { margin-top: 14px; page-break-inside: avoid; }
    .qd-sign td { vertical-align: bottom; font-size: 10px; }
    .qd-line { border-top: 1px solid #6b7280; width: 190px; margin-top: 24px; padding-top: 3px; }
</style>

<table class="qd-band"><tr>
    <td>
        <div class="qd-firm">{{ $firm['name'] }}</div>
        <div class="qd-tag">{{ $firm['tagline'] }}</div>
    </td>
    <td class="qd-addr">{!! nl2br(e($firm['address'])) !!}@if($firm['email'])<br>{{ $firm['email'] }}@endif @if($firm['phone'])<br>{{ $firm['phone'] }}@endif</td>
</tr></table>
<div class="qd-gold"></div>

<div class="qd-body">
    <table><tr>
        <td style="vertical-align: bottom"><div class="qd-title">QUOTATION</div></td>
        <td class="qd-meta">Quotation No.: {{ $q->quotation_number }}<br>Date: {{ $q->quote_date->format('j F Y') }}<br>Valid for: {{ $q->valid_days }} days</td>
    </tr></table>

    <div class="qd-to">
        <b>To:</b> {{ $q->client_name }}@if($q->address)<br>{!! nl2br(e($q->address)) !!}@endif
        @if($q->gstin_pan)<br>GSTIN / PAN: {{ $q->gstin_pan }}@endif
        @if($q->attention)<br>Kind attention: {{ $q->attention }}@endif
    </div>

    <div class="qd-p">Dear Sir / Madam,<br>{{ $intro }}</div>

    <table class="qd-items">
        <thead><tr>
            <th style="width: 34px">No.</th>
            <th>Service</th>
            <th style="width: 80px">Billing</th>
            @if($showAmt)<th class="qd-r" style="width: 92px; text-align: right">Fees (₹)</th>@endif
        </tr></thead>
        <tbody>
        @foreach($items as $k => $it)
            <tr>
                <td>{{ $k + 1 }}</td>
                <td><div class="qd-svc">{{ $it['service'] }}</div>@if(! empty($it['description']))<div class="qd-desc">{{ $it['description'] }}</div>@endif</td>
                <td>{{ $it['billing'] ?? '' }}</td>
                @if($showAmt)<td class="qd-r">{{ isset($it['amount']) && $it['amount'] !== null ? \App\Support\IndianNumber::format((float) $it['amount']) : '—' }}@if(($it['amount'] ?? null) !== null && ($per = ['Monthly' => 'per month', 'Quarterly' => 'per quarter', 'Half-yearly' => 'per half-year'][$it['billing'] ?? ''] ?? null))<div class="qd-desc">{{ $per }}</div>@endif</td>@endif
            </tr>
        @endforeach
        @if($showTotal)
            <tr class="qd-total">
                <td colspan="{{ $showAmt ? 3 : 2 }}">
                    <div class="qd-total-l">Total professional fees{{ $n > 1 ? ' (all '.\App\Support\IndianNumber::words($n).' services)' : '' }}</div>
                    <div class="qd-total-w">{{ $q->amountInWords() }}, plus GST as applicable</div>
                </td>
                <td class="qd-total-a" @if(! $showAmt) style="text-align: right" @endif>{{ $money($q->total_amount) }}</td>
            </tr>
        @endif
        </tbody>
    </table>
    @if(! $showTotal)
        <div class="qd-p" style="font-size: 9.5px">Fees are plus GST as applicable.</div>
    @endif

    @if($terms)
        <div class="qd-terms-h">TERMS AND CONDITIONS</div>
        <ul class="qd-terms">@foreach($terms as $t)<li>{{ $t }}</li>@endforeach</ul>
    @endif

    <table class="qd-sign"><tr>
        <td style="width: 50%">
            <b>Client acceptance</b>
            <div class="qd-line">Signature and date</div>
        </td>
        <td style="text-align: right; line-height: 1.45">
            <b>FOR {{ strtoupper($firm['name']) }}</b><br>{{ $firm['tagline'] }}@if($firm['frn'])<br>Firm Registration No. {{ $firm['frn'] }}@endif
            <br><br>
            <b>{{ $firm['signatory'] }}</b>@if($firm['designation'])<br><i>{{ $firm['designation'] }}</i>@endif @if($firm['membership'])<br>Mem. No. {{ $firm['membership'] }}@endif
        </td>
    </tr></table>
</div>
</div>
