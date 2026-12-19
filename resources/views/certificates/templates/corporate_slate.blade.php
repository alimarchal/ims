@php $bi = $t->locale() === 'bilingual'; $photo = $t->photo(); $logo = $t->logo(); @endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:#ffffff;') !!}
{!! $t->box(0, 0, 70, 210, 'background-color:'.$t->c('primary').';') !!}
{!! $t->box(70, 0, 2.4, 210, 'background-color:'.$t->c('secondary').';') !!}
<div class="abs" style="left:10mm; top:16mm; width:50mm;">
    @if($logo)<img src="{{ $logo }}" style="height:22mm;" />@else<div style="width:20mm; height:20mm; border:0.7mm solid #ffffff; text-align:center; padding-top:5.5mm;"><span style="font-size:17pt; font-weight:bold; color:#ffffff;">{{ $t->initials() }}</span></div>@endif
</div>
<div class="abs" style="left:10mm; top:44mm; width:52mm; font-family:certsans; font-weight:bold; font-size:{{ $t->fit($t->d->instituteName, 11.5, 26) }}pt; color:#ffffff; line-height:1.3;">{!! $t->institute() !!}</div>
{!! $t->box(10, 76, 14, 1, 'background-color:'.$t->c('secondary').';') !!}
<div class="abs" style="left:10mm; top:81mm; width:52mm; font-family:certsans; font-size:7pt; line-height:1.55; color:{{ $t->c('lightMuted') }};">{!! $t->v($t->d->branchName) !!}<br>{!! $t->v($t->d->address) !!}<br>{{ implode(' , ', $t->d->phones) }}<br><br>{!! $t->v($t->d->registrationText) !!}</div>
{!! $t->box(10, 140, 36, 36, 'background-color:#ffffff;') !!}{!! $t->abs($t->qr(), 11.5, 141.5, 33, 33) !!}
<div class="abs" style="left:10mm; top:178mm; width:54mm; font-family:certsans; font-size:6.4pt; line-height:1.5; color:{{ $t->c('lightMuted') }};">{!! $t->en('serial') !!}: <b style="color:#ffffff;">{{ $t->d->serialNo }}</b><br>{!! $t->en('code') !!}: <b style="color:#ffffff;">{{ $t->d->verifyCode }}</b><br>{{ $t->d->verifyUrl }}</div>
@if($photo){!! $t->box(236, 14, 40, 49, 'border:0.3mm solid '.$t->c('muted').'; padding:0.8mm;') !!}{!! $t->abs($photo, 237, 15, 38, 47) !!}@endif

<div class="abs" style="left:86mm; top:{{ $bi ? 14 : 18 }}mm; width:{{ $photo ? 145 : 190 }}mm;">@include('certificates.blocks.title', ['o' => ['align' => 'left', 'font' => 'certsans', 'size' => $bi ? 21 : 25, 'spacing' => '1pt', 'divider' => false, 'color' => $t->c('primary')]])</div>
{!! $t->box(86, $bi ? 42 : 40, 22, 1.4, 'background-color:'.$t->c('secondary').';') !!}
<div class="abs" style="left:86mm; top:{{ $bi ? 48 : 48 }}mm; width:195mm; height:{{ $bi ? 96 : 96 }}mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['align' => 'left', 'nameFont' => 'certsans', 'nameItalic' => false, 'nameSize' => 27, 'nameColor' => $t->c('primary'), 'ruleW' => '55%', 'ruleColor' => $t->c('secondary'), 'progSize' => 15.5, 'gap' => $bi ? 1.8 : 3, 'cols' => 2, 'maxCourses' => $bi ? 6 : 10]])</div>
<div class="abs" style="left:86mm; top:158mm; width:195mm;">@include('certificates.blocks.bottom', ['o' => ['qr' => 0, 'seal' => 22, 'sigW' => 46]])</div>
<div class="abs" style="left:86mm; top:188mm; width:195mm;">@include('certificates.blocks.footer', ['o' => ['align' => 'left']])</div>
</body></html>
