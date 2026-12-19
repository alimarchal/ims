@php
    /** Business summary, one A4 portrait page, B/W: profit, money, fees, ageing, expenses, 6-month trend, branches. */
    $m = fn ($v) => number_format((float) $v, 0);
    $p = $d['profit'];
    $ages = ['not_due' => 'Not yet due', 'days_1_30' => '1-30 days', 'days_31_60' => '31-60 days', 'days_61_90' => '61-90 days', 'over_90' => 'Over 90 days', 'unapplied' => 'Advances (unapplied)'];
    $maxTrend = max(1, ...array_map(fn ($r) => max((float) $r['income'], (float) $r['expense']), $d['trend']));
@endphp
<html>
<head>
<style>
    @page { margin: 11mm 11mm 13mm 11mm; footer: html_foot; }
    body { font-family: {{ $fonts['sans'] }}; font-size: 9pt; color: #000; }
    .inst { font-size: 13pt; font-weight: bold; }
    .muted { color: #333; font-size: 8pt; }
    h2 { font-size: 10pt; margin: 9pt 0 3pt 0; border-bottom: 1pt solid #000; padding-bottom: 1pt; }
    table.g { width: 100%; border-collapse: collapse; }
    table.g th, table.g td { border: 0.5pt solid #666; padding: 2.5pt 4pt; }
    table.g th { text-align: left; background: #eee; font-size: 8.5pt; }
    .r { text-align: right; }
    .kpi td { border: 0.8pt solid #000; padding: 4pt 5pt; width: 16.6%; vertical-align: top; }
    .kpi .l { font-size: 7.5pt; color: #333; }
    .kpi .v { font-size: 11.5pt; font-weight: bold; }
    .bar { height: 6pt; background: #555; }
    .bar2 { height: 6pt; background: #bbb; }
    tr.total td { font-weight: bold; border-top: 1pt solid #000; }
</style>
</head>
<body>
<htmlpagefooter name="foot">
    <table width="100%" class="muted"><tr>
        <td>{{ $company?->name }} · Business summary · printed {{ now()->format('d-M-Y H:i') }} by {{ $printedBy }}</td>
        <td style="text-align: right">Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>

<table width="100%"><tr>
    <td><div class="inst">{{ $company?->name }}</div><div class="muted">{{ $branch }}</div></td>
    <td style="text-align: right; vertical-align: bottom"><b style="font-size: 11pt">Business summary</b><br><span class="muted">{{ \Carbon\Carbon::parse($d['period']['from'])->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($d['period']['to'])->format('d-M-Y') }}</span></td>
</tr></table>

<table class="kpi" width="100%" style="border-collapse: collapse; margin-top: 6pt"><tr>
    <td><div class="l">Income</div><div class="v">{{ $m($p['income']) }}</div></td>
    <td><div class="l">Expenses</div><div class="v">{{ $m($p['expense']) }}</div></td>
    <td><div class="l">Net profit{{ $p['margin'] !== null ? ' ('.$p['margin'].'%)' : '' }}</div><div class="v">{{ (float) $p['net'] < 0 ? '('.$m(abs((float) $p['net'])).')' : $m($p['net']) }}</div></td>
    <td><div class="l">Cash + bank (closing)</div><div class="v">{{ $m((float) $d['money']['cash'] + (float) $d['money']['bank']) }}</div></td>
    <td><div class="l">Fees collected</div><div class="v">{{ $d['fees']['efficiency'] === null ? '-' : $d['fees']['efficiency'].'%' }}</div></td>
    <td><div class="l">Receivable</div><div class="v">{{ $m($d['ageing']['total'] ?? 0) }}</div></td>
</tr></table>

<table width="100%" style="margin-top: 2pt"><tr>
<td width="50%" style="vertical-align: top; padding-right: 6pt">
    <h2>Where the money goes</h2>
    <table class="g">
        <tr><th>Account</th><th class="r">Amount</th><th class="r">%</th></tr>
        @forelse ($d['expenses'] as $r)
            <tr><td>{{ $r['code'] }} {{ $r['account'] }}</td><td class="r">{{ $m($r['amount']) }}</td><td class="r">{{ $r['share'] }}</td></tr>
        @empty
            <tr><td colspan="3">No expenses booked.</td></tr>
        @endforelse
        <tr class="total"><td>Total</td><td class="r">{{ $m($p['expense']) }}</td><td class="r">100</td></tr>
    </table>
    <h2>Where the money comes from</h2>
    <table class="g">
        <tr><th>Account</th><th class="r">Amount</th><th class="r">%</th></tr>
        @foreach ($d['income'] as $r)
            <tr><td>{{ $r['code'] }} {{ $r['account'] }}</td><td class="r">{{ $m($r['amount']) }}</td><td class="r">{{ $r['share'] }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="r">{{ $m($p['income']) }}</td><td class="r">100</td></tr>
    </table>
</td>
<td width="50%" style="vertical-align: top; padding-left: 6pt">
    <h2>Fees due in the period</h2>
    <table class="g">
        <tr><td>Due</td><td class="r">{{ $m($d['fees']['billed']) }}</td></tr>
        <tr><td>Collected</td><td class="r">{{ $m($d['fees']['collected']) }}</td></tr>
        <tr><td>Outstanding</td><td class="r">{{ $m($d['fees']['outstanding']) }}</td></tr>
        <tr><td><b>Overdue</b></td><td class="r"><b>{{ $m($d['fees']['overdue']) }}</b></td></tr>
    </table>
    <h2>Receivables by age (as of {{ \Carbon\Carbon::parse($d['period']['to'])->format('d-M-Y') }})</h2>
    <table class="g">
        @foreach ($ages as $k => $label)
            <tr><td>{{ $label }}</td><td class="r">{{ $m($d['ageing'][$k] ?? 0) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="r">{{ $m($d['ageing']['total'] ?? 0) }}</td></tr>
    </table>
    <h2>Money in / out (cash + bank)</h2>
    <table class="g">
        <tr><td>Received</td><td class="r">{{ $m($d['money']['cash_in']) }}</td></tr>
        <tr><td>Paid out</td><td class="r">{{ $m($d['money']['cash_out']) }}</td></tr>
        <tr><td>Cash in hand</td><td class="r">{{ $m($d['money']['cash']) }}</td></tr>
        <tr><td>Bank</td><td class="r">{{ $m($d['money']['bank']) }}</td></tr>
    </table>
</td>
</tr></table>

<h2>Last 6 months (dark = income, light = expenses)</h2>
<table class="g">
    <tr><th>Month</th><th class="r">Income</th><th class="r">Expenses</th><th class="r">Net</th><th width="40%"></th></tr>
    @foreach ($d['trend'] as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r['month'].'-01')->format('M Y') }}</td>
            <td class="r">{{ $m($r['income']) }}</td><td class="r">{{ $m($r['expense']) }}</td>
            <td class="r">{{ (float) $r['net'] < 0 ? '('.$m(abs((float) $r['net'])).')' : $m($r['net']) }}</td>
            <td><div class="bar" style="width: {{ round(100 * (float) $r['income'] / $maxTrend) }}%"></div><div class="bar2" style="width: {{ round(100 * (float) $r['expense'] / $maxTrend) }}%"></div></td>
        </tr>
    @endforeach
</table>

@if ($d['branches'])
    <h2>Branches compared</h2>
    <table class="g">
        <tr><th>Branch</th><th class="r">Income</th><th class="r">Expenses</th><th class="r">Net</th><th class="r">Margin</th></tr>
        @foreach ($d['branches'] as $b)
            <tr><td>{{ $b['name'] }}</td><td class="r">{{ $m($b['income']) }}</td><td class="r">{{ $m($b['expense']) }}</td>
                <td class="r">{{ (float) $b['net'] < 0 ? '('.$m(abs((float) $b['net'])).')' : $m($b['net']) }}</td><td class="r">{{ $b['margin'] === null ? '-' : $b['margin'].'%' }}</td></tr>
        @endforeach
    </table>
@endif
<p class="muted" style="margin-top: 6pt">Ledger figures from the accounting books (chart of accounts); fee figures from invoices due in the period. Amounts in PKR.</p>
</body>
</html>
