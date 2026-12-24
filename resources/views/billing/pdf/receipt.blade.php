@php($F = \App\Services\Pdf\Figure::class)
@php($tone = $bw ? '#000' : ($accent ?? '#000'))
<html><head>@include('print.style')</head>
<body>
@include('print.footer', ['title' => 'Payment receipt '.$payment->number])
@include('print.letterhead', ['title' => 'Payment receipt', 'period' => $payment->number])
@include('billing.pdf._student')
<table class="meta" width="100%">
    <tr>
        <td width="18%" class="muted">Date</td><td width="40%">{{ $payment->received_on->format('d-M-Y') }}</td>
        <td width="18%" class="muted">Method</td><td>{{ $payment->method->label('en') }}@if ($payment->reference) ({{ $payment->reference }})@endif</td>
    </tr>
    <tr><td class="muted">Received by</td><td>{{ $payment->receiver?->name }}</td><td class="muted">Status</td>
        <td class="bold {{ $payment->status->value === 'void' ? 'void' : '' }}">{{ strtoupper($payment->status->label()) }}</td></tr>
</table>
<br>
<table width="100%"><tr>
    <td class="box" width="60%"><div class="muted small">Amount received</div><div style="font-size: 18pt; font-weight: bold;">Rs {{ number_format((float) $payment->amount, 2) }}</div>
        <div>{{ $words_en }}</div><div class="ur" dir="rtl">{{ $words_ur }}</div></td>
    <td width="40%" class="center"><span class="stamp">{{ $payment->status->value === 'void' ? 'VOID' : 'PAID' }}</span></td>
</tr></table>
<h2>Applied to</h2>
<table class="grid">
    <thead><tr><th>Invoice</th><th>For</th><th>Due</th><th class="right">Paid now</th><th class="right">Invoice balance</th></tr></thead>
    @forelse ($payment->allocations as $a)
        <tr><td>{{ $a->invoice?->number ?? 'Advance (scheduled)' }}</td><td>{{ $a->invoice?->lines->pluck('description')->implode(', ') }}@if ((float) $a->invoice?->discount_total > 0)<br><span class="small muted">after discount of Rs {{ number_format((float) $a->invoice->discount_total, 2) }}</span>@endif</td>
            <td>{{ $a->invoice?->due_date->format('d-M-Y') }}</td><td class="right">{{ $F::money($a->amount) }}</td>
            <td class="right">{{ $F::money($a->invoice?->balance) }}</td></tr>
    @empty
        <tr><td colspan="5" class="muted">Not applied to an invoice yet (kept as advance).</td></tr>
    @endforelse
</table>
<table class="meta" width="100%" style="margin-top: 3mm;">
    @if ((float) $credit_left > 0)<tr><td width="40%" class="muted">Advance kept on this receipt</td><td class="bold">Rs {{ number_format((float) $credit_left, 2) }}</td></tr>@endif
    <tr><td width="40%" class="muted">Student's outstanding balance now</td><td class="bold">Rs {{ number_format((float) $student_balance, 2) }}</td></tr>
</table>
@if ($payment->status->value === 'void')<p class="void bold">VOID: {{ $payment->void_reason }}</p>@endif
<br><br>
<table width="100%"><tr><td width="60%"></td><td class="center" style="border-top: 0.8px solid #000;">Cashier signature</td></tr></table>
</body></html>
