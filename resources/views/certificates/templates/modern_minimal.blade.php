@php
    $bi = $t->locale() === 'bilingual';
    $photo = $t->photo();
@endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body style="background-color:#ffffff;">
{!! $t->box(0, 0, 297, 210, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(0, 0, 9, 210, 'background-color:'.$t->c('secondary').';') !!}
{!! $t->box(9, 0, 1.2, 210, 'background-color:'.$t->c('primary').';') !!}
{!! $t->box(24, 40, 18, 1.2, 'background-color:'.$t->c('secondary').';') !!}
<div class="abs" style="left:24mm; top:14mm; width:200mm;">@include('certificates.blocks.header', ['o' => ['align' => 'left', 'size' => 15, 'font' => 'certsans', 'logo' => 14, 'color' => $t->c('ink'), 'weight' => 'bold']])</div>
@if($photo)
    {!! $t->box(251, 14, 30, 37, 'border:0.3mm solid '.$t->c('muted').'; padding:0.8mm;') !!}{!! $t->abs($photo, 252, 15, 28, 35) !!}
@endif
<div class="abs" style="left:24mm; top:{{ $bi ? 40 : 46 }}mm; width:210mm;">@include('certificates.blocks.title', ['o' => ['align' => 'left', 'font' => 'certsans', 'size' => $bi ? 22 : 27, 'spacing' => '0.5pt', 'caps' => false, 'divider' => false, 'color' => $t->c('ink')]])</div>
<div class="abs" style="left:24mm; top:{{ $bi ? 62 : 66 }}mm; width:230mm; height:84mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['align' => 'left', 'nameFont' => 'certsans', 'nameItalic' => false, 'nameSize' => 29, 'nameColor' => $t->c('secondary'), 'ruleW' => '45%', 'ruleColor' => $t->c('ink'), 'gap' => $bi ? 1.8 : 2.6, 'progSize' => 16, 'maxCourses' => $bi ? 6 : 12]])</div>
<div class="abs" style="left:24mm; top:152mm; width:250mm;">@include('certificates.blocks.bottom', ['o' => ['seal' => 22]])</div>
<div class="abs" style="left:24mm; top:183mm; width:250mm;">@include('certificates.blocks.footer', ['o' => ['align' => 'left']])</div>
</body></html>
