@php $bi = $t->locale() === 'bilingual'; @endphp
<html><head><meta charset="utf-8">@include('certificates.blocks.css')</head>
<body>
{!! $t->box(0, 0, 297, 210, 'background-color:'.$t->c('paper').';') !!}
{!! $t->box(0, 0, 58, 210, 'background-color:'.$t->c('primary').';') !!}
{!! $t->box(58, 0, 2.2, 210, 'background-color:'.$t->c('secondary').';') !!}
{!! $t->box(68, 9, 220, 192, 'border:0.6mm solid '.$t->c('primary').';') !!}
{!! $t->box(70.5, 11.5, 215, 187, 'border:0.25mm solid '.$t->c('secondary').';') !!}
{!! $t->abs($t->img(\App\Services\Certificates\Ornaments::watermark($t->bw ? '#efefef' : '#e1f1ea')), 120, 55, 110, 110) !!}
@php $logo = $t->logo(); @endphp
<div class="abs" style="left:9mm; top:14mm; width:40mm; text-align:center;">
    @if($logo)<div style="background-color:#ffffff; border-radius:3mm; width:30mm; height:27mm; text-align:center; padding-top:2.5mm;"><img src="{{ $logo }}" style="height:25mm;" /></div>
    @else<div style="width:26mm; height:19mm; margin-left:7mm; border:0.7mm solid #ffffff; border-radius:3mm; text-align:center; padding-top:7mm;"><span style="font-size:20pt; font-weight:bold; color:#ffffff;">{{ $t->initials() }}</span></div>@endif
</div>
<div class="abs" style="left:6mm; top:48mm; width:46mm; text-align:center; font-family:certserif; font-weight:bold; font-size:{{ $t->fit($t->d->instituteName, 11, 28) }}pt; color:#ffffff; line-height:1.25;">{!! $t->institute() !!}</div>
<div class="abs" style="left:6mm; top:84mm; width:46mm; text-align:center; font-family:certsans; font-size:6.8pt; line-height:1.5; color:{{ $t->c('lightMuted') }};">{!! $t->v($t->d->branchName) !!}<br>{!! $t->v($t->d->address) !!}<br>{{ implode(' , ', $t->d->phones) }}</div>
@if($t->qrOn()){!! $t->box(9, 128, 40, 40, 'background-color:#ffffff; border-radius:2mm;') !!}{!! $t->abs($t->qr(), 10.5, 129.5, 37, 37) !!}@endif
<div class="abs" style="left:5mm; top:171mm; width:48mm; text-align:center; font-family:certsans; font-size:6.6pt; line-height:1.5; color:{{ $t->c('lightMuted') }};">{!! $t->en('serial') !!}<br><b style="color:#ffffff; font-size:8.5pt;">{{ $t->d->serialNo }}</b><br>{!! $t->en('code') !!}: <b style="color:#ffffff;">{{ $t->d->verifyCode }}</b></div>

<div class="abs" style="left:80mm; top:{{ $bi ? 15 : 19 }}mm; width:196mm;">@include('certificates.blocks.title', ['o' => ['size' => $bi ? 25 : 29, 'spacing' => '3pt', 'divider' => ! $bi]])</div>
<div class="abs" style="left:80mm; top:{{ $bi ? 40 : 46 }}mm; width:{{ $t->bodyW(196) }}mm; height:{{ $bi ? 100 : 96 }}mm; overflow:hidden;">@include('certificates.blocks.body', ['o' => ['nameSize' => 31, 'gap' => $bi ? 1.9 : 3, 'progSize' => 17, 'cols' => 2, 'maxCourses' => $bi ? 6 : 10]])</div>
<div class="abs" style="left:80mm; top:151mm; width:196mm;">@include('certificates.blocks.bottom', ['o' => ['qr' => 0, 'seal' => 24, 'sigW' => 42]])</div>
<div class="abs" style="left:80mm; top:182mm; width:196mm;">@include('certificates.blocks.footer')</div>
@include('certificates.blocks.overlay')
</body></html>
