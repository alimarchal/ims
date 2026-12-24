@php($tone = $bw ? '#000' : ($accent ?? '#000'))
<html><head>@include('print.style')
<style>
    table.grid td.num, table.grid th.num { text-align: center; }
    .course td { background: #f2f2f2; font-weight: bold; border-top: 0.8px solid #222; }
    .part td { font-size: 8.3pt; color: #333; padding-top: 0.6mm; padding-bottom: 0.6mm; border-bottom: 0.2px solid #ccc; }
    .bad { font-weight: bold; text-decoration: underline; }
    .sig { border-top: 0.6px solid #000; padding-top: 1mm; font-size: 8.5pt; text-align: center; }
</style></head>
<body>
@include('print.footer')
@include('print.letterhead', ['period' => $number, 'currency' => false])
@if ($lang !== 'en')<div class="center" style="font-size: 12pt; margin-bottom: 2mm;">{!! $L['title'] !!}</div>@endif
<table class="meta" width="100%">
    <tr><td width="18%" class="muted">{!! $L['student'] !!}</td><td width="36%" class="bold">{{ $student->full_name }}</td><td width="22%" class="muted">{!! $L['id'] !!}</td><td class="bold">{{ $student->admission_no }}</td></tr>
    <tr><td class="muted">{!! $L['program'] !!}</td><td class="bold" colspan="3">{{ $program_name }}</td></tr>
</table>
<br>
<table class="grid">
    <thead><tr><th>{!! $L['course'] !!} / {!! $L['component'] !!}</th><th class="num">{!! $L['hours'] !!}</th><th class="num">{!! $L['marks'] !!}</th><th class="num">{!! $L['percent'] !!}</th><th class="num">{!! $L['passmark'] !!}</th><th class="num">{!! $L['result'] !!}</th></tr></thead>
    @foreach ($courses as $c)
        <tr class="course">
            <td>{{ $c['name'] }}@if ($c['teacher']) <span class="small muted" style="font-weight: normal;">&nbsp; {{ $c['teacher'] }}</span>@endif</td>
            <td class="num">{{ $c['hours'] }}</td>
            <td class="num">{{ $c['cell'] ?? '-' }}</td>
            <td class="num">{{ $c['result'] ? rtrim(rtrim(number_format($c['result']['percent'], 2), '0'), '.') : '' }}</td>
            <td class="num">{{ $c['result'] ? rtrim(rtrim(number_format($c['result']['pass_percent'], 2), '0'), '.') : '' }}</td>
            <td class="num {{ $c['result'] && ! $c['result']['passed'] ? 'bad' : '' }}">@if ($c['result']){!! $c['result']['passed'] ? $L['pass'] : $L['fail'] !!} @if ($mode !== 'passfail' && $mode !== 'percent')({{ $c['result']['grade'] }})@endif @else {!! $L['pending'] !!} @endif</td>
        </tr>
        @if ($mode === 'marks' || $mode === 'percent')
            @foreach ($c['parts'] as $p)
                <tr class="part"><td>&nbsp;&nbsp;&nbsp;{{ $p['name'] }}</td><td></td><td class="num">{{ $p['marks'] }}</td><td class="num">{{ $p['percent'] }}</td><td class="num">{{ $p['need'] }}</td><td class="num {{ $p['ok'] ? '' : 'bad' }}">{!! $p['ok'] ? '' : $L['fail'] !!}</td></tr>
            @endforeach
        @endif
        @foreach ($c['tries'] as $a)
            <tr class="part"><td>&nbsp;&nbsp;&nbsp;<i>{!! $L['attempt'] !!} {{ $a['no'] }} <bdo dir="ltr">({{ $a['at'] }})</bdo></i></td><td></td><td></td><td class="num">{{ $a['percent'] }}</td><td></td><td class="num bad">{!! $L['fail'] !!} {{ $a['grade'] }}</td></tr>
        @endforeach
    @endforeach
</table>
<br>
@php($open = $program_result['missing'] > 0)
<table class="box" width="100%"><tr>
    <td width="40%"><b>{!! $L['overall'] !!}</b></td>
    <td>@if ($program_result['percent'] !== null) {{ rtrim(rtrim(number_format($program_result['percent'], 2), '0'), '.') }}% &nbsp; {!! $L['grade'] !!}: <b>{{ $program_result['grade'] }}</b> @if ($mode === 'gpa') &nbsp; {!! $L['gpa'] !!}: <b>{{ number_format($program_result['gpa'], 2) }}</b> @endif &nbsp; {{-- courses without marks yet: no final "Pass" --}}<b class="{{ $open || $program_result['passed'] ? '' : 'bad' }}">{!! $open ? $L['pending'] : ($program_result['passed'] ? $L['pass'] : $L['fail']) !!}</b>@else {!! $L['pending'] !!} @endif</td>
</tr></table>
<br><br><br>
<table width="100%"><tr><td width="35%" class="sig">{!! $L['principal'] !!}</td><td></td><td width="25%" class="sig">{!! $L['date'] !!}<br><span dir="ltr">{{ now()->format('d-M-Y') }}</span></td></tr></table>
<p class="small muted center">{!! $L['note'] !!}</p>
</body></html>
