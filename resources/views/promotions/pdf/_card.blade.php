{{-- One coupon card, 90 x 54 mm. $card (CardRenderer::data), $design, $bw, $fonts. Tables + inline styles only (mPDF). --}}
@php
    $a = $card['accent'];
    $bw = $card['bw'];
    $ink = '#111111';
    $line = $bw ? '#000000' : $a;
    $en = $card['lang'] !== 'ur';
    $ur = $card['lang'] !== 'en';
    $soft = $bw ? '#ffffff' : '#f4f7fb';
    $urFont = "font-family: {$fonts['urdu']};";
    $terms = $en ? $card['terms_en_short'] : $card['terms_ur_short'];
    if ($terms === '') { $terms = $en ? $card['terms_en_short'] : ''; }
@endphp
@if ($design === 'bold')
{{-- left colour panel with the big value, details on the right --}}
<div style="width: 90mm; height: 54mm; border: 0.3mm solid {{ $line }}; border-radius: 2.5mm; overflow: hidden;">
<table cellpadding="0" cellspacing="0" style="width: 90mm; height: 53mm; border-collapse: collapse;">
<tr>
    <td style="width: 32mm; height: 53mm; background-color: {{ $bw ? '#ffffff' : $a }}; color: {{ $bw ? '#000' : '#fff' }}; text-align: center; vertical-align: middle; padding: 2mm; {{ $bw ? 'border-right: 0.5mm solid #000;' : '' }}">
        @if ($card['logo'])<img src="{{ $card['logo'] }}" style="max-height: 11mm; max-width: 24mm;"><br>@endif
        <div style="font-size: {{ $card['free'] ? 21 : 19 }}pt; font-weight: bold; line-height: 1.05; margin-top: 1mm;">{{ $card['free'] ? 'FREE' : preg_replace('/ OFF$/', '', $card['value_en']) }}</div>
        <div style="font-size: 9pt; letter-spacing: 0.6mm; margin-top: 0.5mm;">{{ $card['free'] ? '' : 'OFF' }}</div>
        @if ($ur)<div dir="rtl" style="{{ $urFont }} font-size: 12pt; margin-top: 1mm;"><span dir="rtl">&rlm;{{ $card['value_ur'] }}</span></div>@endif
    </td>
    <td style="height: 53mm; padding: 3mm 3mm 2mm 3.5mm; vertical-align: middle;">
        <div style="font-size: 6.5pt; color: #555; text-transform: uppercase; letter-spacing: 0.3mm;">{{ $card['institute'] }}</div>
        @if ($en)<div style="font-size: 9.5pt; font-weight: bold; margin-top: 0.8mm; color: {{ $ink }};">{{ $card['headline_en'] }}</div>@endif
        @if ($ur)<div dir="rtl" style="{{ $urFont }} font-size: 12pt; text-align: right; color: {{ $ink }};">{{ $card['headline_ur'] }}</div>@endif
        <div style="margin-top: 1.5mm; border: 0.4mm dashed {{ $line }}; padding: 1mm 2mm; text-align: center; font-size: 12pt; font-weight: bold; letter-spacing: 0.4mm; color: {{ $line }};">{{ $card['code'] }}</div>
        <table cellpadding="0" cellspacing="0" style="width: 100%; margin-top: 1.5mm;"><tr>
            <td style="font-size: 6.5pt; vertical-align: bottom; color: #333;">
                @if ($card['expires'])<b>Valid until {{ $card['expires'] }}</b>@if ($ur)<br><span dir="rtl" style="{{ $urFont }} font-size: 9.5pt;">میعاد: <span dir="ltr">{{ $card['expires'] }}</span></span>@endif<br>@endif
                <span style="font-size: 5.3pt; color: #555;">{{ \Illuminate\Support\Str::limit($terms, 70) }}</span>
            </td>
            <td style="width: 15mm; text-align: right; vertical-align: bottom;">@if ($card['qr'])<img src="{{ $card['qr'] }}" style="width: 14mm; height: 14mm;">@endif</td>
        </tr></table>
    </td>
