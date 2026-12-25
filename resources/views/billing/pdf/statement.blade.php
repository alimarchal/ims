@php($F = \App\Services\Pdf\Figure::class)
<html><head>@include('print.style')</head>
<body>
@include('print.footer', ['title' => 'Student statement '.$student?->admission_no])
@include('print.letterhead', ['title' => 'Student Account Statement', 'period' => 'As at '.now()->format('d-M-Y')])
@include('billing.pdf._student')
<table class="grid">
    <thead><tr><th>Date</th><th>Document</th><th>Details</th><th class="right">Debit</th><th class="right">Credit</th><th class="right">Balance</th></tr></thead>
    @foreach ($statement['rows'] as $r)
        <tr><td>{{ \Carbon\Carbon::parse($r['date'])->format('d-M-Y') }}</td><td>{{ $r['number'] }}</td><td>{{ $r['text'] }}</td>
            <td class="right">{{ $F::money($r['debit']) }}</td>
            <td class="right">{{ $F::money($r['credit']) }}</td>
            <td class="right">{{ $F::money($r['balance']) }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3" class="right">Totals</td><td class="right">{{ $F::money($statement['totals']['debit']) }}</td>
        <td class="right">{{ $F::money($statement['totals']['credit']) }}</td><td class="right">{{ $F::money($statement['totals']['balance']) }}</td></tr>
</table>
<p>Balance {{ (float) $statement['totals']['balance'] >= 0 ? 'due' : 'in advance' }}: <b>Rs {{ number_format(abs((float) $statement['totals']['balance']), 2) }}</b>
   &nbsp; Overdue: <b>Rs {{ $F::money($statement['totals']['overdue']) }}</b>
   &nbsp; Upcoming (not issued yet): <b>Rs {{ $F::money($statement['totals']['upcoming']) }}</b></p>
@if (isset($words_en) && $words_en !== '')<p><span class="muted">Balance in words:</span> {{ $words_en }}</p><p class="ur" dir="rtl">{{ $words_ur }}</p>@endif
@include('print.signatures', ['signs' => ['Prepared by', 'Checked by', 'Student / guardian']])
</body></html>
