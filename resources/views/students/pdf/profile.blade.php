@php
    /**
     * Admission form, A4, English only, laser friendly (pure black lines >= 0.5pt, no fills, vector tick boxes).
     * Page 1: letterhead, student + photo, contacts, guardian, applied for, admission type / certification / computer knowledge,
     * declaration and signatures. Page 2: programmes, fee schedule, terms. Every field of the legacy printed profile is here.
     * @var \App\Models\Student\Student $student
     */
    $d = $detail;
    $box = fn (bool $on) => '<img src="data:image/svg+xml;base64,'.base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10"><rect x="0.5" y="0.5" width="9" height="9" fill="none" stroke="#000" stroke-width="0.8"/>'
        .($on ? '<path d="M2 5.2 L4.2 7.4 L8.2 2.6" fill="none" stroke="#000" stroke-width="1.5"/>' : '').'</svg>'
    ).'" style="width: 3.2mm; height: 3.2mm; vertical-align: middle;" />';
    $title = match ($d['gender']) { 'female' => 'Ms.', 'male' => 'Mr.', default => '' };
    $primary = collect($d['guardians'])->firstWhere('is_primary', true) ?? ($d['guardians'][0] ?? null);
    $rel = fn (?string $r) => $r ? ucfirst(str_replace('_', ' ', $r)) : '';
    $cnic = fn (?string $c) => $c && strlen($c) === 13 ? substr($c, 0, 5).'-'.substr($c, 5, 7).'-'.substr($c, 12) : ($c ?: '');
    $money = fn (float $v) => number_format($v, 0);
    $phones = collect([$branch?->phone, $company?->phone])->filter()->unique()->implode(' · ');
    $chunks = fn (array $list, int $n) => array_chunk($list, max(1, (int) ceil(count($list) / $n)));
    $fs = collect($fees);
