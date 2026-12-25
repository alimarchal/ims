<html><head>@include('billing.pdf._style')
<style> body { font-size: 8pt; } td { padding: 0.5mm 0; } .line { border-top: 0.6px dashed #000; margin: 1.5mm 0; } </style></head>
<body>
<div class="center bold" style="font-size: 10.5pt;">{{ $company?->name }}</div>
<div class="center">{{ $branch?->name }}@if ($branch?->code) ({{ $branch->code }})@endif</div>
<div class="center small">{{ trim(($branch?->address ?? $company?->address).' '.($branch?->city ?? $company?->city)) }}</div>
@if ($branch?->phone ?? $company?->phone)<div class="center small">Tel: {{ \App\Support\Validation\Pk::displayPhone($branch?->phone ?? $company?->phone) }}</div>@endif
<div class="line"></div>
<div class="center bold" style="font-size: 10pt;">FEE INVOICE {{ $invoice->number ?? '(not issued)' }}</div>
<table width="100%">
    <tr><td>Student</td><td class="right bold">{{ $student?->full_name }}</td></tr>
    <tr><td>ID</td><td class="right">{{ $student?->admission_no }}</td></tr>
    @if ($invoice->enrollment?->program)<tr><td>Program</td><td class="right">{{ $invoice->enrollment->program->name }}</td></tr>@endif
    <tr><td>Issue date</td><td class="right">{{ $invoice->issue_date->format('d-M-Y') }}</td></tr>
    <tr><td class="bold">Due date</td><td class="right bold">{{ $invoice->due_date->format('d-M-Y') }}</td></tr>
</table>
<div class="line"></div>
<table width="100%">
@foreach ($invoice->lines as $line)
    <tr><td>{{ $line->description }}@if ((float) $line->discount_amount > 0)<br><span class="small">Discount {{ number_format((float) $line->discount_amount, 2) }}</span>@endif</td>
        <td class="right" style="white-space: nowrap;">{{ number_format((float) $line->amount, 2) }}</td></tr>
@endforeach
</table>
<div class="line"></div>
<table width="100%">
    <tr><td>Total</td><td class="right">{{ number_format((float) $invoice->total, 2) }}</td></tr>
    @if ((float) $invoice->paid_amount > 0)<tr><td>Paid</td><td class="right">{{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>@endif
    @if ($invoice->status->value !== 'void')<tr><td class="bold" style="font-size: 11pt;">{{ (float) $invoice->balance > 0 ? 'DUE Rs' : 'PAID IN FULL' }}</td><td class="right bold" style="font-size: 11pt;">{{ (float) $invoice->balance > 0 ? number_format((float) $invoice->balance, 2) : '' }}</td></tr>@endif
</table>
@if ($invoice->status->value === 'void')<div class="center bold" style="font-size: 12pt;">*** VOID ***</div>@endif
@if ($qr)<div class="center" style="margin-top: 2mm;"><img src="{{ $qr }}" style="width: 22mm; height: 22mm;"></div>@endif
@if ($invoice->status->value !== 'void')<div class="center small">Please pay by the due date. Thank you!</div>@endif
</body></html>
