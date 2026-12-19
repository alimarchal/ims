@php $bi = $t->locale() === 'bilingual'; $photo = $t->photo(); @endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 210, 297, 'background-color:#ffffff;') !!}
{!! $t->box(0, 0, 210, 5, 'background-color:'.$t->c('secondary').';') !!}
<div class="abs" style="left:20mm; top:14mm; width:170mm;">@include('certificates.blocks.header', ['o' => ['align' => 'left', 'size' => 17, 'font' => 'certsans', 'logo' => 18, 'color' => $t->c('primary')]])</div>
{!! $t->box(20, 40, 170, 0.5, 'background-color:'.$t->c('primary').';') !!}
<div class="abs" style="left:20mm; top:50mm; width:170mm;">@include('certificates.blocks.title', ['o' => ['align' => 'left', 'font' => 'certsans', 'size' => $bi ? 21 : 25, 'spacing' => '0.5pt', 'caps' => false, 'divider' => false, 'color' => $t->c('primary')]])</div>
@if($photo){!! $t->box(156, 48, 34, 42, 'border:0.3mm solid '.$t->c('muted').'; padding:0.8mm;') !!}{!! $t->abs($photo, 157, 49, 32, 40) !!}@endif
<div class="abs" style="left:20mm; top:{{ $bi ? 76 : 74 }}mm; width:{{ $photo ? 134 : 170 }}mm; height:116mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['align' => 'left', 'nameFont' => 'certsans', 'nameItalic' => false, 'nameSize' => 22, 'scale' => 1.15, 'nameColor' => $t->c('primary'), 'ruleW' => '100%', 'ruleColor' => $t->c('secondary'), 'progSize' => 15, 'gap' => $bi ? 3 : 6.5, 'cols' => 2, 'maxCourses' => $bi ? 8 : 14]])</div>
<div class="abs" style="left:20mm; top:222mm; width:170mm;">@include('certificates.blocks.bottom', ['o' => ['stack' => true, 'qr' => 25, 'sealOn' => true, 'seal' => 24, 'sigW' => 50]])</div>
{!! $t->box(20, 270, 170, 0.3, 'background-color:'.$t->c('muted').';') !!}
<div class="abs" style="left:20mm; top:272mm; width:170mm;">@include('certificates.blocks.footer', ['o' => ['align' => 'left']])</div>
</body></html>
