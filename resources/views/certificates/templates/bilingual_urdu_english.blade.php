@php
    $d = $t->d; // locale is forced to "bilingual" by the renderer for this design
    $fit = fn ($txt, $base, $n) => $t->fit($txt, $base, $n);
    [$courses, $hidden] = $t->courses(8);
    $rm = $t->resultMode(); $extra = $t->extras();
    $facts = array_filter([['duration', $d->duration ? $t->v($d->duration) : null], ['period', $t->period() !== '' ? $t->ltr($t->period()) : null], ['grade', $d->grade && $rm !== 'none' ? $t->v($d->grade) : null], ['percentage', $d->percentage && $rm !== 'none' ? $t->v($d->percentage) : null]], fn ($f) => $f[1]);
@endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(0, 0, 297, 38, 'background-color:'.$t->c('primary').';') !!}
{!! $t->box(0, 38, 297, 1.4, 'background-color:'.$t->c('secondary').';') !!}
{!! $t->box(8, 44, 281, 158, 'border:0.5mm solid '.$t->c('primary').';') !!}
{!! $t->box(10, 46, 277, 154, 'border:0.2mm solid '.$t->c('secondary').';') !!}
<div class="abs" style="left:18mm; top:6mm; width:261mm;">@include('certificates.blocks.header', ['o' => ['size' => 19, 'color' => '#ffffff', 'sub' => $t->c('lightMuted'), 'logo' => 18]])</div>
<div class="abs" style="left:20mm; top:48mm; width:257mm; text-align:center;">
    <span style="font-size:23pt; font-weight:bold; letter-spacing:2.5pt; text-transform:uppercase; color:{{ $t->c('primary') }};">{!! $t->en('title.completion') !!}</span>
    &nbsp;&nbsp;<span style="color:{{ $t->c('secondary') }}; font-size:16pt;">&#9670;</span>&nbsp;&nbsp;
    <span style="font-size:27pt; font-weight:bold; color:{{ $t->c('primary') }};">{!! $t->ur('title.completion') !!}</span>
</div>
{{-- holder --}}
<div class="abs" style="left:20mm; top:68mm; width:257mm; text-align:center;">
    <div style="font-size:9.5pt; font-style:italic; color:{{ $t->c('muted') }};">{!! $t->en('certify') !!} &nbsp;/&nbsp; {!! $t->ur('certify') !!}</div>
    <div style="font-size:{{ $fit($d->holderName, 29, 26) }}pt; font-style:italic; font-weight:bold; color:{{ $t->c('primary') }}; line-height:1.25;">{!! $t->v($d->holderName) !!}@if($d->holderNameUr) &nbsp;<span style="color:{{ $t->c('secondary') }};">&#9670;</span>&nbsp; {!! $t->v($d->holderNameUr) !!}@endif</div>
    <div style="width:70%; margin-left:15%; border-top:0.35mm solid {{ $t->c('secondary') }}; height:0.1mm; font-size:1pt;">&nbsp;</div>
</div>
{{-- two columns --}}
<div class="abs" style="left:20mm; top:94mm; width:257mm; height:60mm; overflow:hidden;">
<table style="width:100%;"><tr>
    <td style="width:124mm; padding-right:3mm; vertical-align:top;">
        <div style="font-size:9.5pt; font-style:italic; color:{{ $t->c('muted') }};">{!! $t->en('completed') !!}</div>
        <div style="font-size:{{ $fit($d->programName, 16, 34) }}pt; font-weight:bold; line-height:1.25;">{!! $t->v($d->programName) !!}</div>
        <table style="margin-top:2mm;">@foreach($facts as [$k, $val])<tr><td style="width:24mm; font-family:certsans; font-size:7.4pt; color:{{ $t->c('muted') }}; padding:0.5mm 0;">{!! $t->en($k) !!}</td><td style="font-family:certsans; font-size:8.8pt; font-weight:bold; padding:0.5mm 0;">{!! $val !!}</td></tr>@endforeach</table>
        @if($extra)<table style="margin-top:1mm;">@foreach(array_slice($extra, 0, 3) as $x)<tr><td style="font-family:certsans; font-size:7pt; color:{{ $t->c('muted') }}; padding:0.3mm 3mm 0.3mm 0;">{!! $x['label'] !!}</td><td style="font-family:certsans; font-size:8pt; font-weight:bold; padding:0.3mm 0;"><span dir="ltr">{!! $x['value'] !!}</span></td></tr>@endforeach</table>@endif
        @if($d->fatherName)<div style="font-family:certsans; font-size:7.8pt; padding-top:1.5mm; color:{{ $t->c('muted') }};">{!! $t->en('child_of') !!}: <b style="color:{{ $t->c('ink') }};">{!! $t->v($d->fatherName) !!}</b></div>@endif
        @if($d->admissionNo)<div style="font-family:certsans; font-size:7.8pt; color:{{ $t->c('muted') }};">{!! $t->en('admission_no') !!}: <b style="color:{{ $t->c('ink') }};">{{ $d->admissionNo }}</b>@if($d->cnicMasked) &nbsp; {!! $t->en('cnic') !!}: <b style="color:{{ $t->c('ink') }};">{{ $d->cnicMasked }}</b>@endif</div>@endif
    </td>
    <td style="width:0.4mm; background-color:{{ $t->c('secondary') }};"></td>
    <td dir="rtl" style="padding-left:3mm; padding-right:5mm; vertical-align:top; text-align:right;">
        <div style="font-size:11pt; color:{{ $t->c('muted') }};">{!! $t->ur('completed') !!}</div>
        <div style="font-size:{{ $fit($d->programNameUr ?: $d->programName, 21, 30) }}pt; font-weight:bold; line-height:1.4;">{!! $t->v($d->programNameUr ?: $d->programName) !!}</div>
        <table dir="rtl" style="margin-top:2mm;">@foreach($facts as [$k, $val])<tr><td style="width:24mm; font-size:10pt; color:{{ $t->c('muted') }}; padding:0;">{!! $t->ur($k) !!}</td><td style="font-family:certsans; font-size:8.8pt; font-weight:bold; padding:0.5mm 0;"><span dir="ltr">{!! $val !!}</span></td></tr>@endforeach</table>
        @if($d->fatherName)<div style="font-size:10pt; padding-top:1mm; color:{{ $t->c('muted') }};">{!! $t->ur('child_of') !!}: <b style="color:{{ $t->c('ink') }}; font-size:11pt;">{!! $t->v($d->fatherNameUr ?: $d->fatherName) !!}</b></div>@endif
    </td>
</tr></table>
@if($courses)<div style="text-align:center; padding-top:2mm; font-family:certsans; font-size:7.3pt; color:{{ $t->c('muted') }}; line-height:1.5;"><b>{!! $t->en('courses') !!} / {!! $t->ur('courses') !!}:</b> {!! collect($courses)->map(fn ($c) => $t->v($c['name']).($c['grade'] !== '' ? ' ('.e($c['grade']).')' : ''))->implode(' &nbsp;<span style="color:'.$t->c('secondary').';">&#9642;</span>&nbsp; ') !!}@if($hidden) &nbsp;+{{ $hidden }}@endif</div>@endif
</div>
<div class="abs" style="left:20mm; top:152mm; width:257mm;">@include('certificates.blocks.bottom', ['o' => ['seal' => 24]])</div>
<div class="abs" style="left:20mm; top:183mm; width:257mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
