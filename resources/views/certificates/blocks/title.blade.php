@php
    $o = ($o ?? []) + ['font' => 'certserif', 'size' => 30, 'color' => $t->c('primary'), 'spacing' => '2pt', 'caps' => true, 'divider' => true, 'align' => 'center', 'weight' => 'bold', 'italic' => false, 'key' => null];
    $div = $t->img(\App\Services\Certificates\Ornaments::divider($t->c('secondary'), $t->c('primary')));
@endphp
<div style="text-align:{{ $o['align'] }}; font-family:{{ $o['font'] }}; font-size:{{ $o['size'] }}pt; font-weight:{{ $o['weight'] }}; {{ $o['italic'] ? 'font-style:italic;' : '' }} color:{{ $o['color'] }}; letter-spacing:{{ $o['spacing'] }}; {{ $o['caps'] && $t->locale() !== 'ur' ? 'text-transform:uppercase;' : '' }} line-height:1.15;">{!! $t->title($o['key']) !!}</div>
@if($o['divider'])
    <div style="text-align:{{ $o['align'] }}; padding-top:1.2mm;"><img src="{{ $div }}" style="width:62mm; height:3.1mm;" /></div>
@endif
