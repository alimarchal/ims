@php
    /** Student history report: A4 portrait, black & white, page x of y. Enrolments, marks (who/when), fee dues, full timeline. */
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d-M-Y') : '—';
    $money = fn ($v) => 'Rs '.number_format((float) $v, 0);
    $label = fn (?string $s) => $s ? ucfirst(str_replace('_', ' ', $s)) : '';
    $courses = $academics['courses'] ?? [];
    $dues = $academics['dues'] ?? null;
    $describe = function (array $e) use ($label, $money) {
        return match ($e['type']) {
            'lifecycle' => ucfirst(str_replace('_', ' ', $e['event'])).(($e['from'] ?? null) || ($e['to'] ?? null) ? ' ('.implode(' → ', array_filter([$label($e['from'] ?? null), $label($e['to'] ?? null)])).')' : '')
                .(($e['program'] ?? null) ? ' · '.$e['program'] : '').(($e['return_on'] ?? null) ? ' · expected back '.\Carbon\Carbon::parse($e['return_on'])->format('d-M-Y') : ''),
            'enrolment' => 'Enrolled in '.($e['program'] ?? '—').' ('.$label($e['status'] ?? null).')',
            'marks' => ($e['event'] === 'attempt'
                ? 'Attempt '.($e['attempt'] ?? 1).' · '.($e['course'] ?? '').' · '.($e['passed'] ? 'Pass' : 'Fail').(($e['percent'] ?? null) !== null ? ' ('.$e['percent'].'%)' : '')
                : 'Marks · '.($e['course'] ?? '').' · '.rtrim(rtrim((string) $e['obtained'], '0'), '.').'/'.rtrim(rtrim((string) $e['max'], '0'), '.')),
            'certificate' => ($e['event'] === 'revoked' ? 'Certificate revoked ' : 'Certificate issued ').($e['serial'] ?? '').(($e['grade'] ?? null) ? ' · grade '.$e['grade'] : ''),
            'payment' => match ($e['event']) { 'refund' => 'Refund ', 'payment_void' => 'Payment voided ', default => 'Payment ' }.$money($e['amount'] ?? 0).' · '.($e['number'] ?? ''),
            'message' => 'Message by '.(['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'e-mail'][$e['channel'] ?? ''] ?? $e['channel'] ?? '').' ('.($e['status'] ?? '').')'.(($e['subject'] ?? null) ? ' · '.$e['subject'] : ''),
            'transfer' => 'Transferred '.($e['from'] ?? '').' → '.($e['to'] ?? ''),
            default => 'Document added: '.$label($e['kind'] ?? ''),
        };
    };
@endphp
<html>
<head>
<style>
    @page { margin: 12mm 12mm 14mm 12mm; footer: html_foot; }
    body { font-family: {{ $fonts['sans'] }}; font-size: 8.5pt; color: #000; }
    .head td { vertical-align: bottom; }
    .inst { font-size: 13pt; font-weight: bold; }
    .muted { color: #444; font-size: 7.5pt; }
    .title { font-size: 11pt; font-weight: bold; margin-top: 2pt; }
    .rule { border-bottom: 0.6pt solid #000; margin: 4pt 0 6pt; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th, table.grid td { border: 0.5pt solid #444; padding: 2.5pt 4pt; vertical-align: top; }
    table.grid th { font-size: 7.5pt; text-align: left; border-bottom: 0.8pt solid #000; }
    table.info td { padding: 1.5pt 6pt 1.5pt 0; }
    .r { text-align: right; } .c { text-align: center; }
    h2 { font-size: 9.5pt; margin: 9pt 0 3pt; }
    .small { font-size: 7.5pt; }
</style>
</head>
<body>
<htmlpagefooter name="foot">
    <table width="100%" class="muted"><tr>
        <td>{{ $company?->name }} · Student history {{ $student->admission_no }} · printed {{ now()->format('d-M-Y H:i') }} by {{ $printedBy }}</td>
        <td class="r">Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>

<table class="head" width="100%"><tr>
    <td>
        <div class="inst">{{ $company?->name }}</div>
        <div class="muted">{{ $student->branch?->name }}{{ $student->branch?->address ? ' · '.$student->branch->address : '' }}</div>
        <div class="title">Student history</div>
    </td>
    <td class="r muted">Admission no <b>{{ $student->admission_no }}</b><br>Status <b>{{ $student->status?->label_en ?? '—' }}</b></td>
</tr></table>
<div class="rule"></div>

<table class="info">
    <tr><td class="muted">Name</td><td><b>{{ $student->full_name }}</b></td><td class="muted">Admitted on</td><td>{{ $d($student->admitted_on) }}</td></tr>
    <tr><td class="muted">CNIC / B-form</td><td>{{ $showIds ? ($student->cnic_formatted ?? '—') : '—' }}</td><td class="muted">Branch</td><td>{{ $student->branch?->code }}</td></tr>
</table>

<h2>Enrolments</h2>
<table class="grid">
    <thead><tr><th>Program</th><th width="9%">Branch</th><th width="14%">Enrolled</th><th width="14%">Joined</th><th width="13%">Status</th><th width="15%">Status since</th></tr></thead>
    @forelse ($enrolments as $e)
        <tr><td>{{ $e->program }}</td><td>{{ $e->branch }}</td><td>{{ $d($e->enrolled_on) }}</td><td>{{ $d($e->joining_date) }}</td><td>{{ $label($e->status) }}</td><td>{{ $d($e->status_changed_at) }}</td></tr>
    @empty
        <tr><td colspan="6">No enrolments.</td></tr>
    @endforelse
</table>

<h2>Marks by course</h2>
<table class="grid">
    <thead><tr><th width="22%">Course</th><th width="16%">Teacher</th><th width="15%">Dates</th><th>Marks (component · obtained/max · entered by, on)</th><th width="11%" class="c">Result</th><th width="9%" class="c">Attend.</th></tr></thead>
    @forelse ($courses as $c)
        <tr>
            <td>{{ $c['course'] }}<br><span class="muted">{{ $c['program'] }} · {{ $label($c['status']) }}</span></td>
            <td>{{ $c['teacher'] ?? '—' }}</td>
            <td class="small">{{ $d($c['starts_on']) }}<br>{{ $d($c['ends_on']) }}</td>
            <td class="small">
                @forelse ($c['marks'] as $m){{ $m['component'] }} · {{ rtrim(rtrim($m['obtained'], '0'), '.') }}/{{ rtrim(rtrim($m['max'], '0'), '.') }} · {{ $m['by'] ?? '—' }}, {{ $d($m['at']) }}@if (! $loop->last)<br>@endif
                @empty — @endforelse
                @foreach ($c['attempts'] as $a)<br>Attempt {{ $a['no'] }}: {{ $a['passed'] ? 'Pass' : 'Fail' }}{{ $a['percent'] !== null ? ' ('.$a['percent'].'%)' : '' }}{{ $a['by'] ? ' · '.$a['by'] : '' }}@endforeach
            </td>
            <td class="c">{{ $c['result'] ? $c['result']['percent'].'% '.$c['result']['grade'] : '—' }}{{ $c['result'] ? ($c['result']['passed'] ? ' Pass' : ' Fail') : '' }}</td>
            <td class="c">{{ $c['attendance']['total'] > 0 ? $c['attendance']['present'].'/'.$c['attendance']['total'] : '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="6">No course runs.</td></tr>
    @endforelse
</table>

@if ($dues)
    <h2>Fees: what is due when</h2>
    <table class="grid">
        <thead><tr><th>Invoice</th><th>Program</th><th width="13%">Due</th><th width="12%" class="r">Total</th><th width="12%" class="r">Paid</th><th width="12%" class="r">Balance</th><th width="12%">Status</th></tr></thead>
        @forelse ($dues['rows'] as $r)
            <tr><td>{{ $r['number'] ?? 'Scheduled' }}</td><td>{{ $r['program'] }}</td><td>{{ $d($r['due_date']) }}</td><td class="r">{{ $money($r['total']) }}</td><td class="r">{{ $money($r['paid']) }}</td><td class="r">{{ $money($r['balance']) }}</td>
                <td>{{ $r['held'] ? 'On hold' : ($r['overdue'] ? 'Overdue' : $label($r['status'])) }}</td></tr>
        @empty
            <tr><td colspan="7">No invoices.</td></tr>
        @endforelse
    </table>
    <p class="small">Next payment due: <b>{{ $dues['next'] ? $d($dues['next']) : 'nothing due' }}</b></p>
@endif

<h2>Timeline</h2>
<table class="grid">
    <thead><tr><th width="13%">Date</th><th width="12%">Kind</th><th>Event</th><th width="18%">By</th></tr></thead>
    @forelse ($events as $e)
        <tr><td>{{ $d($e['date'] ?? $e['at']) }}</td><td>{{ ucfirst($e['type']) }}</td><td>{{ $describe($e) }}@if (! empty($e['reason']))<br><span class="muted">{{ $e['reason'] }}</span>@endif</td><td>{{ $e['by'] ?? '' }}{{ ! empty($e['branch']) ? ' · '.$e['branch'] : '' }}</td></tr>
    @empty
        <tr><td colspan="4">Nothing recorded.</td></tr>
    @endforelse
</table>
</body>
</html>
