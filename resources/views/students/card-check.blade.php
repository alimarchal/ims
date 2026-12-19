{{-- Public student card check (/s/{token}). Self-contained (inline CSS, no external assets). Shows NO personal data: initials,
     programme, valid-until and status only. $card is null when the token is unknown. --}}
@php
    $status = $card['status'] ?? 'unknown';
    $tone = match ($status) {
        'valid' => ['#0a7d3b', '#e7f6ec', 'Valid student card'],
        'expired' => ['#b42318', '#fdecea', 'EXPIRED'],
        'inactive' => ['#b42318', '#fdecea', 'EXPIRED (no longer enrolled)'],
        default => ['#6b7280', '#f1f2f4', 'Card not found'],
    };
@endphp
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tone[2] }}</title>
    <style @if(!empty($nonce)) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:#f5f5f7;color:#1d1d1f;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;display:flex;align-items:center;justify-content:center;padding:16px}
        .card{width:100%;max-width:420px;background:#fff;border-radius:22px;box-shadow:0 10px 40px rgba(0,0,0,.08);overflow:hidden}
        .badge{padding:24px 22px;text-align:center;background:{{ $tone[1] }};color:{{ $tone[0] }}}
        .badge h1{margin:0;font-size:22px;letter-spacing:.01em}
        dl{margin:0;padding:6px 22px 4px}
        .row{padding:12px 0;border-bottom:1px solid #eee}
        .row:last-child{border-bottom:0}
        dt{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#6e6e73}
        dd{margin:2px 0 0;font-size:17px;font-weight:600}
        .note{padding:12px 22px 20px;font-size:13px;color:#6e6e73}
        @media (prefers-color-scheme:dark){body{background:#000;color:#f5f5f7}.card{background:#1c1c1e;box-shadow:none}.row{border-color:#2c2c2e}dt,.note{color:#98989d}}
    </style>
</head>
<body>
<main class="card" role="main">
    <section class="badge" aria-live="polite"><h1 data-testid="card-status">{{ $tone[2] }}</h1></section>
    @if($card)
        <dl>
            <div class="row"><dt>Student</dt><dd>{{ $card['initials'] }}</dd></div>
            <div class="row"><dt>Programme</dt><dd>{{ $card['program'] ?? '—' }}</dd></div>
            <div class="row"><dt>Valid until</dt><dd>{{ $card['valid_until'] ?? '—' }}</dd></div>
            <div class="row"><dt>Issued by</dt><dd>{{ $card['institute'] }}</dd></div>
        </dl>
        <p class="note">Only these details are shown publicly. Staff can open the full record after signing in.</p>
    @else
        <p class="note">This code does not belong to a student card of this institute.</p>
    @endif
</main>
</body>
</html>
