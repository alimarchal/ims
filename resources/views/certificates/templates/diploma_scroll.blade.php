@php
    use App\Services\Certificates\Ornaments as O;
    $bi = $t->locale() === 'bilingual';
    $band = $t->img(O::band($t->c('primary'), $t->c('secondary')));
    $corner = fn ($pos) => $t->img(O::corner($t->c('primary'), $t->c('secondary'), $pos, 'bracket'));
@endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 210, 297, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(7, 7, 196, 283, 'border:1.2mm solid '.$t->c('primary').';') !!}
{!! $t->box(10, 10, 190, 277, 'border:0.3mm solid '.$t->c('secondary').';') !!}
{!! $t->abs($band, 15, 13.5, 180, 4.3) !!}{!! $t->abs($band, 15, 279.2, 180, 4.3) !!}
{!! $t->abs($corner('tl'), 10, 10, 20, 20) !!}{!! $t->abs($corner('tr'), 180, 10, 20, 20) !!}{!! $t->abs($corner('bl'), 10, 267, 20, 20) !!}{!! $t->abs($corner('br'), 180, 267, 20, 20) !!}
{!! $t->abs($t->img(O::watermark($t->bw ? '#eeeeee' : '#eadcb5')), 30, 95, 150, 150) !!}
<div class="abs" style="left:24mm; top:26mm; width:162mm;">@include('certificates.blocks.header', ['o' => ['size' => 18, 'color' => $t->c('primary')]])</div>
<div class="abs" style="left:24mm; top:{{ $bi ? 52 : 56 }}mm; width:162mm;">@include('certificates.blocks.title', ['o' => ['size' => $bi ? 38 : 46, 'spacing' => '6pt', 'italic' => false, 'key' => $t->titleKey(), 'divider' => ! $bi]])</div>
<div class="abs" style="left:24mm; top:{{ $bi ? 86 : 86 }}mm; width:{{ $t->bodyW(162) }}mm; height:132mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['nameSize' => 25, 'scale' => 1.3, 'gap' => $bi ? 2.6 : 5, 'progSize' => 18, 'cols' => 2, 'maxCourses' => $bi ? 8 : 12, 'ruleW' => '76%']])</div>
<div class="abs" style="left:24mm; top:213mm; width:162mm;">@include('certificates.blocks.bottom', ['o' => ['stack' => true, 'qr' => 26, 'seal' => 28, 'sigW' => 48]])</div>
<div class="abs" style="left:24mm; top:263.5mm; width:162mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
