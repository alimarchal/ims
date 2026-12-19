@php $bi = $t->locale() === 'bilingual'; @endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(0, 0, 297, 40, $t->gradient($t->c('primary'), '#1e4a9c')) !!}
{!! $t->box(0, 40, 297, 1.6, 'background-color:'.$t->c('secondary').';') !!}
{!! $t->box(6, 46, 285, 158, 'border:0.5mm solid '.$t->c('primary').';') !!}
{!! $t->box(8, 48, 281, 154, 'border:0.25mm solid '.$t->c('secondary').';') !!}
{!! $t->abs($t->img(\App\Services\Certificates\Ornaments::watermark($t->bw ? '#efefef' : '#e3eaf8')), 98, 62, 100, 100) !!}
<div class="abs" style="left:20mm; top:9mm; width:257mm;">@include('certificates.blocks.header', ['o' => ['size' => 22, 'color' => '#ffffff', 'sub' => $t->c('lightMuted'), 'logo' => 19]])</div>
<div class="abs" style="left:20mm; top:{{ $bi ? 50 : 53 }}mm; width:257mm;">@include('certificates.blocks.title', ['o' => ['size' => $bi ? 24 : 29, 'spacing' => '4pt', 'divider' => ! $bi, 'font' => 'certserif']])</div>
<div class="abs" style="left:20mm; top:{{ $bi ? 69 : 73 }}mm; width:{{ $t->bodyW(257) }}mm; height:{{ $bi ? 78 : 76 }}mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['nameSize' => 31, 'gap' => $bi ? 1.5 : 2.4, 'progSize' => 17, 'nameColor' => $t->c('primary'), 'maxCourses' => $bi ? 6 : 9]])</div>
<div class="abs" style="left:20mm; top:152mm; width:257mm;">@include('certificates.blocks.bottom', ['o' => ['seal' => 24]])</div>
<div class="abs" style="left:20mm; top:184mm; width:257mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
