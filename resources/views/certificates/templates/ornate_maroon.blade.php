@php
    use App\Services\Certificates\Ornaments as O;
    $bi = $t->locale() === 'bilingual';
    $corner = fn ($pos) => $t->img(O::corner($t->c('primary'), $t->c('secondary'), $pos, 'floral'));
    $div = $t->img(O::divider('#ffffff', $t->c('secondary')));
@endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 210, 297, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(3.5, 3.5, 197.8, 284.8, 'border:2.6mm solid '.$t->c('primary').';') !!}
{!! $t->box(6.6, 6.6, 195.2, 282.2, 'border:0.8mm solid '.$t->c('secondary').';') !!}
{!! $t->box(9, 9, 191.4, 278.4, 'border:0.3mm solid '.$t->c('primary').';') !!}
{!! $t->abs($corner('tl'), 8, 8, 30, 30) !!}{!! $t->abs($corner('tr'), 172, 8, 30, 30) !!}{!! $t->abs($corner('bl'), 8, 259, 30, 30) !!}{!! $t->abs($corner('br'), 172, 259, 30, 30) !!}
{!! $t->abs($t->img(O::watermark($t->bw ? '#eeeeee' : '#f4e2df')), 30, 100, 150, 150) !!}
<div class="abs" style="left:26mm; top:24mm; width:158mm;">@include('certificates.blocks.header', ['o' => ['size' => 18, 'color' => $t->c('primary')]])</div>
{{-- title plate --}}
{!! $t->box(30, $bi ? 52 : 54, 150, $bi ? 34 : 28, 'background-color:'.$t->c('primary').'; border:0.8mm double '.$t->c('secondary').';') !!}
<div class="abs" style="left:30mm; top:{{ $bi ? 55 : 59 }}mm; width:150mm; text-align:center; font-family:certserif; font-style:italic; font-weight:bold; font-size:{{ $bi ? 25 : 30 }}pt; color:#ffffff; line-height:1.2;">{!! $t->title() !!}</div>
@if(! $bi)<div class="abs" style="left:30mm; top:75mm; width:150mm; text-align:center;"><img src="{{ $div }}" style="width:56mm; height:2.8mm;" /></div>@endif
<div class="abs" style="left:24mm; top:{{ $bi ? 92 : 92 }}mm; width:{{ $t->bodyW(162) }}mm; height:128mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['nameSize' => 25, 'scale' => 1.3, 'gap' => $bi ? 2.6 : 5, 'progSize' => 18, 'cols' => 2, 'maxCourses' => $bi ? 8 : 12, 'nameColor' => $t->c('primary'), 'ruleW' => '74%']])</div>
<div class="abs" style="left:24mm; top:217mm; width:162mm;">@include('certificates.blocks.bottom', ['o' => ['stack' => true, 'qr' => 25, 'seal' => 27, 'sigW' => 48]])</div>
<div class="abs" style="left:24mm; top:267mm; width:162mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
