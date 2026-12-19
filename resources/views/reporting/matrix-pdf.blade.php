@php
    /** Teacher / room / course x hour matrix. A4 portrait or landscape (PrintLayout), black & white, header row repeats, page x of y. */
    $cap = $data['mode'] === 'capacity';
    $s = $data['summary'];
@endphp
<html>
<head>
<style>
    @page { margin: 10mm 9mm 12mm 9mm; footer: html_foot; }
    body { font-family: {{ $fonts['sans'] }}; font-size: {{ $layout['font'] }}pt; color: #000; }
    .inst { font-size: 12.5pt; font-weight: bold; }
    .muted { color: #333; font-size: {{ max(6.5, $layout['font'] - 1) }}pt; }
    .title { font-size: 11pt; font-weight: bold; }
    .kpi td { border: 0.5pt solid #000; padding: 2pt 5pt; font-size: {{ $layout['font'] }}pt; }
    .kpi b { font-size: {{ $layout['font'] + 2 }}pt; }
    table.m { width: 100%; border-collapse: collapse; margin-top: 5pt; }
    table.m th, table.m td { border: 0.5pt solid #555; padding: {{ $layout['pad'] }}pt {{ $layout['pad'] + 0.5 }}pt; text-align: center; vertical-align: middle; }
    table.m thead th { border-bottom: 1pt solid #000; font-size: {{ max(6, $layout['font'] - 0.5) }}pt; }
    table.m th.name, table.m td.name { text-align: left; }
    td.name .sub { font-size: {{ max(6, $layout['font'] - 1.5) }}pt; color: #333; }
    td.zero { color: #888; }
    td.full { background: #d0d0d0; font-weight: bold; }
    td.low { font-weight: bold; }
    .small { font-size: {{ max(5.5, $layout['font'] - 2) }}pt; color: #222; }
    tr.total td { font-weight: bold; border-top: 1pt solid #000; }
    td.tot { font-weight: bold; border-left: 1pt solid #000; }
    h2 { font-size: 9.5pt; margin: 9pt 0 3pt; }
    .names td { border: none; padding: 1pt 4pt; vertical-align: top; font-size: 7pt; }
</style>
</head>
<body>
<htmlpagefooter name="foot">
    <table width="100%" class="muted"><tr>
        <td>{{ $company?->name }} · {{ $title }} · {{ $date->format('D d-M-Y') }} · printed {{ now()->format('d-M-Y H:i') }} by {{ $printedBy }}</td>
        <td style="text-align: right">@if ($cap)Shaded = full · big number = free places · small = used/total · @endif Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>

<table width="100%"><tr>
    <td style="vertical-align: bottom">
        <div class="inst">{{ $company?->name }}</div>
        <div class="muted">{{ $branch ? $branch->name.($branch->address ? ' · '.$branch->address : '') : 'All branches' }}</div>
        <div class="title">{{ $title }}</div>
    </td>
    <td style="text-align: right; vertical-align: bottom" class="muted">
        <b style="font-size: 10pt; color: #000">{{ $date->format('l, d-M-Y') }}</b>
        @if ($teacher)<br>Teacher: <b>{{ $teacher }}</b>@endif
        @if ($filters)<br>{{ $filters }}@endif
        @if ($data['off_day'])<br><b>Off day: {{ $data['off_day'] }}</b>@endif
    </td>
</tr></table>

<table class="kpi" style="border-collapse: collapse; margin-top: 4pt"><tr>
    <td>Students <b>{{ $s['students'] }}</b></td>
    <td>Classes <b>{{ $s['classes'] }}</b></td>
    <td>Teachers <b>{{ $s['teachers'] }}</b></td>
    @if ($s['busiest'])<td>Busiest hour <b>{{ $s['busiest']['slot'] }}</b> ({{ $s['busiest']['students'] }})</td>@endif
    @if ($cap)<td>Free places <b>{{ $s['free'] }}</b></td><td>Full cells <b>{{ $s['full'] }}</b></td>@endif
</tr></table>

<table class="m" repeat_header="1">
    <thead><tr>
        <th class="name" width="{{ $layout['orientation'] === 'landscape' ? 15 : 22 }}%">{{ ['teachers' => 'Teacher', 'teacher_capacity' => 'Teacher', 'rooms' => 'Class / lab', 'courses' => 'Course'][$view] }}</th>
        @foreach ($data['columns'] as $c)<th>{{ $c['from'] }}<br><span class="small">{{ $c['to'] }}</span></th>@endforeach
        <th>{{ $cap ? 'Students' : 'Total' }}</th>
    </tr></thead>
    <tbody>
    @forelse ($data['rows'] as $r)
        <tr>
            <td class="name">{{ $r['label'] }}@if (! empty($r['sub']))<br><span class="sub">{{ $r['sub'] }}</span>@endif</td>
            @foreach ($data['columns'] as $c)
                @php $cell = $r['cells'][$c['key']] ?? null; @endphp
                @if ($cell === null)
                    <td class="zero">{{ $cap ? '—' : '·' }}</td>
                @elseif ($cap)
                    @php $full = $cell['cap'] > 0 && $cell['free'] === 0; @endphp
                    <td class="{{ $full ? 'full' : ($cell['free'] <= max(1, (int) floor($cell['cap'] * 0.2)) ? 'low' : '') }}">{{ $full ? 'FULL' : $cell['free'] }}<br><span class="small">{{ $cell['n'] }}/{{ $cell['cap'] }}</span></td>
                @else
                    <td>{{ $cell['n'] }}</td>
                @endif
            @endforeach
            <td class="tot">{{ $r['total'] }}</td>
        </tr>
    @empty
        <tr><td class="name" colspan="{{ count($data['columns']) + 2 }}">No classes on this day.</td></tr>
    @endforelse
    <tr class="total">
        <td class="name">Total{{ $cap ? ' (free)' : '' }}</td>
        @foreach ($data['columns'] as $c)
            <td>{{ $cap ? ($data['totals'][$c['key']]['free'] ?? 0) : ($data['totals'][$c['key']]['n'] ?? 0) }}@if ($cap)<br><span class="small">{{ $data['totals'][$c['key']]['n'] ?? 0 }} students</span>@endif</td>
        @endforeach
        <td class="tot">{{ $s['students'] }}</td>
    </tr>
    </tbody>
</table>

@if ($names)
    <h2>Students by hour</h2>
    @foreach ($names as $n)
        <table class="names" width="100%" style="page-break-inside: avoid; border-top: 0.5pt solid #000; margin-top: 3pt">
            <tr><td colspan="2"><b>{{ $n['label'] }}</b></td></tr>
            @foreach ($n['slots'] as $sl)
                <tr><td width="14%"><b>{{ $sl['slot'] }}</b> ({{ count($sl['students']) }})</td><td>{{ implode(' · ', $sl['students']) }}</td></tr>
            @endforeach
        </table>
    @endforeach
@endif
</body>
</html>
