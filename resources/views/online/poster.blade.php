{{-- A4 campaign poster: black and white, laser friendly. Data: institute, branch, address, phone, headline(_ur), lang, url, short, coupon, qr --}}
<html><head><style>
    body { font-family: {{ $fonts['sans'] }}; color: #000; }
    .wrap { text-align: center; padding-top: 18mm; }
    .inst { font-size: 26pt; font-weight: bold; }
    .branch { font-size: 13pt; margin-top: 2mm; }
    .rule { border-top: 0.6pt solid #000; margin: 9mm 30mm; }
    .head { font-size: 40pt; font-weight: bold; margin-top: 6mm; }
    .ur { font-family: {{ $fonts['urdu'] }}; font-size: 30pt; direction: rtl; margin-top: 4mm; }
    .qr { margin-top: 12mm; }
    .scan { font-size: 13pt; margin-top: 4mm; }
    .url { font-size: 17pt; font-weight: bold; margin-top: 6mm; }
    .code { display: inline-block; border: 1pt dashed #000; padding: 3mm 8mm; font-size: 20pt; font-weight: bold; margin-top: 8mm; letter-spacing: 2pt; }
    .foot { font-size: 11pt; margin-top: 14mm; }
</style></head><body><div class="wrap">
    <div class="inst">{{ $institute }}</div>
    @if ($branch)<div class="branch">{{ $branch }}</div>@endif
    <div class="rule"></div>
    @if ($lang !== 'ur')<div class="head">{{ $headline }}</div>@endif
    @if ($lang !== 'en')<div class="ur">{{ $headline_ur }}</div>@endif
    <div class="qr"><img src="{{ $qr }}" width="85mm" height="85mm" alt=""></div>
    <div class="scan">Scan with your phone camera @if ($lang !== 'en')<span style="font-family: {{ $fonts['urdu'] }}">· موبائل کیمرے سے اسکین کریں</span>@endif</div>
    <div class="url">{{ $short }}</div>
    @if ($coupon)<div class="code">{{ $coupon }}</div>@endif
    <div class="foot">@if ($address){{ $address }}<br>@endif @if ($phone){{ $phone }}@endif</div>
</div></body></html>
