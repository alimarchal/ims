@php
    $o = ($o ?? []) + ['nameFont' => 'certserif', 'nameSize' => 31, 'nameColor' => $t->c('primary'), 'nameItalic' => true, 'ruleColor' => $t->c('secondary'),
        'align' => 'center', 'courses' => true, 'cols' => 3, 'maxCourses' => 12, 'ruleW' => '68%', 'progSize' => 17, 'recognition' => false, 'gap' => 2.2, 'photoMm' => 0, 'nameWeight' => 'bold', 'scale' => 1];
    $d = $t->d;
    $nameText = $d->holderName.' '.($d->locale === 'ur' ? ($d->holderNameUr ?? '') : '');
    $nameSize = $t->fit($d->locale === 'ur' && $d->holderNameUr ? $d->holderNameUr : $d->holderName, $d->locale === 'ur' ? $o['nameSize'] * 0.78 : $o['nameSize'], $t->photoOn() ? 20 : 24, 0.4);
    if ($t->photoOn() && $t->bodyW(100) < 100) { $nameSize = round($nameSize * 0.88, 1); }
    if ($d->locale === 'bilingual' && $d->holderNameUr) { $nameSize = round($nameSize * 0.88, 1); }
    $progSize = $t->fit($d->programName, $o['progSize'], 38, 0.5);
    $meta = [];
    if ($d->fatherName) { $meta[] = ['child_of', $t->father()]; }
    if ($d->admissionNo) { $meta[] = ['admission_no', $t->ltr($d->admissionNo)]; }
    if ($d->cnicMasked) { $meta[] = ['cnic', $t->ltr($d->cnicMasked)]; }
    $facts = [];
    if ($d->duration) { $facts[] = ['duration', $t->v($d->duration)]; }
    if ($t->period() !== '') { $facts[] = ['period', $t->ltr($t->period())]; }
    $rm = $t->resultMode();
    if ($d->grade && $rm !== 'none') { $facts[] = ['grade', $t->v($d->grade)]; }
    if ($d->percentage && $rm !== 'none') { $facts[] = ['percentage', $t->v($d->percentage)]; }
    [$courses, $hidden] = $t->courses($o['maxCourses']);
    if ($rm === 'none') { $courses = array_map(fn ($c) => ['grade' => ''] + $c, $courses); }
    $extra = $t->extras();
    $allRows = $rm === 'table' ? $t->d->results : [];
    $rowCap = min($o['rowsMax'] ?? 5, count($extra) > 4 ? 2 : (count($extra) > 0 ? 4 : 5));
    $rows = array_slice($allRows, 0, $rowCap);
    $rowsHidden = max(0, count($allRows) - count($rows));
    $al = $o['align'];
    $g = $o['gap'] * ($rows ? 0.7 : 1);
    $sc = $o["scale"];
