<html><head>@include('billing.pdf._style')</head>
<body>
@include('billing.pdf._header', ['title' => 'Day book', 'number' => \Carbon\Carbon::parse($day['date'])->format('d-M-Y')])
<table class="grid">
    <thead><tr><th>Method</th><th class="right">Receipts</th><th class="right">Received</th><th class="right">Refunded</th><th class="right">Net</th></tr></thead>
    @foreach ($day['methods'] as $m)
        <tr><td>{{ $m['label'] }}</td><td class="right">{{ $m['count'] }}</td><td class="right">{{ number_format((float) $m['received'], 2) }}</td>
            <td class="right">{{ number_format((float) $m['refunded'], 2) }}</td><td class="right">{{ number_format((float) $m['net'], 2) }}</td></tr>
    @endforeach
    <tr class="total"><td>Total</td><td class="right">{{ $day['totals']['receipts'] }}</td><td class="right">{{ number_format((float) $day['totals']['received'], 2) }}</td>
        <td class="right">{{ number_format((float) $day['totals']['refunded'], 2) }}</td><td class="right">{{ number_format((float) $day['totals']['net'], 2) }}</td></tr>
</table>
<h2>By cashier</h2>
<table class="grid"><thead><tr><th>Cashier</th><th class="right">Receipts</th><th class="right">Total</th></tr></thead>
    @foreach ($day['cashiers'] as $c)<tr><td>{{ $c['user'] }}</td><td class="right">{{ $c['count'] }}</td><td class="right">{{ number_format((float) $c['total'], 2) }}</td></tr>@endforeach
</table>
<h2>Receipts</h2>
<table class="grid"><thead><tr><th>No.</th><th>Time</th><th>Student</th><th>Method</th><th>Cashier</th><th class="right">Amount</th><th>Status</th></tr></thead>
    @foreach ($day['payments'] as $p)<tr><td>{{ $p['number'] }}</td><td>{{ $p['time'] }}</td><td>{{ $p['student'] }} ({{ $p['admission_no'] }})</td><td>{{ $p['method'] }}</td>
        <td>{{ $p['cashier'] }}</td><td class="right">{{ number_format((float) $p['amount'], 2) }}</td><td>{{ $p['status'] }}</td></tr>@endforeach
</table>
@if ($day['closing'])
<p class="box">Closed by {{ $day['closing']['closed_by'] }}: expected cash Rs {{ number_format((float) $day['closing']['expected_cash'], 2) }},
   counted Rs {{ number_format((float) $day['closing']['counted_cash'], 2) }}, difference Rs {{ number_format((float) $day['closing']['difference'], 2) }}. {{ $day['closing']['note'] }}</p>
@else
<p class="muted">Not closed yet. Expected cash in drawer: Rs {{ number_format((float) $day['totals']['expected_cash'], 2) }}</p>
@endif
<br><br>
<table width="100%"><tr><td class="center" width="45%" style="border-top: 0.8px solid #000;">Cashier</td><td width="10%"></td><td class="center" style="border-top: 0.8px solid #000;">Checked by</td></tr></table>
@include('billing.pdf._footer')
</body></html>
