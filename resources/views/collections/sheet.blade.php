<html><head>@include('billing.pdf._style')
<style>
    td.box, th.box { width: 9mm; text-align: center; }
    td.entry { width: 26mm; }
    .tick { display: inline-block; width: 4.5mm; height: 4.5mm; border: 0.9px solid #000; }
    .groupbar { font-size: 12pt; font-weight: bold; margin: 0 0 2mm 0; }
</style></head>
<body>
@php($labels = ['teacher' => 'Teacher', 'room' => 'Room / lab', 'slot' => 'Time slot', 'program' => 'Program', 'branch' => 'Branch'])
@forelse ($sections as $i => $sec)
    @if ($i > 0)<pagebreak />@endif
    @include('billing.pdf._header', ['title' => 'Collection sheet', 'number' => \Carbon\Carbon::parse($date)->format('D d-M-Y')])
    <div class="groupbar">
        @if ($by){{ $labels[$by] ?? '' }}: {{ $sec['label'] !== '' ? $sec['label'] : 'Not assigned' }}@else All students @endif
        <span class="muted small"> &nbsp; due {{ $overdue ? 'up to' : 'on' }} {{ \Carbon\Carbon::parse($date)->format('d-M-Y') }}</span>
    </div>
    <table class="grid">
        <thead><tr><th style="width:7mm">#</th><th>Student</th><th>Phone</th><th>Due since</th><th class="right">Amount due</th><th class="box">Paid</th><th class="entry">Received Rs</th><th>Remarks</th></tr></thead>
        @php($sum = 0)
        @foreach ($sec['rows'] as $n => $r)
            @php($sum += $r['amount'])
            <tr>
                <td>{{ $n + 1 }}</td>
                <td>{{ $r['name'] }}<div class="small muted">{{ $r['admission_no'] }}@if ($r['invoices'] > 1) &middot; {{ $r['invoices'] }} fees @endif</div></td>
                <td class="small">{{ $r['phone'] }}</td>
                <td class="small">{{ \Carbon\Carbon::parse($r['oldest_due'])->format('d-M-y') }}</td>
                <td class="right">{{ number_format($r['amount'], 0) }}</td>
                <td class="box"><table style="margin: 0 auto; border-collapse: collapse;"><tr><td style="width: 5mm; height: 5mm; border: 0.9px solid #000; padding: 0;">&nbsp;</td></tr></table></td>
                <td class="entry">&nbsp;</td>
                <td>&nbsp;</td>
            </tr>
        @endforeach
        <tr class="total"><td></td><td>{{ count($sec['rows']) }} students</td><td></td><td class="right">Total</td><td class="right">{{ number_format($sum, 0) }}</td><td></td><td></td><td></td></tr>
    </table>
    <br><br>
    <table width="100%"><tr><td class="center" width="30%" style="border-top: 0.8px solid #000;">Collected by</td><td width="6%"></td><td class="center" width="30%" style="border-top: 0.8px solid #000;">Checked by</td><td width="6%"></td><td class="center" style="border-top: 0.8px solid #000;">Total received Rs</td></tr></table>
    <div class="small muted" style="margin-top: 3mm;">Printed {{ $printed_at }}. Tick "Paid" and write the amount; enter the receipt in Collect fee afterwards.</div>
@empty
    @include('billing.pdf._header', ['title' => 'Collection sheet', 'number' => \Carbon\Carbon::parse($date)->format('D d-M-Y')])
    <p>Nothing to collect for this selection.</p>
@endforelse
</body></html>
