{{-- Financial statement / ledger. $report key, $r = AccountingBridge::report() result, plus Letterhead::data() --}}
@php
    $F = \App\Services\Pdf\Figure::class;
    $titles = ['trial-balance' => 'Trial Balance', 'income-statement' => 'Profit and Loss Statement', 'balance-sheet' => 'Balance Sheet', 'cash-book' => 'Cash Book', 'bank-book' => 'Bank Book', 'general-ledger' => 'General Ledger', 'receivables' => 'Receivables Ageing'];
    $heads = ['code' => 'Code', 'account' => 'Account', 'student' => 'Student', 'date' => 'Date', 'voucher' => 'Voucher', 'description' => 'Particulars', 'debit' => 'Debit', 'credit' => 'Credit', 'balance' => 'Balance',
        'not_due' => 'Not yet due', 'days_1_30' => '1-30 days', 'days_31_60' => '31-60 days', 'days_61_90' => '61-90 days', 'over_90' => 'Over 90 days', 'unapplied' => 'Advances', 'total' => 'Total'];
    $text = ['code', 'account', 'student', 'date', 'voucher', 'description'];
    $d = fn ($v) => \Carbon\Carbon::parse($v)->format('d-M-Y');
    $title = $titles[$report] ?? $report;
    $period = ! empty($r['as_of']) ? 'As at '.$d($r['to']) : 'For the period '.$d($r['from']).' to '.$d($r['to']);
    $details = isset($r['account']) ? ['Account: '.$r['account']['code'].' '.$r['account']['name']] : [];
    $rows = collect($r['rows']);
    $tot = $r['totals'] ?? [];
    $sections = $report === 'income-statement'
        ? ['income' => ['Income', 'Total income'], 'expense' => ['Expenses', 'Total expenses']]
        : ['assets' => ['Assets', 'Total assets'], 'liabilities' => ['Liabilities', 'Total liabilities'], 'equity' => ['Equity', 'Total equity']];
@endphp
<html><head>@include('print.style', ['font' => count($r['columns']) > 6 ? 8 : 9])</head><body>
@include('print.footer')
@include('print.letterhead')

@if (in_array($report, ['income-statement', 'balance-sheet'], true))
    <table class="grid">
        <thead><tr><th width="14%">Code</th><th>Account</th><th class="num" width="24%">Amount (Rs)</th></tr></thead>
        <tbody>
        @foreach ($sections as $key => [$label, $sum])
            @php($list = $rows->where('section', $key))
            <tr class="section"><td colspan="3">{{ $label }}</td></tr>
            @forelse ($list as $row)
                <tr><td class="in">{{ $row['code'] }}</td><td>{{ $row['account'] }}</td><td class="num">{{ $F::money($row['amount']) }}</td></tr>
            @empty
                <tr><td class="in"></td><td class="muted">None</td><td class="num">-</td></tr>
            @endforelse
            <tr class="{{ $key === 'assets' ? 'total' : 'sub' }}"><td></td><td>{{ $sum }}</td><td class="num">{{ $F::money($F::sum($list, 'amount')) }}</td></tr>
        @endforeach
        @if ($report === 'income-statement')
            <tr class="total"><td></td><td>{{ (float) ($tot['net'] ?? 0) < 0 ? 'Net loss for the period' : 'Net profit for the period' }}</td><td class="num">{{ $F::money($tot['net'] ?? 0) }}</td></tr>
        @else
            <tr class="total"><td></td><td>Total liabilities and equity</td><td class="num">{{ $F::money($tot['liabilities_equity'] ?? 0) }}</td></tr>
            @if (round((float) ($tot['difference'] ?? 0), 2) != 0.0)<tr class="sub"><td></td><td>Difference (assets less liabilities and equity)</td><td class="num">{{ $F::money($tot['difference']) }}</td></tr>@endif
        @endif
        </tbody>
    </table>
@else
    @if (! empty($r['cut']))<p><b>{{ $r['cut'] }}</b></p>@endif
    @php($labelCols = count(array_filter($r['columns'], fn ($c) => in_array($c, $text, true))))
    <table class="grid">
        <thead><tr>@foreach ($r['columns'] as $c)<th class="{{ in_array($c, $text, true) ? '' : 'num' }}">{{ $heads[$c] ?? ucwords(str_replace('_', ' ', $c)) }}</th>@endforeach</tr></thead>
        <tbody>
        @if (array_key_exists('opening', $tot))
            <tr class="sub"><td colspan="{{ $labelCols }}">Opening balance</td><td></td><td></td><td class="num" style="border-top: none;">{{ $F::money($tot['opening']) }}</td></tr>
        @endif
        @forelse ($rows as $row)
            <tr>@foreach ($r['columns'] as $c)
                @if ($c === 'date')<td style="white-space: nowrap;">{{ empty($row[$c]) ? '' : $d($row[$c]) }}</td>
                @elseif (in_array($c, $text, true))<td>{{ $row[$c] ?? '' }}</td>
                @else<td class="num">{{ $F::money($row[$c] ?? 0) }}</td>@endif
            @endforeach</tr>
        @empty
            <tr><td colspan="{{ count($r['columns']) }}" class="muted">{{ ! empty($r['needs_account']) ? 'Choose an account to print its ledger.' : 'No entries.' }}</td></tr>
        @endforelse
        @if (array_key_exists('closing', $tot))
            <tr class="total"><td colspan="{{ $labelCols }}">Total and closing balance</td><td class="num">{{ $F::money($tot['debit']) }}</td><td class="num">{{ $F::money($tot['credit']) }}</td><td class="num">{{ $F::money($tot['closing']) }}</td></tr>
        @elseif ($tot !== [])
            <tr class="total"><td colspan="{{ $labelCols }}">Total</td>@foreach ($r['columns'] as $c)@if (! in_array($c, $text, true))<td class="num">{{ $F::money($tot[$c] ?? 0) }}</td>@endif @endforeach</tr>
        @endif
        </tbody>
    </table>
@endif
@include('print.signatures')
</body></html>