@endphp
<div dir="{{ $t->dir() }}" style="text-align:{{ $al }};">
    <div style="font-size:{{ round(10.5 * $sc, 1) }}pt; font-style:italic; color:{{ $t->c('muted') }};">{!! $t->l('certify', true) !!}</div>
    <div style="padding-top:{{ $g * 0.6 }}mm; font-family:{{ $o['nameFont'] }}; font-size:{{ round($nameSize * $sc, 1) }}pt; {{ $o['nameItalic'] && $d->locale !== 'ur' ? 'font-style:italic;' : '' }} font-weight:{{ $o['nameWeight'] }}; color:{{ $o['nameColor'] }}; line-height:1.2;">{!! $t->holder() !!}</div>
    <div dir="ltr" style="width:{{ $o['ruleW'] }}; margin-top:0.6mm; margin-left:{{ $al === 'center' ? '16%' : '0' }}; border-top:0.35mm solid {{ $o['ruleColor'] }}; height:0.1mm; font-size:{{ round(1 * $sc, 1) }}pt;">&nbsp;</div>

    @if($meta)
        <div style="padding-top:{{ $g * 0.7 }}mm; font-family:certsans; font-size:{{ round(8.2 * $sc, 1) }}pt; color:{{ $t->c('muted') }};">
            @foreach($meta as $i => [$k, $val])
                @if($i) &nbsp;&nbsp;<span style="color:{{ $t->c('secondary') }};">&#9670;</span>&nbsp;&nbsp; @endif
                <span>{!! $t->l($k, true) !!}:</span> <b style="color:{{ $t->c('ink') }};">{!! $val !!}</b>
            @endforeach
        </div>
    @endif

    <div style="padding-top:{{ $g * 1.1 }}mm; font-size:{{ round(10.5 * $sc, 1) }}pt; font-style:italic; color:{{ $t->c('muted') }};">{!! $t->l($o['recognition'] ? 'recognition' : 'completed', true) !!}</div>
    <div style="padding-top:{{ $g * 0.5 }}mm; font-size:{{ round($progSize * $sc, 1) }}pt; font-weight:bold; color:{{ $t->c('ink') }}; line-height:1.25;">{!! $t->programme() !!}</div>

    @if($facts)
        <table @if($al === 'center') align="center" @endif style="margin-top:{{ $g * 0.9 }}mm;"><tr>
            @foreach($facts as $i => [$k, $val])
                <td style="padding:0 4.5mm {{ $al === 'center' ? '0 4.5mm' : '0 0' }}; {{ $al === 'center' ? 'padding:0 4.5mm;' : ($i ? 'padding:0 4.5mm;' : 'padding:0 4.5mm 0 0;') }} text-align:{{ $al === 'center' ? 'center' : 'left' }}; {{ $i ? 'border-left:0.3mm solid '.$t->c('secondary').';' : '' }}">
                    <div style="font-family:certsans; font-size:{{ round(6.4 * $sc, 1) }}pt; letter-spacing:0.6pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{!! $t->l($k, true) !!}</div>
                    <div style="font-family:certsans; font-size:{{ round(9.2 * $sc, 1) }}pt; font-weight:bold; color:{{ $t->c('ink') }}; white-space:nowrap;">{!! $val !!}</div>
                </td>
            @endforeach
        </tr></table>
    @endif

    @if($extra)
        @php $per = count($extra) > 3 ? 4 : max(1, count($extra)); @endphp
        <table @if($al === 'center') align="center" @endif style="margin-top:{{ $g * 0.8 }}mm;">
            @foreach(array_chunk($extra, $per) as $chunk)
                <tr>
                @foreach($chunk as $i => $x)
                    <td style="padding:0.4mm 4mm; text-align:{{ $al === 'center' ? 'center' : 'left' }}; {{ $i ? 'border-left:0.25mm solid '.$t->c('secondary').';' : '' }}">
                        <div style="font-family:certsans; font-size:{{ round(6.2 * $sc, 1) }}pt; letter-spacing:0.5pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{!! $x['label'] !!}</div>
                        <div style="font-family:certsans; font-size:{{ round(8.6 * $sc, 1) }}pt; font-weight:bold; color:{{ $t->c('ink') }};">{!! $x['value'] !!}</div>
                    </td>
                @endforeach
                </tr>
            @endforeach
        </table>
    @endif

    @if($rows)
        <table dir="ltr" @if($al === 'center') align="center" @endif style="margin-top:{{ $g * 0.9 }}mm; border-top:0.3mm solid {{ $t->c('secondary') }}; border-bottom:0.3mm solid {{ $t->c('secondary') }};">
            <tr>
                <td style="padding:0.3mm 3mm; text-align:left; font-family:certsans; font-size:{{ round(5.8 * $sc, 1) }}pt; letter-spacing:0.4pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{{ $t->en('courses') }}</td><td style="padding:0.3mm 3mm; text-align:right; font-family:certsans; font-size:{{ round(5.8 * $sc, 1) }}pt; letter-spacing:0.4pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{{ $t->en('hours') }}</td><td style="padding:0.3mm 3mm; text-align:right; font-family:certsans; font-size:{{ round(5.8 * $sc, 1) }}pt; letter-spacing:0.4pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{{ $t->en('obtained') }}</td><td style="padding:0.3mm 3mm; text-align:right; font-family:certsans; font-size:{{ round(5.8 * $sc, 1) }}pt; letter-spacing:0.4pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{{ $t->en('percent') }}</td><td style="padding:0.3mm 3mm; text-align:center; font-family:certsans; font-size:{{ round(5.8 * $sc, 1) }}pt; letter-spacing:0.4pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{{ $t->en('grade') }}</td><td style="padding:0.3mm 3mm; text-align:center; font-family:certsans; font-size:{{ round(5.8 * $sc, 1) }}pt; letter-spacing:0.4pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{{ $t->en('result') }}</td>
            </tr>
            @foreach($rows as $r)
                <tr>
                    <td style="padding:0.1mm 3mm; text-align:left; font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('ink') }};">{!! $t->v($r['name'] ?? '') !!}</td>
                    <td style="padding:0.1mm 3mm; text-align:right; font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('ink') }};">{{ $r['hours'] ?? '' }}</td>
                    <td style="padding:0.1mm 3mm; text-align:right; font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('ink') }};">{{ $r['obtained'] ?? '' }}@if(($r['max'] ?? '') !== '') / {{ $r['max'] }}@endif</td>
                    <td style="padding:0.1mm 3mm; text-align:right; font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('ink') }};">{{ $r['percent'] ?? '' }}</td>
                    <td style="padding:0.1mm 3mm; text-align:center; font-weight:bold; font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('ink') }};">{{ $r['grade'] ?? '' }}</td>
                    <td style="padding:0.1mm 3mm; text-align:center; font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('ink') }};">{{ $r['result'] ?? '' }}</td>
                </tr>
            @endforeach
        </table>
        @if($rowsHidden > 0)<div style="font-family:certsans; font-size:6.4pt; color:{{ $t->c('muted') }};">+ {{ $rowsHidden }} {{ $t->en('more') }}</div>@endif
    @endif

    @if($o['courses'] && $courses && ! $rows)
        @php $cols = max(1, min($o['cols'], count($courses))); $rows = (int) ceil(count($courses) / $cols); @endphp
        <div style="padding-top:{{ $g }}mm; font-family:certsans; font-size:{{ round(6.4 * $sc, 1) }}pt; letter-spacing:0.6pt; text-transform:uppercase; color:{{ $t->c('muted') }};">{!! $t->l('courses', true) !!}</div>
        <table @if($al === 'center') align="center" @endif style="margin-top:0.8mm;">
            @for($r = 0; $r < $rows; $r++)
                <tr>
                @for($c = 0; $c < $cols; $c++)
                    @php $it = $courses[$c * $rows + $r] ?? null; @endphp
                    <td dir="ltr" style="padding:0.25mm 4mm; font-family:certsans; font-size:{{ round(8.2 * $sc, 1) }}pt; text-align:left; color:{{ $t->c('ink') }};">
                        @if($it) <span style="color:{{ $t->c('secondary') }};">&#9642;</span> {!! $t->v($it['name']) !!}@if($it['grade'] !== '') <span style="color:{{ $t->c('muted') }};"> ({{ $it['grade'] }})</span>@endif @endif
                    </td>
                @endfor
                </tr>
            @endfor
        </table>
        @if($hidden > 0)
            <div style="font-family:certsans; font-size:{{ round(7 * $sc, 1) }}pt; color:{{ $t->c('muted') }};">+ {{ $hidden }} {{ $t->en('more') }}</div>
        @endif
    @endif
</div>
