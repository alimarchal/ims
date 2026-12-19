@php
    use App\Services\Certificates\Ornaments as O;
    $bi = $t->locale() === 'bilingual';
    $corner = fn ($pos) => $t->img(O::corner($t->c('primary'), $t->c('secondary'), $pos, 'bracket'));
@endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(7, 7, 283, 196, 'border:1.2mm solid '.$t->c('secondary').'; border-radius:6mm;') !!}
{!! $t->box(10.5, 10.5, 276, 189, 'border:0.35mm solid '.$t->c('primary').'; border-radius:4mm;') !!}
{{-- ribbon + medal --}}
{!! $t->abs($t->img(O::ribbon($t->c('primary'))), 24, 7, 26, 52) !!}
{!! $t->abs($t->img(O::medal($t->c('secondary'), $t->c('primary'))), 21.5, 50, 31, 40) !!}
{!! $t->abs($t->img(O::watermark($t->bw ? '#efefef' : '#f7e8e6')), 105, 60, 100, 100) !!}
<div class="abs" style="left:62mm; top:15mm; width:213mm;">@include('certificates.blocks.header', ['o' => ['size' => 18, 'color' => $t->c('ink')]])</div>
<div class="abs" style="left:62mm; top:{{ $bi ? 33 : 37 }}mm; width:213mm;">@include('certificates.blocks.title', ['o' => ['size' => $bi ? 26 : 31, 'spacing' => '3pt', 'divider' => ! $bi, 'key' => 'title.achievement']])</div>
<div class="abs" style="left:62mm; top:{{ $bi ? 62 : 62 }}mm; width:{{ $t->bodyW(213) }}mm; height:86mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['recognition' => true, 'nameSize' => 33, 'gap' => $bi ? 1.7 : 2.9, 'progSize' => 17, 'cols' => 2, 'maxCourses' => $bi ? 4 : 8, 'nameColor' => $t->c('primary')]])</div>
<div class="abs" style="left:20mm; top:152mm; width:257mm;">@include('certificates.blocks.bottom', ['o' => ['seal' => 24]])</div>
<div class="abs" style="left:20mm; top:182mm; width:257mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
