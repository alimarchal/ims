@php $bi = $t->locale() === 'bilingual'; $ink = '#000000'; @endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:#ffffff;') !!}
{!! $t->box(9, 9, 279, 192, 'border:0.9mm solid #000000;') !!}
{!! $t->box(12, 12, 273, 186, 'border:0.2mm solid #000000;') !!}
{!! $t->box(14.5, 14.5, 268, 181, 'border:0.2mm dashed #555555;') !!}
{!! $t->box(9, 9, 6, 6, 'background-color:#000000;') !!}{!! $t->box(282, 9, 6, 6, 'background-color:#000000;') !!}{!! $t->box(9, 195, 6, 6, 'background-color:#000000;') !!}{!! $t->box(282, 195, 6, 6, 'background-color:#000000;') !!}
<div class="abs" style="left:28mm; top:18mm; width:241mm;">@include('certificates.blocks.header', ['o' => ['size' => 19, 'color' => $ink, 'sub' => '#333333', 'caps' => true]])</div>
<div class="abs" style="left:28mm; top:{{ $bi ? 37 : 41 }}mm; width:241mm;">@include('certificates.blocks.title', ['o' => ['size' => $bi ? 25 : 29, 'spacing' => '5pt', 'color' => $ink, 'divider' => ! $bi]])</div>
<div class="abs" style="left:28mm; top:{{ $bi ? 64 : 64 }}mm; width:{{ $t->bodyW(241) }}mm; height:86mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['nameSize' => 33, 'gap' => $bi ? 1.7 : 3, 'progSize' => 17, 'nameColor' => $ink, 'ruleColor' => $ink, 'maxCourses' => $bi ? 6 : 12]])</div>
<div class="abs" style="left:28mm; top:152mm; width:241mm;">@include('certificates.blocks.bottom')</div>
<div class="abs" style="left:28mm; top:182mm; width:241mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