</tr>
</table>
</div>
@elseif ($design === 'ticket')
{{-- serif ticket: double border, centred, perforation line --}}
<div style="width: 90mm; height: 54mm; border: 0.5mm double {{ $line }}; border-radius: 1.5mm; background-color: {{ $bw ? '#ffffff' : $soft }}; overflow: hidden;">
<table cellpadding="0" cellspacing="0" style="width: 90mm; height: 53mm; border-collapse: collapse; font-family: {{ $fonts['serif'] }};">
<tr>
    <td style="width: 60mm; height: 53mm; padding: 2.5mm 2mm 1.5mm 4mm; vertical-align: middle; border-right: 0.35mm dashed {{ $line }};">
        <table cellpadding="0" cellspacing="0" style="width: 100%;"><tr>
            @if ($card['logo'])<td style="width: 11mm; vertical-align: middle;"><img src="{{ $card['logo'] }}" style="max-height: 9mm; max-width: 10mm;"></td>@endif
            <td style="vertical-align: middle; font-size: 8pt; font-weight: bold; color: {{ $line }};">{{ $card['institute'] }}<br><span style="font-size: 5.5pt; letter-spacing: 0.5mm; font-weight: normal; color: #444;">COUPON</span></td>
        </tr></table>
        <div style="font-size: 20pt; font-weight: bold; color: {{ $line }}; line-height: 1.05; margin-top: 1.5mm;">{{ $card['value_en'] }}@if ($ur) <span dir="rtl" style="{{ $urFont }} font-size: 14pt; font-weight: normal;">&nbsp;{{ $card['value_ur'] }}</span>@endif</div>
        @if ($en)<div style="font-size: 9pt; color: {{ $ink }}; margin-top: 0.5mm;">{{ $card['headline_en'] }}</div>@endif
        @if ($ur)<div dir="rtl" style="{{ $urFont }} font-size: 12pt; text-align: left; color: {{ $ink }};">{{ $card['headline_ur'] }}</div>@endif
        <div style="font-size: 5.5pt; color: #444; margin-top: 1mm;">{{ \Illuminate\Support\Str::limit($terms, 95) }}</div>
    </td>
    <td style="padding: 2mm; text-align: center; vertical-align: middle;">
        @if ($card['qr'])<img src="{{ $card['qr'] }}" style="width: 16mm; height: 16mm;"><br>@endif
        <div style="font-size: 7.5pt; font-weight: bold; letter-spacing: 0.2mm; margin-top: 1mm; color: {{ $ink }};">{{ $card['code'] }}</div>
        @if ($card['expires'])<div style="font-size: 5.5pt; color: #333; margin-top: 0.8mm;">Valid until<br><b>{{ $card['expires'] }}</b></div>@endif
    </td>
</tr>
</table>
</div>
@elseif ($design === 'minimal')
{{-- thin lines, no fills: the cheapest to photocopy --}}
<div style="width: 90mm; height: 54mm; border: 0.25mm solid #222; border-radius: 1mm; overflow: hidden;">
<table cellpadding="0" cellspacing="0" style="width: 90mm; height: 54mm; border-collapse: collapse;">
<tr><td colspan="2" style="padding: 3mm 4mm 0 4mm; height: 11mm; vertical-align: middle; border-bottom: 0.25mm solid #222;">
    <table cellpadding="0" cellspacing="0" style="width: 100%;"><tr>
        @if ($card['logo'])<td style="width: 11mm;"><img src="{{ $card['logo'] }}" style="max-height: 8mm; max-width: 10mm;"></td>@endif
        <td style="font-size: 8pt; font-weight: bold;">{{ $card['institute'] }}</td>
        <td style="text-align: right; font-size: 6pt; letter-spacing: 0.5mm; color: #444;">COUPON</td>
    </tr></table>
</td></tr>
<tr>
    <td style="height: 30mm; padding: 2mm 2mm 1mm 4mm; vertical-align: middle;">
        <div style="font-size: 19pt; font-weight: bold; color: {{ $bw ? '#000' : $a }}; line-height: 1.1;">{{ $card['value_en'] }}</div>
        @if ($en)<div style="font-size: 8.5pt; margin-top: 0.5mm;">{{ $card['headline_en'] }}</div>@endif
        @if ($ur)<div dir="rtl" style="{{ $urFont }} font-size: 12pt; text-align: left;">{{ $card['headline_ur'] }}</div>@endif
        <div style="font-size: 12pt; font-weight: bold; letter-spacing: 0.4mm; margin-top: 1mm;">{{ $card['code'] }}</div>
    </td>
    <td style="width: 22mm; text-align: center; vertical-align: middle; padding-right: 3mm;">@if ($card['qr'])<img src="{{ $card['qr'] }}" style="width: 18mm; height: 18mm;">@endif</td>
