@php
    use App\Services\Certificates\Ornaments as O;
    $corner = fn ($pos) => $t->img(O::corner($t->c('primary'), $t->c('secondary'), $pos));
    $bi = $t->locale() === 'bilingual';
    $wm = $t->img(O::watermark($t->bw ? '#efefef' : '#f6eed4'));
@endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body style="background-color:{{ $t->c('paper') }};">
{!! $t->box(0, 0, 297, 210, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(8, 8, 281, 194, 'border:1.4mm solid '.$t->c('primary').';') !!}
{!! $t->box(11.2, 11.2, 274.6, 187.6, 'border:0.35mm solid '.$t->c('secondary').';') !!}
{!! $t->abs($wm, 93, 52, 110, 110) !!}
{!! $t->abs($corner('tl'), 11, 11, 26, 26) !!}{!! $t->abs($corner('tr'), 260, 11, 26, 26) !!}
{!! $t->abs($corner('bl'), 11, 173, 26, 26) !!}{!! $t->abs($corner('br'), 260, 173, 26, 26) !!}

<div class="abs" style="left:30mm; top:15mm; width:237mm;">@include('certificates.blocks.header', ['o' => ['size' => 20]])</div>
<div class="abs" style="left:30mm; top:{{ $bi ? 31 : 37 }}mm; width:237mm;">@include('certificates.blocks.title', ['o' => ['size' => $bi ? 26 : 32, 'spacing' => '3pt', 'divider' => ! $bi]])</div>
<div class="abs" style="left:30mm; top:{{ $bi ? 61 : 62 }}mm; width:{{ $t->bodyW(237) }}mm; height:{{ $bi ? 88 : 88 }}mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['nameSize' => 35, 'gap' => $bi ? 1.6 : 3, 'progSize' => 18, 'cols' => $bi ? 3 : 3, 'maxCourses' => $bi ? 6 : 12]])</div>
<div class="abs" style="left:30mm; top:151mm; width:237mm;">@include('certificates.blocks.bottom')</div>
<div class="abs" style="left:30mm; top:182mm; width:237mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
