@php
    $o = ($o ?? []) + ['align' => 'center', 'rule' => $t->c('secondary')];
    $d = $t->d;
@endphp
<div style="text-align:{{ $o['align'] }}; font-family:certsans; font-size:6.6pt; color:{{ $t->c('muted') }}; line-height:1.45;">
    @if($t->opt('verify_line', true))
        {!! $t->en('verify_short') !!} <b style="color:{{ $t->c('ink') }}; font-size:7.4pt;">{{ $t->verifyShort() }}</b> &nbsp;|&nbsp; {!! $t->en('fingerprint') !!}: <b style="color:{{ $t->c('ink') }};">{{ $t->fingerprintShort() }}</b>
    @else
        {!! $t->en('verify') !!} <b style="color:{{ $t->c('ink') }};">{{ $d->verifyUrl }}</b>
    @endif
    @if($d->locale !== 'en') <div dir="rtl" style="font-size:7pt;">{!! $t->ur('verify') !!}</div> @endif
    <div>{!! $t->en('tamper') !!}@if($d->registrationText) &nbsp;|&nbsp; {!! $t->v($d->registrationText) !!}@endif</div>
    <div style="font-family:certsans; font-size:3.2pt; letter-spacing:0.3pt; white-space:nowrap; color:{{ $t->c('muted') }}; padding-top:0.6mm;">{!! $t->microtext() !!}</div>
</div>
