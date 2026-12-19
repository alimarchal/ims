@php
    $o = ($o ?? []) + ['align' => 'center', 'logo' => 17, 'size' => 19, 'font' => 'certserif', 'color' => $t->c('primary'), 'sub' => $t->c('muted'), 'caps' => false, 'weight' => 'bold'];
    $logo = $t->logo();
    $inst = $t->d->instituteName;
    $size = $t->fit($inst, $o['size'], 34);
    $addr = collect([$t->d->branchName, $t->d->address])->filter()->map(fn ($x) => $t->v($x))->implode(' &nbsp;|&nbsp; ');
    $phones = $t->d->phones ? $t->en('tel').': '.e(implode(' , ', $t->d->phones)) : '';
    $left = $o['align'] === 'left';
@endphp
<table @if(! $left) align="center" @endif style="{{ $left ? 'width:100%;' : '' }}">
<tr>
    <td style="width:{{ $o['logo'] + 3 }}mm; vertical-align:middle;">
        @if($logo)
            <img src="{{ $logo }}" style="height:{{ $o['logo'] }}mm;" />
        @else
            <div style="width:{{ $o['logo'] - 2 }}mm; height:{{ $o['logo'] - 2 }}mm; border:0.5mm solid {{ $o['color'] }}; border-radius:2.5mm; text-align:center; {{ $o['color'] === '#ffffff' ? '' : 'background-color:'.$t->fill('tint').';' }} padding-top:{{ ($o['logo'] - 2) * 0.28 }}mm;">
                <span style="font-family:certserif; font-weight:bold; font-size:{{ round($o['logo'] * 0.55, 1) }}pt; color:{{ $o['color'] }};">{{ $t->initials() }}</span>
            </div>
        @endif
    </td>
    <td style="vertical-align:middle; text-align:{{ $left ? 'left' : 'center' }}; padding-left:2mm;">
        <div style="font-family:{{ $o['font'] }}; font-weight:{{ $o['weight'] }}; font-size:{{ $size }}pt; color:{{ $o['color'] }}; {{ $o['caps'] ? 'text-transform:uppercase; letter-spacing:0.4pt;' : '' }}">{!! $t->institute() !!}</div>
        @if($addr !== '' || $phones !== '')
            <div style="font-family:certsans; font-size:7.2pt; color:{{ $o['sub'] }}; line-height:1.35;">{!! $addr !!}@if($addr !== '' && $phones !== '') &nbsp;|&nbsp; @endif {!! $phones !!}</div>
        @endif
    </td>
</tr>
</table>
