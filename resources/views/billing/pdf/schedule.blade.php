<html><head>@include('billing.pdf._style')</head>
<body>
@include('billing.pdf._header', ['title' => 'Course & fee schedule'])
@include('billing.pdf._student')
<table class="meta" width="100%">
    <tr><td width="18%" class="muted">Program</td><td width="40%" class="bold">{{ $enrollment->program->name }}</td>
        <td width="18%" class="muted">Pace</td><td>{{ $enrollment->pacePlan->name }}</td></tr>
    <tr><td class="muted">Enrolled on</td><td>{{ $enrollment->enrolled_on->format('d-M-Y') }}</td>
        <td class="muted">Joining</td><td>{{ $enrollment->joining_date->format('d-M-Y') }}</td></tr>
    @if ($enrollment->price_locked_as_of)<tr><td class="muted">Price lock</td><td>Fees as of {{ $enrollment->price_locked_as_of->format('d-M-Y') }}</td><td></td><td></td></tr>@endif
</table>
<h2>Classes</h2>
<table class="grid">
    <thead><tr><th>#</th><th>Course</th><th>From</th><th>To</th><th>Time</th><th>Room</th><th>Teacher</th><th>Status</th></tr></thead>
    @foreach ($enrollment->items as $item)
        <tr><td>{{ $item->sequence }}</td><td>{{ $item->course->name }}</td><td>{{ $item->starts_on->format('d-M-Y') }}</td><td>{{ $item->ends_on->format('d-M-Y') }}</td>
            <td>{{ $item->slot ? substr($item->slot->starts_at, 0, 5) : '-' }}{{ $item->slot_count > 1 ? ' ('.$item->slot_count.' h)' : '' }}</td>
            <td>{{ $item->room?->name ?? '-' }}</td><td>{{ $item->teacher?->name ?? '-' }}</td><td>{{ $item->status->label() }}</td></tr>
    @endforeach
</table>
<h2>Fee schedule</h2>
@php $remaining = $enrollment->invoices->where('status.value', '!=', 'void')->sum(fn ($i) => (float) $i->balance); $gross = 0; $disc = 0; $paid = 0; @endphp
<table class="grid">
    <thead><tr><th>Due date</th><th>Invoice</th><th>For</th><th class="right">Amount</th><th class="right">Discount</th><th class="right">Paid</th><th class="right">Balance</th><th>Status</th></tr></thead>
    @foreach ($enrollment->invoices as $inv)
        @php $sub = (float) $inv->subtotal + (float) $inv->fine_total; if ($inv->status->value !== 'void') { $gross += $sub; $disc += (float) $inv->discount_total; $paid += (float) $inv->paid_amount; } @endphp
        <tr><td>{{ $inv->due_date->format('d-M-Y') }}</td><td>{{ $inv->number ?? '-' }}</td><td>{{ $inv->lines->pluck('description')->implode(', ') }}</td>
            <td class="right">{{ number_format($sub, 2) }}</td><td class="right">{{ (float) $inv->discount_total > 0 ? number_format((float) $inv->discount_total, 2) : '' }}</td>
            <td class="right">{{ number_format((float) $inv->paid_amount, 2) }}</td><td class="right">{{ number_format((float) $inv->balance, 2) }}</td>
            <td>{{ $inv->status->label() }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3" class="right">Total</td><td class="right">{{ number_format($gross, 2) }}</td><td class="right">{{ number_format($disc, 2) }}</td>
        <td class="right">{{ number_format($paid, 2) }}</td><td class="right">{{ number_format($remaining, 2) }}</td><td></td></tr>
</table>
<p class="small muted">Classes run on working days only (weekly off days and holidays are skipped). Fees fall due on the first day of each course.</p>
@include('billing.pdf._footer')
</body></html>
