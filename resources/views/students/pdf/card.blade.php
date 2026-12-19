@php
    $d = $detail;
@endphp
<html>
<head>
<style>
    body { font-family: {{ $fonts['sans'] }}; font-size: 7pt; color: #000; margin: 0; }
    .k { font-size: 5.6pt; color: #333; text-transform: uppercase; letter-spacing: 0.3pt; }
    .v { font-size: 7.6pt; font-weight: bold; }
</style>
</head>
<body>
<div style="position: absolute; left: 1.2mm; top: 1.2mm; width: 83.2mm; height: 51.6mm; border: 0.5mm solid #000;"></div>
<div style="position: absolute; left: 3mm; top: 2.6mm; width: 80mm; border-bottom: 0.3mm solid #000; padding-bottom: 0.8mm;">
    <table width="100%"><tr>
        <td style="font-size: 8.5pt; font-weight: bold;">{{ \Illuminate\Support\Str::limit($company?->short_name ?: $company?->name, 30) }}</td>
        <td style="text-align: right; font-size: 6.5pt; font-weight: bold; letter-spacing: 0.8pt;">STUDENT CARD</td>
    </tr></table>
</div>
<div style="position: absolute; left: 3mm; top: 10.5mm; width: 20mm; height: 25mm; border: 0.3mm solid #000;">
    @if ($photo)<img src="{{ $photo }}" style="width: 20mm; height: 25mm;" />@endif
</div>
<div style="position: absolute; left: 25.5mm; top: 10mm; width: 38mm;">
    <div class="k">Name</div><div class="v" style="font-size: 8.4pt;">{{ \Illuminate\Support\Str::limit($student->full_name, 34) }}</div>
    <div class="k" style="margin-top: 1mm;">Admission no.</div><div class="v">{{ $student->admission_no }}</div>
    <div class="k" style="margin-top: 1mm;">Programme</div><div class="v">{{ \Illuminate\Support\Str::limit($program ?? '—', 40) }}</div>
    <div class="k" style="margin-top: 1mm;">Branch</div><div class="v">{{ \Illuminate\Support\Str::limit($branch?->name ?? '', 40) }}</div>
</div>
<div style="position: absolute; left: 64.5mm; top: 10.5mm; width: 18mm; height: 18mm;"><img src="{{ $qr }}" style="width: 18mm; height: 18mm;" /></div>
<div style="position: absolute; left: 3mm; top: 44.5mm; width: 80mm; border-top: 0.3mm solid #000; padding-top: 0.6mm; font-size: 5.6pt;">
    <table width="100%"><tr>
        <td>Admitted {{ $student->admitted_on->format('d-M-Y') }}</td>
        <td style="text-align: right;">{{ $branch?->phone ?: $company?->phone }}</td>
    </tr></table>
</div>
</body>
</html>
