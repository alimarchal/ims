@php $bi = $t->locale() === 'bilingual'; $photo = $t->photo(); @endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:#ffffff;') !!}
{!! $t->box(0, 0, 297, 44, $t->gradient($t->c('primary'), $t->c('secondary'))) !!}
{!! $t->box(285, 44, 12, 166, $t->gradient($t->c('secondary'), $t->c('primary'), 'to bottom')) !!}
{!! $t->box(0, 44, 285, 166, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(14, 56, 3, 22, 'background-color:'.$t->c('secondary').';') !!}
<div class="abs" style="left:14mm; top:10mm; width:225mm;">@include('certificates.blocks.header', ['o' => ['align' => 'left', 'size' => 21, 'font' => 'certsans', 'color' => '#ffffff', 'sub' => $t->c('lightMuted'), 'logo' => 20]])</div>
<div class="abs" style="left:22mm; top:{{ $bi ? 52 : 55 }}mm; width:200mm;">@include('certificates.blocks.title', ['o' => ['align' => 'left', 'font' => 'certsans', 'size' => $bi ? 21 : 26, 'spacing' => '0.5pt', 'caps' => true, 'divider' => false, 'color' => $t->c('primary')]])</div>
@if($photo){!! $t->box(242, 52, 32, 39, 'border:0.3mm solid '.$t->c('muted').'; padding:0.8mm;') !!}{!! $t->abs($photo, 243, 53, 30, 37) !!}@endif
<div class="abs" style="left:22mm; top:{{ $bi ? 76 : 78 }}mm; width:{{ $photo ? 212 : 250 }}mm; height:{{ $bi ? 70 : 70 }}mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['align' => 'left', 'nameFont' => 'certsans', 'nameItalic' => false, 'nameSize' => 27, 'nameColor' => $t->c('ink'), 'ruleW' => '60%', 'ruleColor' => $t->c('secondary'), 'progSize' => 15.5, 'gap' => $bi ? 1.5 : 2.2, 'cols' => 3, 'maxCourses' => $bi ? 6 : 9]])</div>
{{-- QR panel --}}
{!! $t->box(22, 152, 78, 33, 'background-color:'.$t->fill('tint').'; border-radius:3mm; border:0.3mm solid '.$t->c('secondary').';') !!}
<div class="abs" style="left:26mm; top:155mm; width:72mm;">
<table><tr><td style="width:27mm;"><img src="{{ $t->qr() }}" style="width:26mm; height:26mm;" /></td>
<td style="vertical-align:middle; font-family:certsans; font-size:6.6pt; line-height:1.5; color:{{ $t->c('muted') }};">{!! $t->en('serial') !!}<br><b style="font-size:8.4pt; color:{{ $t->c('ink') }};">{{ $t->d->serialNo }}</b><br>{!! $t->en('issued_on') !!}: <b style="color:{{ $t->c('ink') }};">{{ $t->date($t->d->issueDate) }}</b><br>{!! $t->en('code') !!}: <b style="color:{{ $t->c('ink') }};">{{ $t->d->verifyCode }}</b></td></tr></table></div>
<div class="abs" style="left:108mm; top:156mm; width:170mm;">@include('certificates.blocks.bottom', ['o' => ['qr' => 0, 'info' => false, 'sealOn' => false, 'sigW' => 50]])</div>
<div class="abs" style="left:22mm; top:188mm; width:255mm;">@include('certificates.blocks.footer', ['o' => ['align' => 'left']])</div>
</body></html>
