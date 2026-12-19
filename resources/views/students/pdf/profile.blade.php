@php
    /** @var \App\Models\Student\Student $student */
    $d = $detail;
    $ur = fn (string $t) => '<span style="font-family: '.$fonts['urdu'].'; font-size: 11pt; color: #444;" dir="rtl">'.e($t).'</span>';
    $rel = fn (string $r) => ucfirst($r);
    $mobile = collect($d['contacts'])->firstWhere('kind', 'mobile');
    $email = collect($d['contacts'])->firstWhere('kind', 'email');
@endphp
<html>
<head>
<style>
    body { font-family: {{ $fonts['sans'] }}; font-size: 9.5pt; color: #000; }
    .head td { vertical-align: middle; }
    .inst { font-size: 15pt; font-weight: bold; }
    .muted { color: #444; font-size: 8.5pt; }
    .title { font-size: 12pt; font-weight: bold; letter-spacing: 1.5pt; border: 1.2pt solid #000; padding: 3pt 8pt; }
    table.grid { width: 100%; border-collapse: collapse; margin-top: 4pt; }
    table.grid td, table.grid th { border: 0.6pt solid #000; padding: 3.5pt 5pt; vertical-align: top; }
    table.grid th { background: {{ $bw ? '#ffffff' : '#eeeeee' }}; text-align: left; font-size: 8.5pt; }
    td.k { width: 23%; font-size: 8.5pt; color: #222; }
    h3 { font-size: 10.5pt; margin: 10pt 0 2pt 0; border-bottom: 1pt solid #000; padding-bottom: 1.5pt; }
    .photo { border: 0.8pt solid #000; border-collapse: collapse; }
    .sig td { border-top: 0.6pt solid #000; text-align: center; padding-top: 3pt; font-size: 8.5pt; }
    .foot { font-size: 7.5pt; color: #444; }
</style>
</head>
<body>
<table class="head" width="100%">
    <tr>
        <td width="16%">@if ($logo)<img src="{{ $logo }}" style="height: 18mm;" />@endif</td>
        <td width="62%" style="text-align: center;">
            <div class="inst">{{ $company?->name }}</div>
            <div class="muted">{{ $branch?->name }}{{ $branch?->address ? ' · '.$branch->address : '' }}{{ $branch?->city ? ', '.$branch->city : '' }}</div>
            <div class="muted">{{ $branch?->phone ?: $company?->phone }}{{ $company?->email ? ' · '.$company->email : '' }}</div>
            <div style="margin-top: 5pt;"><span class="title">ADMISSION PROFILE</span> {!! $ur('داخلہ پروفائل') !!}</div>
        </td>
        <td width="22%" style="text-align: right;"><img src="{{ $qr }}" style="width: 24mm; height: 24mm;" /><div class="muted" style="font-size: 6.5pt;">Scan to verify (staff)</div></td>
    </tr>
</table>

<table width="100%" style="margin-top: 8pt;">
    <tr>
        <td style="vertical-align: top; padding-right: 8pt;">
            <table class="grid">
                <tr><td class="k" width="30%">Admission no. {!! $ur('داخلہ نمبر') !!}</td><td><b style="font-size: 11pt;">{{ $student->admission_no }}</b></td></tr>
                <tr><td class="k">Name {!! $ur('نام') !!}</td><td><b style="font-size: 11pt;">{{ $student->full_name }}</b></td></tr>
                @foreach ($d['guardians'] as $g)
                    @if ($g['is_primary'])
                        <tr><td class="k">{{ $rel($g['relationship']) }} {!! $ur('سرپرست') !!}</td><td>{{ $g['name'] }}</td></tr>
                    @endif
                @endforeach
                <tr><td class="k">Gender / DOB</td><td>{{ ucfirst($d['gender']) }} · {{ $student->dob?->format('d-M-Y') ?? '—' }}{{ $d['age'] !== null ? ' ('.$d['age'].' years)' : '' }}</td></tr>
                <tr><td class="k">CNIC / B-Form</td><td>{{ $d['cnic_formatted'] ?? '—' }}</td></tr>
                <tr><td class="k">Admitted on</td><td>{{ $student->admitted_on->format('d-M-Y') }} · {{ $branch?->name }} ({{ $branch?->code }})</td></tr>
                <tr><td class="k">Status</td><td>{{ $d['status']['en'] ?? '—' }}</td></tr>
            </table>
        </td>
        <td width="34mm" style="vertical-align: top;">
            <table class="photo" cellpadding="0" cellspacing="0"><tr><td style="width: 32mm; height: 40mm; text-align: center; vertical-align: middle; color: #666; font-size: 8pt;">@if ($photo)<img src="{{ $photo }}" style="width: 32mm; height: 40mm;" />@else PHOTO<br />32 × 40 mm @endif</td></tr></table>
        </td>
    </tr>
</table>

<h3>Personal details {!! $ur('ذاتی معلومات') !!}</h3>
<table class="grid">
    <tr><td class="k">Qualification</td><td>{{ $d['qualification']['en'] ?? '—' }}</td><td class="k">District</td><td>{{ $d['district']['en'] ?? '—' }}</td></tr>
    <tr><td class="k">Blood group</td><td>{{ $d['blood_group']['en'] ?? '—' }}</td><td class="k">Computer knowledge</td><td>{{ $d['computer_knowledge']['en'] ?? '—' }}</td></tr>
    <tr><td class="k">Admission type</td><td>{{ $d['admission_type']['en'] ?? '—' }}</td><td class="k">Heard about us</td><td>{{ $d['referral_source']['en'] ?? '—' }}</td></tr>
    <tr><td class="k">Address</td><td colspan="3">{{ $d['address'] ?? '—' }}</td></tr>
</table>

<h3>Contacts {!! $ur('رابطہ') !!}</h3>
<table class="grid">
    <tr><th>Type</th><th>Number / e-mail</th><th>Network</th><th>Primary</th><th>SMS</th><th>WhatsApp</th><th>E-mail</th></tr>
    @forelse ($d['contacts'] as $c)
        <tr><td>{{ ucfirst($c['kind']) }}{{ $c['label'] ? ' ('.$c['label'].')' : '' }}</td><td>{{ $c['display'] }}</td><td>{{ $c['network'] ?? '' }}</td>
            <td>{{ $c['is_primary'] ? 'Yes' : '' }}</td><td>{{ $c['sms_opt_in'] ? 'Yes' : '' }}</td><td>{{ $c['whatsapp_opt_in'] ? 'Yes' : '' }}</td><td>{{ $c['email_opt_in'] ? 'Yes' : '' }}</td></tr>
    @empty
        <tr><td colspan="7">—</td></tr>
    @endforelse
</table>

<h3>Guardians {!! $ur('سرپرست') !!}</h3>
<table class="grid">
    <tr><th>Relationship</th><th>Name</th><th>CNIC</th><th>Occupation</th><th>Contact</th><th>Emergency</th></tr>
    @forelse ($d['guardians'] as $g)
        <tr><td>{{ $rel($g['relationship']) }}{{ $g['is_primary'] ? ' (primary)' : '' }}</td><td>{{ $g['name'] }}</td>
            <td>{{ $g['cnic'] ? substr($g['cnic'], 0, 5).'-'.substr($g['cnic'], 5, 7).'-'.substr($g['cnic'], 12) : '' }}</td><td>{{ $g['occupation'] }}</td>
            <td>{{ collect($g['contacts'])->pluck('display')->join(', ') }}</td><td>{{ $g['is_emergency'] ? 'Yes' : '' }}</td></tr>
    @empty
        <tr><td colspan="6">—</td></tr>
    @endforelse
</table>

<h3>Programmes {!! $ur('کورسز') !!}</h3>
<table class="grid">
    <tr><th>Programme</th><th>Pace</th><th>Enrolled</th><th>Joining</th><th>Status</th></tr>
    @forelse ($enrolments as $e)
        <tr><td>{{ $e->program?->name }}</td><td>{{ $e->pacePlan?->name }}</td><td>{{ $e->enrolled_on->format('d-M-Y') }}</td><td>{{ $e->joining_date->format('d-M-Y') }}</td><td>{{ ucfirst($e->status->value) }}</td></tr>
    @empty
        <tr><td colspan="5">Not enrolled yet.</td></tr>
    @endforelse
</table>

<p style="margin-top: 10pt; font-size: 8.5pt;">I confirm that the information above is correct and I will follow the rules of the institute.</p>
<table width="100%" class="sig" style="margin-top: 22pt;">
    <tr><td width="30%">Student signature</td><td width="5%" style="border: 0;"></td><td width="30%">Guardian signature</td><td width="5%" style="border: 0;"></td><td width="30%">Admission officer</td></tr>
</table>
<p class="foot" style="margin-top: 12pt;">Printed {{ $printed_at->format('d-M-Y H:i') }} · {{ $company?->short_name ?: $company?->name }} · Record {{ $student->admission_no }}</p>
</body>
</html>
