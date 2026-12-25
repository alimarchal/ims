@php($F = \App\Services\Pdf\Figure::class)
@php($tone = $bw ? '#000' : ($accent ?? '#000'))
<html><head>@include('print.style')</head>
<body>
@include('print.footer', ['title' => 'Fee invoice '.$invoice->number])
@include('print.letterhead', ['title' => $invoice->status->value === 'scheduled' ? 'Fee schedule (not issued)' : 'Fee invoice', 'period' => $invoice->number])
@include('billing.pdf._student')
<table class="meta" width="100%">
    <tr>
        <td width="18%" class="muted">Issue date</td><td width="40%">{{ $invoice->issue_date->format('d-M-Y') }}</td>
        <td width="18%" class="muted">Due date</td><td class="bold">{{ $invoice->due_date->format('d-M-Y') }}</td>
    </tr>
    <tr>
        <td class="muted">Program</td><td>{{ $invoice->enrollment?->program?->name ?? '-' }}</td>
        <td class="muted">Status</td><td class="bold {{ $invoice->status->value === 'void' ? 'void' : '' }}">{{ strtoupper($invoice->status->label()) }}</td>
    </tr>
</table>
<br>
<table class="grid">
    <thead><tr><th width="6%">#</th><th>Description</th><th width="8%" class="right">Qty</th><th width="15%" class="right">Rate</th><th width="13%" class="right">Discount</th><th width="16%" class="right">Amount</th></tr></thead>
    <tbody>
    @foreach ($invoice->lines as $i => $line)
        <tr><td>{{ $i + 1 }}</td><td>{{ $line->description }}@if ((float) $line->discount_amount > 0 && $line->enrollmentDiscount)<br><span class="small muted">{{ $line->enrollmentDiscount->summary() }}</span>@endif</td><td class="right">{{ $line->qty }}</td>
            <td class="right">{{ $F::money($line->unit_amount) }}</td>
            <td class="right">{{ $F::money(-(float) $line->discount_amount) }}</td>
            <td class="right">{{ $F::money($line->amount) }}</td></tr>
    @endforeach
    <tr class="sub"><td></td><td colspan="4" class="right">Total (Rs)</td><td class="right">{{ $F::money($invoice->total) }}</td></tr>
    <tr><td></td><td colspan="4" class="right">Paid</td><td class="right">{{ $F::money($invoice->paid_amount) }}</td></tr>
    <tr class="total"><td></td><td colspan="4" class="right">Balance due</td><td class="right">{{ $F::money($invoice->balance) }}</td></tr>
    </tbody>
</table>
<p><span class="muted">Amount in words:</span> {{ $words_en }}</p>
<p class="ur" dir="rtl">{{ $words_ur }}</p>
@if ($invoice->allocations->isNotEmpty())
    <h2>Payments received</h2>
    <table class="grid">
        <thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th class="right">Amount</th></tr></thead>
        @foreach ($invoice->allocations as $a)
            <tr><td>{{ $a->payment?->number }}{{ $a->payment?->status->value === 'void' ? ' (void)' : '' }}</td><td>{{ $a->payment?->received_on->format('d-M-Y') }}</td>
                <td>{{ $a->payment?->method->label('en') }}</td><td class="right">{{ $F::money($a->amount) }}</td></tr>
        @endforeach
    </table>
@endif
@if ($invoice->status->value === 'void')
    <p class="void bold">VOID: {{ $invoice->void_reason }}</p>
@else
    <p class="small">Please pay by the due date. A late fine may be added after the grace period.</p>
@endif
</body></html>
