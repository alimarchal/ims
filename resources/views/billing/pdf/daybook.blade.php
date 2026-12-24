@php($F = \App\Services\Pdf\Figure::class)
<html><head>@include('print.style')</head>
<body>
@include('print.footer', ['title' => 'Cash book'])
@include('print.letterhead', ['title' => 'Cash Book of the Day', 'period' => \Carbon\Carbon::parse($day['date'])->format('l, d-M-Y')])
<table class="grid">
    <thead><tr><th>Method</th><th class="right">Receipts</th><th class="right">Received</th><th class="right">Refunded</th><th class="right">Net</th></tr></thead>
    @foreach ($day['methods'] as $m)
        <tr><td>{{ \App\Enums\PaymentMethod::from($m['method'])->label('en') }}</td><td class="right">{{ $m['count'] }}</td><td class="right">{{ $F::money($m['received']) }}</td>
            <td class="right">{{ $F::money($m['refunded']) }}</td><td class="right">{{ $F::money($m['net']) }}</td></tr>
    @endforeach
    <tr class="total"><td>Total</td><td class="right">{{ $day['totals']['receipts'] }}</td><td class="right">{{ $F::money($day['totals']['received']) }}</td>
        <td class="right">{{ $F::money($day['totals']['refunded']) }}</td><td class="right">{{ $F::money($day['totals']['net']) }}</td></tr>
</table>
<h2>By cashier</h2>
<table class="grid"><thead><tr><th>Cashier</th><th class="right">Receipts</th><th class="right">Total</th></tr></thead>
    @foreach ($day['cashiers'] as $c)<tr><td>{{ $c['user'] }}</td><td class="right">{{ $c['count'] }}</td><td class="right">{{ $F::money($c['total']) }}</td></tr>@endforeach
</table>
<h2>Receipts</h2>
<table class="grid"><thead><tr><th>No.</th><th>Time</th><th>Student</th><th>Method</th><th>Cashier</th><th class="right">Amount</th><th>Status</th></tr></thead>
    @foreach ($day['payments'] as $p)<tr><td>{{ $p['number'] }}</td><td>{{ $p['time'] }}</td><td>{{ $p['student'] }} ({{ $p['admission_no'] }})</td><td>{{ \App\Enums\PaymentMethod::from($p['method'])->label('en') }}</td>
        <td>{{ $p['cashier'] }}</td><td class="right">{{ $F::money($p['amount']) }}</td><td>{{ ucfirst($p['status']) }}</td></tr>@endforeach
</table>
@if ($day['closing'])
<p class="box">Closed by {{ $day['closing']['closed_by'] }}: expected cash Rs {{ $F::money($day['closing']['expected_cash']) }},
   counted Rs {{ $F::money($day['closing']['counted_cash']) }}, difference Rs {{ $F::money($day['closing']['difference']) }}. {{ $day['closing']['note'] }}</p>
@else
<p class="muted">Not closed yet. Expected cash in drawer: Rs {{ $F::money($day['totals']['expected_cash']) }}</p>
@endif
@include('print.signatures', ['signs' => ['Cashier', 'Checked by', 'Approved by']])
</body></html>
