<html><head>@include('billing.pdf._style')</head>
<body>
@include('billing.pdf._header', ['title' => 'Student statement'])
@include('billing.pdf._student')
<table class="grid">
    <thead><tr><th>Date</th><th>Document</th><th>Details</th><th class="right">Debit</th><th class="right">Credit</th><th class="right">Balance</th></tr></thead>
    @foreach ($statement['rows'] as $r)
        <tr><td>{{ \Carbon\Carbon::parse($r['date'])->format('d-M-Y') }}</td><td>{{ $r['number'] }}</td><td>{{ $r['text'] }}</td>
            <td class="right">{{ (float) $r['debit'] > 0 ? number_format((float) $r['debit'], 2) : '' }}</td>
            <td class="right">{{ (float) $r['credit'] > 0 ? number_format((float) $r['credit'], 2) : '' }}</td>
            <td class="right">{{ number_format((float) $r['balance'], 2) }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3" class="right">Totals</td><td class="right">{{ number_format((float) $statement['totals']['debit'], 2) }}</td>
        <td class="right">{{ number_format((float) $statement['totals']['credit'], 2) }}</td><td class="right">{{ number_format((float) $statement['totals']['balance'], 2) }}</td></tr>
</table>
<p>Balance {{ (float) $statement['totals']['balance'] >= 0 ? 'due' : 'in advance' }}: <b>Rs {{ number_format(abs((float) $statement['totals']['balance']), 2) }}</b>
   &nbsp; Overdue: <b>Rs {{ number_format((float) $statement['totals']['overdue'], 2) }}</b>
   &nbsp; Upcoming (not issued yet): <b>Rs {{ number_format((float) $statement['totals']['upcoming'], 2) }}</b></p>
@if (isset($words_en) && $words_en !== '')<p><span class="muted">Balance in words:</span> {{ $words_en }}</p><p class="ur" dir="rtl">{{ $words_ur }}</p>@endif
@include('billing.pdf._footer')
</body></html>