@endphp
<html>
<head>
<style>
    @page { margin: 11mm 12mm 13mm 12mm; footer: html_foot; }
    body { font-family: {{ $fonts['sans'] }}; font-size: 9pt; color: #000; }
    table { border-collapse: collapse; }
    .inst { font-size: 15pt; font-weight: bold; letter-spacing: 0.2pt; }
    .sub { font-size: 8pt; color: #222; }
    .doc { font-size: 12pt; font-weight: bold; letter-spacing: 2pt; }
    .hair { border-bottom: 0.6pt solid #000; }
    h3 { font-size: 8.5pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; margin: 7pt 0 2pt 0; }
    table.f { width: 100%; }
    table.f td { padding: 2.2pt 3pt 1.6pt 3pt; vertical-align: bottom; }
    td.k { font-size: 7.4pt; color: #333; white-space: nowrap; width: 1%; padding-left: 0; }
    td.v { border-bottom: 0.5pt solid #000; font-size: 9.5pt; }
    table.t { width: 100%; }
    table.t th { font-size: 7.4pt; text-align: left; font-weight: bold; border-bottom: 0.8pt solid #000; padding: 2pt 3pt; }
    table.t td { border-bottom: 0.5pt solid #777; padding: 2.2pt 3pt; font-size: 8.6pt; vertical-align: top; }
    table.t td.n, table.t th.n { text-align: right; }
    table.fee td, table.fee th { font-size: 7.8pt; padding: 2pt 2.4pt; }
    table.t tr.tot td { border-top: 0.8pt solid #000; border-bottom: 0; font-weight: bold; }
    table.ticks td { padding: 1pt 2pt 1pt 0; font-size: 8.4pt; vertical-align: top; }
    .sig td.l { height: 24pt; }
    .sig td.l { border-bottom: 0.5pt solid #000; }
    .cap { font-size: 7.4pt; color: #333; padding-top: 2pt; }
    ol.terms { margin: 2pt 0 0 0; padding-left: 12pt; font-size: 8.2pt; }
    ol.terms li { margin-bottom: 2pt; }
</style>
</head>
<body>
<htmlpagefooter name="foot">
    <table width="100%" style="font-size: 7pt; color: #333;"><tr>
        <td>{{ $company?->name }} · Admission form {{ $student->admission_no }} · printed {{ $printed_at->format('d-M-Y H:i') }}</td>
        <td style="text-align: right;">Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>

{{-- Letterhead: no boxes, one hairline --}}
<table width="100%" class="hair">
    <tr>
        <td width="20mm" style="vertical-align: middle; padding-bottom: 4pt;">@if ($logo)<img src="{{ $logo }}" style="height: 17mm; max-width: 19mm;" />@endif</td>
        <td style="vertical-align: middle; padding: 0 4pt 4pt 4pt;">
            <div class="inst">{{ $company?->name }}</div>
            <div class="sub">{{ $branch?->name }}{{ $branch?->address ? ' · '.$branch->address : '' }}{{ $branch?->city ? ', '.$branch->city : '' }}</div>
            <div class="sub">{{ $phones }}{{ $company?->email ? ' · '.$company->email : '' }}{{ $company?->website ? ' · '.$company->website : '' }}</div>
        </td>
        <td width="22mm" style="text-align: right; vertical-align: middle; padding-bottom: 4pt;"><img src="{{ $qr }}" style="width: 21mm; height: 21mm;" /></td>
    </tr>
</table>
<table width="100%" style="margin-top: 5pt;">
    <tr>
        <td class="doc">ADMISSION FORM</td>
        <td style="text-align: right; font-size: 9pt;">Admission no. <b style="font-size: 11pt;">{{ $student->admission_no }}</b> &nbsp; · &nbsp; Date <b>{{ $student->admitted_on->format('d-M-Y') }}</b> &nbsp; · &nbsp; Branch <b>{{ $branch?->code }}</b></td>
    </tr>
</table>

{{-- Student + photo (one table; the photo spans the rows) --}}
<h3>Student</h3>
<table class="f">
    <tr><td class="k">Full name</td><td class="v" colspan="3"><b style="font-size: 11pt;">{{ trim($title.' '.$student->full_name) }}</b></td>
        <td rowspan="7" style="width: 39mm; padding: 0 0 0 4mm; vertical-align: top; text-align: right;">
            @if ($photo)
                <img src="{{ $photo }}" style="width: 35mm; height: 45mm; border: 0.6pt solid #000;" />
            @else
                <div style="width: 35mm; height: 45mm; border: 0.6pt solid #000; text-align: center; font-size: 7pt; color: #555;"><br /><br /><br /><br /><br />Paste photo<br />35 × 45 mm</div>
            @endif
        </td></tr>
    <tr><td class="k">{{ $primary ? $rel($primary['relationship']).' name' : 'Guardian' }}</td><td class="v" colspan="3">{{ $primary['name'] ?? '' }}</td></tr>
    <tr><td class="k">Gender</td><td class="v" width="30%">{{ ucfirst($d['gender']) }}</td><td class="k">Date of birth</td><td class="v" width="30%">{{ $student->dob?->format('d-M-Y') }}{{ $d['age'] !== null ? ' ('.$d['age'].' years)' : '' }}</td></tr>
    <tr><td class="k">CNIC / B-Form</td><td class="v">{{ $d['cnic_formatted'] ?? '' }}</td><td class="k">Blood group</td><td class="v">{{ $d['blood_group']['en'] ?? '' }}</td></tr>
    <tr><td class="k">Qualification</td><td class="v">{{ $d['qualification']['en'] ?? '' }}</td><td class="k">District</td><td class="v">{{ $d['district']['en'] ?? '' }}</td></tr>
    <tr><td class="k">Address</td><td class="v" colspan="3">{{ $d['address'] }}</td></tr>
    <tr><td class="k">Heard about us</td><td class="v">{{ $d['referral_source']['en'] ?? '' }}</td><td class="k">Status</td><td class="v">{{ $d['status']['en'] ?? '' }}</td></tr>
</table>

{{-- Contacts: every number --}}
<h3>Contacts</h3>
<table class="t">
    <tr><th width="16%">Type</th><th>Number / e-mail</th><th>Network</th><th class="n">Primary</th><th class="n">SMS alerts</th><th class="n">WhatsApp</th><th class="n">E-mail</th></tr>
    @forelse ($d['contacts'] as $c)
        <tr><td>{{ ucfirst($c['kind']) }}{{ $c['label'] && strcasecmp($c['label'], $c['kind']) !== 0 ? ' · '.$c['label'] : '' }}</td><td><b>{{ $c['display'] }}</b></td><td>{{ $c['network'] ?? '' }}</td>
            <td class="n">{!! $box((bool) $c['is_primary']) !!}</td><td class="n">{!! $box((bool) $c['sms_opt_in']) !!}</td><td class="n">{!! $box((bool) $c['whatsapp_opt_in']) !!}</td><td class="n">{!! $box((bool) $c['email_opt_in']) !!}</td></tr>
    @empty
        <tr><td colspan="7" style="height: 12pt;"></td></tr>
    @endforelse
</table>

{{-- Guardians --}}
<h3>Guardian and emergency contact</h3>
<table class="t">
    <tr><th width="16%">Relationship</th><th>Name</th><th>CNIC</th><th>Occupation</th><th>Contact numbers</th><th class="n">Emergency</th></tr>
    @forelse ($d['guardians'] as $g)
        <tr><td>{{ $rel($g['relationship']) }}</td><td><b>{{ $g['name'] }}</b></td><td>{{ $cnic($g['cnic']) }}</td><td>{{ $g['occupation'] }}</td>
            <td>{{ collect($g['contacts'])->pluck('display')->join(', ') }}</td><td class="n">{!! $box((bool) $g['is_emergency']) !!}</td></tr>
    @empty
        <tr><td colspan="6" style="height: 12pt;"></td></tr>
    @endforelse
</table>

{{-- Applied for --}}
<h3>Applied for</h3>
<table width="100%">
    <tr>
        @foreach ($chunks($programs, 3) as $col)
            <td width="33.3%" style="vertical-align: top; padding-right: 4pt;">
                <table class="ticks">@foreach ($col as $p)<tr><td width="4.5mm">{!! $box($p['on']) !!}</td><td>{{ $p['name'] }}</td></tr>@endforeach</table>
            </td>
        @endforeach
    </tr>
</table>

{{-- Admission type / certification required / computer knowledge --}}
<table width="100%" style="margin-top: 3pt;">
    <tr>
        @foreach ($choices as $label => $list)
            <td width="33.3%" style="vertical-align: top; padding-right: 4pt;">
                <h3>{{ $label }}</h3>
                <table class="ticks">@forelse ($list as $o)<tr><td width="4.5mm">{!! $box($o['on']) !!}</td><td>{{ $o['label'] }}</td></tr>@empty<tr><td>—</td></tr>@endforelse</table>
            </td>
        @endforeach
    </tr>
</table>

{{-- Declaration and signatures --}}
<h3>Declaration</h3>
<div style="font-size: 8.4pt;">I confirm that the information above is correct. I have read the terms overleaf and agree to follow the rules of the institute and to pay the fee on the due dates.</div>
<table width="100%" class="sig">
    <tr><td class="l" width="23%"></td><td width="2.6%"></td><td class="l" width="23%"></td><td width="2.6%"></td><td class="l" width="23%"></td><td width="2.6%"></td><td class="l" width="23%"></td></tr>
    <tr><td class="cap">Student signature</td><td></td><td class="cap">Guardian signature</td><td></td><td class="cap">Admission officer</td><td></td><td class="cap">Date</td></tr>
</table>

{{-- Page 2: programmes, fee schedule, terms --}}
<pagebreak />
<table width="100%" class="hair">
    <tr>
        <td style="padding-bottom: 3pt;"><b style="font-size: 11pt;">{{ trim($title.' '.$student->full_name) }}</b> <span class="sub">· {{ $student->admission_no }}{{ $primary ? ' · '.$rel($primary['relationship']).' '.$primary['name'] : '' }}</span></td>
        <td style="text-align: right; padding-bottom: 3pt;" class="sub">{{ $company?->short_name ?: $company?->name }} · {{ $branch?->name }}</td>
    </tr>
</table>

<h3>Programmes</h3>
<table class="t">
    <tr><th>Programme</th><th>Pace</th><th>Enrolled</th><th>Joining</th><th>Status</th></tr>
    @forelse ($enrolments as $e)
        <tr><td><b>{{ $e->program?->name }}</b></td><td>{{ $e->pacePlan?->name }}</td><td>{{ $e->enrolled_on->format('d-M-Y') }}</td><td>{{ $e->joining_date->format('d-M-Y') }}</td><td>{{ ucfirst($e->status->value) }}</td></tr>
    @empty
        <tr><td colspan="5">Not enrolled yet.</td></tr>
    @endforelse
</table>

<h3>Fee schedule</h3>
<table class="t fee">
    <tr><th>Voucher</th><th>Time</th><th>Course / fee</th><th>Fee date</th><th>Due date</th><th class="n">Amount</th><th class="n">Late fine</th><th class="n">Paid</th><th class="n">Balance</th><th>Status</th></tr>
    @forelse ($fees as $f)
        <tr>
            <td>{{ $f['number'] ?: '—' }}</td><td>{{ $f['time'] }}</td><td>{{ $f['what'] }}</td>
            <td>{{ \Carbon\CarbonImmutable::parse($f['issue'])->format('d-M-y') }}</td>
            <td>{{ \Carbon\CarbonImmutable::parse($f['due'])->format('d-M-y') }}</td>
            <td class="n">{{ $money($f['amount'] - $f['discount']) }}@if ($f['discount'] > 0)<br /><span style="font-size: 6.8pt;">* less {{ $money($f['discount']) }} discount</span>@endif</td>
            <td class="n">{{ $f['fine'] > 0 ? $money($f['fine']) : '' }}</td>
            <td class="n">{{ $f['paid'] > 0 ? $money($f['paid']) : '' }}</td><td class="n">{{ $money($f['balance']) }}</td><td>{{ ucfirst($f['status']) }}</td>
        </tr>
    @empty
        <tr><td colspan="10">No fee scheduled yet.</td></tr>
    @endforelse
    @if ($fs->isNotEmpty())
        <tr class="tot"><td colspan="5">Total ({{ $fs->count() }}){{ $fs->sum('discount') > 0 ? ' · discount '.$money($fs->sum('discount')) : '' }}</td><td class="n">{{ $money($fs->sum('amount') - $fs->sum('discount')) }}</td><td class="n">{{ $money($fs->sum('fine')) }}</td><td class="n">{{ $money($fs->sum('paid')) }}</td><td class="n">{{ $money($fs->sum('balance')) }}</td><td></td></tr>
    @endif
</table>
<div class="sub" style="margin-top: 2pt;">Amounts in {{ $company?->currency ?? 'PKR' }}. Scheduled vouchers are issued before their fee date; a late fine may apply after the due date.</div>

@if (! empty($assessments))
<h3>Student assessment</h3>
<table class="t">
    <tr><th width="4%">#</th><th>Date</th><th>Course</th><th>Tutor</th><th>Examiner</th><th class="n">Obtained</th><th class="n">%</th></tr>
    @foreach ($assessments as $i => $a)
        <tr><td>{{ $i + 1 }}</td><td style="white-space: nowrap;">{{ \Carbon\CarbonImmutable::parse($a['date'])->format('d-M-y') }}</td><td>{{ $a['course'] }}</td><td>{{ $a['tutor'] }}</td><td>{{ $a['examiner'] }}</td>
            <td class="n">{{ rtrim(rtrim(number_format($a['obtained'], 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($a['max'], 2), '0'), '.') }}</td><td class="n">{{ $a['percent'] !== null ? $a['percent'].'%' : '' }}</td></tr>
    @endforeach
</table>
@endif

@if (! empty($remarks))
<h3>Official remarks</h3>
<table class="t">
    <tr><th width="16%">Date</th><th>Remark</th><th width="18%">By</th></tr>
    @foreach ($remarks as $r)
        <tr><td>{{ \Carbon\CarbonImmutable::parse($r['at'])->format('d-M-Y') }}</td><td>{{ $r['body'] }}</td><td>{{ $r['by'] }}</td></tr>
    @endforeach
</table>
@endif

<h3>Terms and conditions</h3>
<ol class="terms">
    @foreach ($terms as $term)
        <li>{{ $term }}</li>
    @endforeach
</ol>

<table width="100%" class="sig" style="margin-top: 6pt;">
    <tr><td class="l" width="30%"></td><td width="5%"></td><td class="l" width="30%"></td><td width="5%"></td><td class="l" width="30%"></td></tr>
    <tr><td class="cap">Student signature</td><td></td><td class="cap">Guardian signature</td><td></td><td class="cap">Accounts / admission office</td></tr>
</table>
</body>
</html>
