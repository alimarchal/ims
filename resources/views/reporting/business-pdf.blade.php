@php
    /** Business summary, one A4 portrait page, B/W: profit, money, fees, ageing, expenses, 6-month trend, branches. */
    $m = fn ($v) => \App\Services\Pdf\Figure::money($v, 0);
    $p = $d['profit'];
    $ages = ['not_due' => 'Not yet due', 'days_1_30' => '1-30 days', 'days_31_60' => '31-60 days', 'days_61_90' => '61-90 days', 'over_90' => 'Over 90 days', 'unapplied' => 'Advances (unapplied)'];
    $maxTrend = max(1, ...array_map(fn ($r) => max((float) $r['income'], (float) $r['expense']), $d['trend']));
@endphp
<html>
<head>@include('print.style', ['font' => 8.5])
<style>
    table.kpi { border-collapse: collapse; }
    .kpi td { border: 0.8px solid #000; padding: 1.4mm 1.8mm; width: 16.6%; vertical-align: top; }
    .kpi .l { font-size: 7.5pt; }
    .kpi .v { font-size: 11.5pt; font-weight: bold; }
    .bar { height: 6pt; background: #444; }
    .bar2 { height: 6pt; background: #bbb; }
</style></head>
<body>
@include('print.footer', ['title' => 'Business summary'])
@include('print.letterhead', ['title' => 'Business Summary', 'period' => 'For the period '.\Carbon\Carbon::parse($d['period']['from'])->format('d-M-Y').' to '.\Carbon\Carbon::parse($d['period']['to'])->format('d-M-Y')])
<table class="kpi" width="100%" style="border-collapse: collapse; margin-top: 6pt"><tr>
    <td><div class="l">Income</div><div class="v">{{ $m($p['income']) }}</div></td>
    <td><div class="l">Expenses</div><div class="v">{{ $m($p['expense']) }}</div></td>
    <td><div class="l">Net profit{{ $p['margin'] !== null ? ' ('.$p['margin'].'%)' : '' }}</div><div class="v">{{ $m($p['net']) }}</div></td>
    <td><div class="l">Cash + bank (closing)</div><div class="v">{{ $m((float) $d['money']['cash'] + (float) $d['money']['bank']) }}</div></td>
    <td><div class="l">Fees collected</div><div class="v">{{ $d['fees']['efficiency'] === null ? '-' : $d['fees']['efficiency'].'%' }}</div></td>
    <td><div class="l">Receivable</div><div class="v">{{ $m($d['ageing']['total'] ?? 0) }}</div></td>
</tr></table>

<table width="100%" style="margin-top: 2pt"><tr>
<td width="50%" style="vertical-align: top; padding-right: 6pt">
    <h2>Where the money goes</h2>
    <table class="grid">
        <tr><th>Account</th><th class="r">Amount</th><th class="r">%</th></tr>
        @forelse ($d['expenses'] as $r)
            <tr><td>{{ $r['code'] }} {{ $r['account'] }}</td><td class="r">{{ $m($r['amount']) }}</td><td class="r">{{ $r['share'] }}</td></tr>
        @empty
            <tr><td colspan="3">No expenses booked.</td></tr>
        @endforelse
        <tr class="total"><td>Total</td><td class="r">{{ $m($p['expense']) }}</td><td class="r">100</td></tr>
    </table>
    <h2>Where the money comes from</h2>
    <table class="grid">
        <tr><th>Account</th><th class="r">Amount</th><th class="r">%</th></tr>
        @foreach ($d['income'] as $r)
            <tr><td>{{ $r['code'] }} {{ $r['account'] }}</td><td class="r">{{ $m($r['amount']) }}</td><td class="r">{{ $r['share'] }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="r">{{ $m($p['income']) }}</td><td class="r">100</td></tr>
    </table>
</td>
<td width="50%" style="vertical-align: top; padding-left: 6pt">
    <h2>Fees due in the period</h2>
    <table class="grid">
        <tr><td>Due</td><td class="r">{{ $m($d['fees']['billed']) }}</td></tr>
        <tr><td>Collected</td><td class="r">{{ $m($d['fees']['collected']) }}</td></tr>
        <tr><td>Outstanding</td><td class="r">{{ $m($d['fees']['outstanding']) }}</td></tr>
        <tr><td><b>Overdue</b></td><td class="r"><b>{{ $m($d['fees']['overdue']) }}</b></td></tr>
    </table>
    <h2>Receivables by age (as of {{ \Carbon\Carbon::parse($d['period']['to'])->format('d-M-Y') }})</h2>
    <table class="grid">
        @foreach ($ages as $k => $label)
            <tr><td>{{ $label }}</td><td class="r">{{ $m($d['ageing'][$k] ?? 0) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="r">{{ $m($d['ageing']['total'] ?? 0) }}</td></tr>
    </table>
    <h2>Money in / out (cash + bank)</h2>
    <table class="grid">
        <tr><td>Received</td><td class="r">{{ $m($d['money']['cash_in']) }}</td></tr>
        <tr><td>Paid out</td><td class="r">{{ $m($d['money']['cash_out']) }}</td></tr>
        <tr><td>Cash in hand</td><td class="r">{{ $m($d['money']['cash']) }}</td></tr>
        <tr><td>Bank</td><td class="r">{{ $m($d['money']['bank']) }}</td></tr>
    </table>
</td>
</tr></table>

<h2>Last 6 months (dark = income, light = expenses)</h2>
<table class="grid">
    <tr><th>Month</th><th class="r">Income</th><th class="r">Expenses</th><th class="r">Net</th><th width="40%"></th></tr>
    @foreach ($d['trend'] as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r['month'].'-01')->format('M Y') }}</td>
            <td class="r">{{ $m($r['income']) }}</td><td class="r">{{ $m($r['expense']) }}</td>
            <td class="r">{{ $m($r['net']) }}</td>
            <td><div class="bar" style="width: {{ round(100 * (float) $r['income'] / $maxTrend) }}%"></div><div class="bar2" style="width: {{ round(100 * (float) $r['expense'] / $maxTrend) }}%"></div></td>
        </tr>
    @endforeach
</table>

@if ($d['branches'])
    <h2>Branches compared</h2>
    <table class="grid">
        <tr><th>Branch</th><th class="r">Income</th><th class="r">Expenses</th><th class="r">Net</th><th class="r">Margin</th></tr>
        @foreach ($d['branches'] as $b)
            <tr><td>{{ $b['name'] }}</td><td class="r">{{ $m($b['income']) }}</td><td class="r">{{ $m($b['expense']) }}</td>
                <td class="r">{{ $m($b['net']) }}</td><td class="r">{{ $b['margin'] === null ? '-' : $b['margin'].'%' }}</td></tr>
        @endforeach
    </table>
@endif
<p class="muted" style="margin-top: 6pt">Ledger figures from the accounting books (chart of accounts); fee figures from invoices due in the period. </p>
@include('print.signatures')
</body>
</html>
