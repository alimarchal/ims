{{-- Public offer page opened from the QR on a coupon card. $o = PublicOffers::find() or null. Validity and wording only: no names, counts or branches.
     Self-contained (inline CSS, no scripts, no external fonts), readable on 320 px phones. --}}
@php
    $status = $o['status'] ?? 'none';
    $tone = match ($status) {
        'valid' => ['#0a7d3b', '#e7f6ec', 'Offer valid', 'آفر قابل استعمال ہے'],
        'upcoming' => ['#8a5a00', '#fff4dc', 'Offer not started yet', 'آفر ابھی شروع نہیں ہوئی'],
        'expired' => ['#b42318', '#fdecea', 'Offer has ended', 'آفر ختم ہو چکی ہے'],
        'inactive' => ['#6b7280', '#f1f2f4', 'Offer not available right now', 'آفر فی الحال دستیاب نہیں'],
        default => ['#6b7280', '#f1f2f4', 'Offer not found', 'آفر نہیں ملی'],
    };
    $fmt = fn ($d) => $d ? \Carbon\CarbonImmutable::parse($d)->format('d M Y') : null;
@endphp
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tone[2] }} - {{ $o['institute'] ?? $appName }}</title>
    <style @if(!empty($nonce)) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:#f5f5f7;color:#1d1d1f;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Roboto,Helvetica,Arial,sans-serif;display:flex;align-items:center;justify-content:center;padding:16px}
        .card{width:100%;max-width:460px;background:#fff;border-radius:22px;box-shadow:0 10px 40px rgba(0,0,0,.08);overflow:hidden}
        .badge{padding:22px;text-align:center;background:{{ $tone[1] }};color:{{ $tone[0] }}}
        .badge h1{margin:0;font-size:20px}
        .badge p{margin:2px 0 0;font-size:15px;opacity:.85;font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Jameel Noori Nastaleeq",serif}
        .body{padding:20px 22px}
        .inst{font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#6e6e73}
        .value{margin:6px 0 2px;font-size:38px;font-weight:800;line-height:1.1;color:{{ $o['accent'] ?? '#111' }}}
        .ur{font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Jameel Noori Nastaleeq",serif;direction:rtl;text-align:right;font-size:18px;margin:4px 0}
        .row{padding:10px 0;border-top:1px solid #eee}
        dt{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#6e6e73}
        dd{margin:2px 0 0;font-size:17px;font-weight:600}
        .code{display:inline-block;margin-top:8px;padding:8px 14px;border:2px dashed {{ $o['accent'] ?? '#999' }};border-radius:10px;font:700 20px/1.2 ui-monospace,Menlo,Consolas,monospace;letter-spacing:.08em}
        .terms{font-size:13px;color:#6e6e73;margin:10px 0 0}
        .note{padding:0 22px 20px;font-size:13px;color:#6e6e73}
        dl{margin:0}
        @media (prefers-color-scheme:dark){body{background:#000;color:#f5f5f7}.card{background:#1c1c1e;box-shadow:none}.row{border-color:#2c2c2e}dt,.note,.inst,.terms{color:#98989d}}
    </style>
</head>
<body>
<main class="card" role="main">
    <section class="badge" aria-live="polite">
        <h1>{{ $tone[2] }}</h1>
        <p dir="rtl" lang="ur">{{ $tone[3] }}</p>
    </section>
    @if ($o)
        <section class="body">
            <div class="inst">{{ $o['institute'] }}</div>
            <div class="value">{{ $o['value_en'] }}</div>
            <div class="ur" lang="ur">{{ $o['value_ur'] }}</div>
            <div style="font-size:18px;font-weight:600">{{ $o['headline_en'] }}</div>
            <div class="ur" lang="ur">{{ $o['headline_ur'] }}</div>
            <div class="code">{{ $o['code'] }}</div>
            <dl>
                <div class="row"><dt>Applies to / لاگو</dt><dd>{{ $o['applies_en'] }}</dd></div>
                @if ($o['from'] || $o['until'])
                    <div class="row"><dt>Valid / مدت</dt><dd>{{ $fmt($o['from']) ?? 'now' }} &rarr; {{ $fmt($o['until']) ?? '...' }}</dd></div>
                @endif
            </dl>
            @if ($o['terms_en'])<p class="terms">{{ $o['terms_en'] }}</p>@endif
            @if ($o['terms_ur'])<p class="terms ur" lang="ur">{{ $o['terms_ur'] }}</p>@endif
        </section>
        <p class="note">Show this code at the reception when you enrol. / داخلے کے وقت یہ کوڈ ریسپشن پر دکھائیں۔</p>
    @else
        <p class="note" style="padding-top:18px">This link is not valid. Please check the code on your card. / یہ لنک درست نہیں، کارڈ پر کوڈ دوبارہ دیکھیں۔</p>
    @endif
</main>
</body>
</html>
