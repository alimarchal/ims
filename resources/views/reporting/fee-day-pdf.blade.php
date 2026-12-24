@php
    /** Fee desk of one day: invoices due + receipts taken, grouped by class hour, A4 portrait, black & white. */
    $F = \App\Services\Pdf\Figure::class;
    $byHour = $rows->groupBy(fn ($r) => $r['hour'] ?? 'none');
@endphp
<html>
<head>@include('print.style', ['font' => 8.5])
<style> .tick { width: 3.4mm; height: 3.4mm; border: 0.9px solid #000; } tr.hour td { font-weight: bold; border-bottom: 0.8px solid #000; padding-top: 2.4mm; } </style></head>
<body>
@include('print.footer', ['title' => 'Daily fee list '.$date->format('d-M-Y')])
@include('print.letterhead', ['title' => 'Daily Fee List', 'period' => $date->format('l, d-M-Y'),
    'details' => ['Invoices '.$totals['invoices'].', unpaid Rs '.$F::money($totals['outstanding'], 0), 'Receipts '.$totals['receipts'].', received Rs '.$F::money($totals['received'], 0)]])
<table class="grid">
    <thead><tr><th width="4%"></th><th width="10%">Type / No.</th><th>Student</th><th width="13%">Phone</th><th width="16%">Teacher · Room</th><th width="10%" class="r">Amount</th><th width="10%" class="r">Unpaid</th><th width="12%">Remarks</th></tr></thead>
    @foreach ($byHour as $hour => $list)
        <tr class="hour"><td colspan="8">{{ $hour === 'none' ? 'No class hour' : $list[0]['hour_label'] }} — {{ $list->count() }} documents, {{ $list->pluck('student_id')->unique()->count() }} students</td></tr>
        @foreach ($list as $r)
            <tr>
                <td><table style="border-collapse: collapse;"><tr><td class="tick" style="width: 3.4mm; height: 3.4mm; border: 0.9px solid #000; padding: 0;">&nbsp;</td></tr></table></td>
                <td>{{ $r['type'] === 'invoice' ? 'INV' : 'RCT' }} {{ $r['number'] }}</td>
                <td>{{ $r['admission_no'] }} · {{ $r['student'] }}</td>
                <td>{{ $r['phone'] }}</td>
                <td>{{ $r['teacher'] ?? '—' }}{{ $r['room'] ? ' · '.$r['room'] : '' }}</td>
                <td class="r">{{ $F::money((float) $r['amount'], 0) }}</td>
                <td class="r">{{ $r['type'] === 'invoice' ? $F::money((float) $r['balance'], 0) : '' }}</td>
                <td></td>
            </tr>
        @endforeach
    @endforeach
    <tr class="total"><td colspan="5">Total</td><td class="r">{{ $F::money((float) $totals['due'] + (float) $totals['received'], 0) }}</td><td class="r">{{ $F::money((float) $totals['outstanding'], 0) }}</td><td></td></tr>
</table>
@include('print.signatures', ['signs' => ['Cashier', 'Checked by', 'Approved by']])
</body>
</html>
