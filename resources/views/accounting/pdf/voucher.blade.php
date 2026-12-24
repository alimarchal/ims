{{-- A4 voucher. $v = AccountingBridge::voucher(), plus Letterhead::data() --}}
@php
    $F = \App\Services\Pdf\Figure::class;
    $title = $v['type_name'] ?: $v['type'];
@endphp
<html><head>@include('print.style', ['font' => 9.5])</head><body>
@include('print.footer', ['title' => $title.' '.$v['number']])
@include('print.letterhead', ['period' => $v['number'], 'details' => ['Date: '.\Carbon\Carbon::parse($v['date'])->format('d-M-Y'), ...($branch === null && $v['branch'] ? ['Branch: '.$v['branch']] : [])]])
@if ($v['reversed_by'])<p class="center"><span class="stamp">REVERSED BY {{ $v['reversed_by'] }}</span></p>@endif
<table class="meta" width="100%" style="margin-bottom: 3mm;">
    <tr><td width="16%" class="muted">Being</td><td>{{ $v['description'] }}</td></tr>
    @if ($v['reference'])<tr><td class="muted">Reference</td><td>{{ $v['reference'] }}</td></tr>@endif
    @if ($v['reverses'])<tr><td class="muted">Reverses</td><td>{{ $v['reverses'] }}</td></tr>@endif
</table>
<table class="grid">
    <thead><tr><th width="12%">Code</th><th>Account</th><th>Narration</th><th class="num" width="16%">Debit</th><th class="num" width="16%">Credit</th></tr></thead>
    <tbody>
    @foreach ($v['lines'] as $l)
        <tr><td>{{ $l['code'] }}</td><td>{{ $l['account'] }}</td><td class="small">{{ $l['description'] }}</td><td class="num">{{ $F::money($l['debit']) }}</td><td class="num">{{ $F::money($l['credit']) }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3">Total</td><td class="num">{{ $F::money($v['amount']) }}</td><td class="num">{{ $F::money($v['amount']) }}</td></tr>
    </tbody>
</table>
<p><b>Amount in words:</b> {{ $v['amount_words'] }}</p>
@include('print.signatures', ['signs' => ['Prepared by'.($v['created_by'] ? ': '.$v['created_by'] : ''), 'Checked by', 'Approved by', 'Received by']])
</body></html>
