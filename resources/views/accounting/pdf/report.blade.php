{{-- Financial report, black & white. $report key, $r = AccountingBridge::report() result, $company, $branch, $printed_at --}}
@php
    $titles = ['trial-balance' => 'Trial Balance', 'income-statement' => 'Income Statement', 'balance-sheet' => 'Balance Sheet', 'cash-book' => 'Cash Book', 'bank-book' => 'Bank Book', 'general-ledger' => 'General Ledger', 'receivables' => 'Receivables Ageing'];
    $text = ['code', 'account', 'student', 'section', 'date', 'voucher', 'description'];
@endphp
<html><head>@include('accounting.pdf._style')</head><body>
<table width="100%" style="border-bottom: 1.4px solid #000; margin-bottom: 3mm;"><tr>
    <td><div style="font-size: 13pt; font-weight: bold;">{{ $company }}</div><div class="small">{{ $branch }}</div></td>
    <td class="right"><div style="font-size: 13pt; font-weight: bold;">{{ $titles[$report] ?? $report }}</div>
        <div class="small">@if (! empty($r['as_of'])) As of {{ \Carbon\Carbon::parse($r['to'])->format('d-M-Y') }} @else {{ \Carbon\Carbon::parse($r['from'])->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($r['to'])->format('d-M-Y') }} @endif</div>
        @isset($r['account'])<div class="small">{{ $r['account']['code'] }} {{ $r['account']['name'] }}</div>@endisset</td>
</tr></table>

<table class="grid">
    <thead><tr>@foreach ($r['columns'] as $c)<th class="{{ in_array($c, $text, true) ? '' : 'num' }}">{{ ucwords(str_replace(['_', 'days '], [' ', ''], $c)) }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($r['rows'] as $row)
        <tr>@foreach ($r['columns'] as $c)
            <td class="{{ in_array($c, $text, true) ? '' : 'num' }}">{{ in_array($c, $text, true) ? ($row[$c] ?? '') : number_format((float) ($row[$c] ?? 0), 2) }}</td>
        @endforeach</tr>
    @empty
        <tr><td colspan="{{ count($r['columns']) }}" class="muted">No entries.</td></tr>
    @endforelse
    </tbody>
</table>

@if (! empty($r['totals']))
    <table width="55%" align="right" class="grid" style="margin-top: 3mm;">
        @foreach ($r['totals'] as $k => $val)
            <tr><td class="bold">{{ ucwords(str_replace('_', ' ', $k)) }}</td><td class="num bold">{{ number_format((float) $val, 2) }}</td></tr>
        @endforeach
    </table>
@endif
<p class="small muted" style="clear: both; margin-top: 6mm;">Printed {{ $printed_at }} · Rs (PKR)</p>
</body></html>