</tr>
<tr><td colspan="2" style="padding: 0 4mm 2mm 4mm; font-size: 5.5pt; color: #444; vertical-align: bottom; height: 9mm;">
    @if ($card['expires'])<b>Valid until {{ $card['expires'] }}</b>@if ($ur) &nbsp;<span dir="rtl" style="{{ $urFont }} font-size: 9pt;">میعاد: <span dir="ltr">{{ $card['expires'] }}</span></span>@endif &nbsp;&middot;&nbsp; @endif{{ \Illuminate\Support\Str::limit($terms, 100) }}
</td></tr>
</table>
</div>
@else
{{-- classic: colour header band, value + details left, QR right, footer line (mPDF does not hand the colour of a cell down to a table inside it) --}}
<div style="width: 90mm; height: 54mm; border: 0.3mm solid {{ $line }}; border-radius: 2.5mm; overflow: hidden;">
<table cellpadding="0" cellspacing="0" style="width: 90mm; height: 54mm; border-collapse: collapse;">
<tr><td colspan="2" style="height: 10mm; background-color: {{ $bw ? '#ffffff' : $a }}; padding: 1.5mm 4mm; vertical-align: middle; {{ $bw ? 'border-bottom: 0.5mm solid #000;' : '' }}">
    <table cellpadding="0" cellspacing="0" style="width: 100%;"><tr>
        @if ($card['logo'])<td style="width: 11mm; vertical-align: middle;"><img src="{{ $card['logo'] }}" style="max-height: 8mm; max-width: 10mm;"></td>@endif
        <td style="color: {{ $bw ? '#000' : '#fff' }}; font-size: 9pt; font-weight: bold; vertical-align: middle;">{{ $card['institute'] }}</td>
        <td style="color: {{ $bw ? '#000' : '#fff' }}; text-align: right; font-size: 6.5pt; letter-spacing: 0.5mm; vertical-align: middle;">COUPON</td>
    </tr></table>
</td></tr>
<tr>
    <td style="padding: 2mm 1mm 0 4mm; vertical-align: top;">
        <table cellpadding="0" cellspacing="0" style="width: 100%;"><tr>
            <td style="font-size: 19pt; font-weight: bold; color: {{ $line }}; line-height: 1.1;">{{ $card['value_en'] }}</td>
            @if ($ur)<td dir="rtl" style="{{ $urFont }} font-size: 14pt; color: {{ $line }}; text-align: right; vertical-align: middle; padding-right: 2mm;">{{ $card['value_ur'] }}</td>@endif
        </tr></table>
        @if ($en)<div style="font-size: 8.5pt; color: {{ $ink }}; margin-top: 0.3mm;">{{ $card['headline_en'] }}</div>@endif
        @if ($ur)<div dir="rtl" style="{{ $urFont }} font-size: 12pt; text-align: left; color: {{ $ink }};">{{ $card['headline_ur'] }}</div>@endif
        <div style="margin-top: 1.2mm; border: 0.4mm dashed {{ $line }}; padding: 0.8mm 2mm; text-align: center; font-size: 12pt; font-weight: bold; letter-spacing: 0.4mm; color: {{ $line }}; width: 44mm;">{{ $card['code'] }}</div>
    </td>
    <td style="width: 24mm; text-align: center; vertical-align: middle; padding: 1mm 3mm 0 0;">
        @if ($card['qr'])<img src="{{ $card['qr'] }}" style="width: 19mm; height: 19mm;"><br><span style="font-size: 5.5pt; color: #444;">Scan for details</span>@endif
    </td>
</tr>
<tr><td colspan="2" style="padding: 0 4mm 1.8mm 4mm; vertical-align: bottom; font-size: 5.6pt; color: #333; height: 9mm;">
    @if ($card['expires'])<b>Valid until {{ $card['expires'] }}</b>@if ($ur) &nbsp;<span dir="rtl" style="{{ $urFont }} font-size: 9pt;">میعاد: <span dir="ltr">{{ $card['expires'] }}</span></span>@endif<br>@endif{{ \Illuminate\Support\Str::limit($terms, 120) }}
</td></tr>
</table>
</div>
@endif
