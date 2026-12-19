@php
    /** Fee desk of one day: invoices due + receipts taken, grouped by class hour, A4 portrait, black & white. */
    $byHour = $rows->groupBy(fn ($r) => $r['hour'] ?? 'none');
@endphp
<html>
<head>
<style>
    @page { margin: 10mm 9mm 12mm 9mm; footer: html_foot; }
    body { font-family: {{ $fonts['sans'] }}; font-size: 8.5pt; color: #000; }
    .inst { font-size: 12.5pt; font-weight: bold; }
    .muted { color: #333; font-size: 7.5pt; }
    table.g { width: 100%; border-collapse: collapse; }
    table.g th, table.g td { border: 0.5pt solid #555; padding: 2.5pt 4pt; }
    table.g thead th { border-bottom: 1pt solid #000; text-align: left; font-size: 7.5pt; }
    .r { text-align: right; }
    tr.hour td { background: #e6e6e6; font-weight: bold; }
    tr.total td { font-weight: bold; border-top: 1pt solid #000; }
    .box { width: 9pt; height: 9pt; border: 0.8pt solid #000; display: inline-block; }
</style>
</head>
<body>
<htmlpagefooter name="foot">
    <table width="100%" class="muted"><tr>
        <td>{{ $company?->name }} · Fee desk {{ $date->format('d-M-Y') }} · printed {{ now()->format('d-M-Y H:i') }} by {{ $printedBy }}</td>
        <td class="r">Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>
<table width="100%"><tr>
    <td><div class="inst">{{ $company?->name }}</div><div class="muted">{{ $branch?->name ?? 'All branches' }}</div><b>Fee desk — invoices due and receipts</b></td>
    <td class="r"><b style="font-size: 10pt">{{ $date->format('l, d-M-Y') }}</b><br>
        <span class="muted">Invoices {{ $totals['invoices'] }} (Rs {{ number_format((float) $totals['outstanding']) }} unpaid) · Receipts {{ $totals['receipts'] }} (Rs {{ number_format((float) $totals['received']) }})</span></td>
</tr></table>
<table class="g" style="margin-top: 5pt">
    <thead><tr><th width="4%"></th><th width="10%">Type / No.</th><th>Student</th><th width="13%">Phone</th><th width="16%">Teacher · Room</th><th width="10%" class="r">Amount</th><th width="10%" class="r">Unpaid</th><th width="12%">Remarks</th></tr></thead>
    @foreach ($byHour as $hour => $list)
        <tr class="hour"><td colspan="8">{{ $hour === 'none' ? 'No class hour' : $list[0]['hour_label'] }} — {{ $list->count() }} documents, {{ $list->pluck('student_id')->unique()->count() }} students</td></tr>
        @foreach ($list as $r)
            <tr>
                <td><span class="box"></span></td>
                <td>{{ $r['type'] === 'invoice' ? 'INV' : 'RCT' }} {{ $r['number'] }}</td>
                <td>{{ $r['admission_no'] }} · {{ $r['student'] }}</td>
                <td>{{ $r['phone'] }}</td>
                <td>{{ $r['teacher'] ?? '—' }}{{ $r['room'] ? ' · '.$r['room'] : '' }}</td>
                <td class="r">{{ number_format((float) $r['amount']) }}</td>
                <td class="r">{{ $r['type'] === 'invoice' ? number_format((float) $r['balance']) : '' }}</td>
                <td></td>
            </tr>
        @endforeach
    @endforeach
    <tr class="total"><td colspan="5">Total</td><td class="r">{{ number_format((float) $totals['due'] + (float) $totals['received']) }}</td><td class="r">{{ number_format((float) $totals['outstanding']) }}</td><td></td></tr>
</table>
<p class="muted" style="margin-top: 14pt">Cashier signature: ______________________ &nbsp;&nbsp; Checked by: ______________________</p>
</body>
</html>
