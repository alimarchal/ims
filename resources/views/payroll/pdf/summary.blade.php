@php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : '-'; @endphp
<html><head>@include('billing.pdf._style')<style> table.grid td, table.grid th { font-size: 8pt; } </style></head>
<body>
@include('payroll.pdf._footer')
@include('billing.pdf._header', ['title' => 'Payroll summary', 'number' => $run->number])
<table class="meta"><tr><td class="muted">Month</td><td class="bold">{{ $run->period->format('F Y') }}</td>
    <td class="muted">&nbsp; Status</td><td class="bold">{{ ucfirst($run->status) }}</td>
    <td class="muted">&nbsp; Fee share basis</td><td>{{ $run->basis === 'collected' ? 'fees collected' : 'fees invoiced' }}</td>
    @if ($run->voucher_number)<td class="muted">&nbsp; Voucher</td><td>{{ $run->voucher_number }}</td>@endif</tr></table>
<table class="grid" style="margin-top: 3mm;">
    <thead><tr><th>#</th><th>Name</th><th class="right">Basic</th><th class="right">Fee share</th><th class="right">Class pay</th><th class="right">Other</th>
        <th class="right">Earnings</th><th class="right">Deductions</th><th class="right">Security</th><th class="right">Advance</th><th class="right">Net</th><th>Paid</th><th>Signature</th></tr></thead>
    @foreach ($lines as $l)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $l->name }}@if ($l->designation)<div class="small muted">{{ $l->designation }}</div>@endif</td>
            <td class="right">{{ $m($l->base) }}</td><td class="right">{{ $m($l->share) }}</td><td class="right">{{ $m($l->classes) }}</td><td class="right">{{ $m($l->other) }}</td>
            <td class="right">{{ $m($l->earnings) }}</td><td class="right">{{ $m($l->deductions) }}</td><td class="right">{{ $m($l->retention) }}</td><td class="right">{{ $m($l->recovery) }}</td>
            <td class="right bold">{{ number_format((float) $l->net, 2) }}</td>
            <td class="small">{{ $l->paid_on ? \Carbon\Carbon::parse($l->paid_on)->format('d-M').' '.$l->paid_method : '' }}</td><td style="width: 22mm;"></td></tr>
    @endforeach
    <tr class="total"><td></td><td>Total ({{ count($lines) }})</td>
        @foreach (['base', 'share', 'classes', 'other', 'earnings', 'deductions', 'retention', 'recovery'] as $k)<td class="right">{{ $m($totals[$k]) }}</td>@endforeach
        <td class="right">{{ number_format((float) $totals['net'], 2) }}</td><td colspan="2" class="small">Paid {{ number_format((float) $totals['paid'], 2) }}</td></tr>
</table>
<table width="100%" style="margin-top: 20mm;"><tr>
    <td width="30%" class="center" style="border-top: 0.8px solid #000;">Prepared by</td><td width="5%"></td>
    <td width="30%" class="center" style="border-top: 0.8px solid #000;">Checked by (accounts)</td><td width="5%"></td>
    <td width="30%" class="center" style="border-top: 0.8px solid #000;">Approved by</td></tr></table>
</body></html>
