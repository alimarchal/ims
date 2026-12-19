<html><head>@include('billing.pdf._style')</head>
<body class="{{ $bw ? 'bw' : '' }}">
@include('billing.pdf._header', ['title' => $invoice->status->value === 'scheduled' ? 'Fee schedule (not issued)' : 'Fee invoice', 'number' => $invoice->number])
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
        <tr><td>{{ $i + 1 }}</td><td>{{ $line->description }}</td><td class="right">{{ $line->qty }}</td>
            <td class="right">{{ number_format((float) $line->unit_amount, 2) }}</td>
            <td class="right">{{ (float) $line->discount_amount > 0 ? '-'.number_format((float) $line->discount_amount, 2) : '' }}</td>
            <td class="right">{{ number_format((float) $line->amount, 2) }}</td></tr>
    @endforeach
    <tr class="total"><td></td><td colspan="4" class="right">Total (Rs)</td><td class="right">{{ number_format((float) $invoice->total, 2) }}</td></tr>
    <tr><td></td><td colspan="4" class="right">Paid</td><td class="right">{{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
    <tr><td></td><td colspan="4" class="right bold">Balance due</td><td class="right bold">{{ number_format((float) $invoice->balance, 2) }}</td></tr>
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
                <td>{{ $a->payment?->method->label() }}</td><td class="right">{{ number_format((float) $a->amount, 2) }}</td></tr>
        @endforeach
    </table>
@endif
@if ($invoice->status->value === 'void')
    <p class="void bold">VOID: {{ $invoice->void_reason }}</p>
@endif
<p class="small">Please pay by the due date. A late fine may be added after the grace period.</p>
@include('billing.pdf._footer')
</body></html>
