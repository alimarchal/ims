<html><head>@include('billing.pdf._style')
<style> body { font-size: 8pt; } td { padding: 0.5mm 0; } .line { border-top: 0.6px dashed #000; margin: 1.5mm 0; } </style></head>
<body>
<div class="center bold" style="font-size: 10.5pt;">{{ $company?->name }}</div>
<div class="center">{{ $branch?->name }}@if ($branch?->code) ({{ $branch->code }})@endif</div>
<div class="center small">{{ trim(($branch?->address ?? $company?->address).' '.($branch?->city ?? $company?->city)) }}</div>
@if ($branch?->phone ?? $company?->phone)<div class="center small">Tel: {{ \App\Support\Validation\Pk::displayPhone($branch?->phone ?? $company?->phone) }}</div>@endif
<div class="line"></div>
<div class="center bold" style="font-size: 10pt;">RECEIPT {{ $payment->number }}</div>
<table width="100%">
    <tr><td>Date</td><td class="right">{{ $payment->received_on->format('d-M-Y') }} {{ $payment->created_at?->format('H:i') }}</td></tr>
    <tr><td>Student</td><td class="right">{{ $student?->full_name }}</td></tr>
    <tr><td>ID</td><td class="right">{{ $student?->admission_no }}</td></tr>
    <tr><td>Method</td><td class="right">{{ $payment->method->label('en') }}</td></tr>
    @if ($payment->reference)<tr><td>Ref</td><td class="right">{{ $payment->reference }}</td></tr>@endif
</table>
<div class="line"></div>
<table width="100%">
@foreach ($payment->allocations as $a)
    <tr><td>{{ $a->invoice?->number ?? 'Advance' }}<br><span class="small">{{ \Illuminate\Support\Str::limit($a->invoice?->lines->pluck('description')->implode(', '), 40) }}</span>@if ((float) $a->invoice?->discount_total > 0)<br><span class="small">Discount Rs {{ number_format((float) $a->invoice->discount_total, 2) }}</span>@endif</td>
        <td class="right">{{ number_format((float) $a->amount, 2) }}</td></tr>
@endforeach
@if ((float) $credit_left > 0)<tr><td>Advance</td><td class="right">{{ number_format((float) $credit_left, 2) }}</td></tr>@endif
</table>
<div class="line"></div>
<table width="100%"><tr><td class="bold" style="font-size: 11pt;">TOTAL Rs</td><td class="right bold" style="font-size: 11pt;">{{ number_format((float) $payment->amount, 2) }}</td></tr></table>
<div class="small">{{ $words_en }}</div>
<div class="ur" dir="rtl" style="font-size: 10pt;">{{ $words_ur }}</div>
<div class="line"></div>
<table width="100%"><tr><td>Balance due</td><td class="right bold">Rs {{ number_format((float) $student_balance, 2) }}</td></tr>
<tr><td>Received by</td><td class="right">{{ $payment->receiver?->name }}</td></tr></table>
@if ($payment->status->value === 'void')<div class="center bold" style="font-size: 12pt;">*** VOID ***</div><div class="center small">{{ $payment->void_reason }}</div>@endif
@if ($qr)<div class="center" style="margin-top: 2mm;"><img src="{{ $qr }}" style="width: 22mm; height: 22mm;"></div>@endif
<div class="center small">Computer generated receipt. Thank you!</div>
</body></html>
