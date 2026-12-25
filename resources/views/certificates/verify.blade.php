{{-- Public certificate verification page. Variables: $result (App\Services\Certificates\VerificationResult), optional $appName.
     Self-contained: inline CSS, no external fonts/scripts, works offline and on 320px screens. Holder data is minimised. --}}
@php
    $status = $result->status;
    $tone = match ($status) { 'valid' => ['#0a7d3b', '#e7f6ec', 'Valid certificate', 'صحیح سند'], 'revoked' => ['#b42318', '#fdecea', 'Certificate revoked', 'منسوخ شدہ سند'], default => ['#6b7280', '#f1f2f4', 'Certificate not found', 'سند نہیں ملی'] };
    $fmt = fn ($d) => $d?->format('d M Y');
@endphp
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tone[2] }} - {{ $appName ?? 'Certificate verification' }}</title>
    <style @if(!empty($nonce)) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:#f5f5f7;color:#1d1d1f;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Roboto,Helvetica,Arial,sans-serif;display:flex;align-items:center;justify-content:center;padding:16px}
        .card{width:100%;max-width:460px;background:#fff;border-radius:22px;box-shadow:0 10px 40px rgba(0,0,0,.08);overflow:hidden}
        .badge{padding:26px 22px;text-align:center;background:{{ $tone[1] }};color:{{ $tone[0] }}}
        .badge svg{width:54px;height:54px}
        .badge h1{margin:8px 0 0;font-size:22px;letter-spacing:-.01em}
        .badge p{margin:2px 0 0;font-size:15px;opacity:.85;font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Jameel Noori Nastaleeq",serif}
        dl{margin:0;padding:6px 22px 4px}
        .row{padding:12px 0;border-bottom:1px solid #eee}
        .row:last-child{border-bottom:0}
        dt{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#6e6e73}
        dd{margin:2px 0 0;font-size:17px;font-weight:600;word-break:break-word}
        .note{padding:14px 22px 22px;font-size:13px;color:#6e6e73}
        .warn{margin:0 22px 14px;padding:12px 14px;border-radius:12px;background:#fdecea;color:#b42318;font-size:14px}
        @media (prefers-color-scheme:dark){body{background:#000;color:#f5f5f7}.card{background:#1c1c1e;box-shadow:none}.row{border-color:#2c2c2e}dt,.note{color:#98989d}}
    </style>
</head>
<body>
<main class="card" role="main">
    <section class="badge" aria-live="polite">
        @if($status === 'valid')
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12.5l3 3 5-6"/></svg>
        @elseif($status === 'revoked')
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9 9l6 6M15 9l-6 6"/></svg>
        @else
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16.5v.5"/></svg>
        @endif
        <h1>{{ strtoupper($status === 'not_found' ? 'NOT FOUND' : $status) }}</h1>
        <p dir="rtl" lang="ur">{{ $tone[3] }}</p>
    </section>

    @if($status === 'not_found')
        <p class="note" style="padding-top:18px;">No certificate matches {!! $result->code === '' ? 'this code' : 'the code <b>'.e($result->code).'</b>' !!}. Check the code printed under the QR code on the certificate and try again. If you still cannot verify it, contact the issuing institute.</p>
    @else
        @if($status === 'revoked')
            <p class="warn" style="margin-top:16px;">This certificate was revoked{{ $result->revokedAt ? ' on '.$fmt($result->revokedAt) : '' }}.@if($result->revokedReason) Reason: {{ $result->revokedReason }}@endif Do not accept it as proof of qualification.</p>
        @endif
        <dl>
            @php
                $mode = $nameMode ?? 'masked';
                $holder = $mode === 'full' ? (string) $result->holderName : ($mode === 'hidden' ? '' : $result->maskedHolder());
            @endphp
            @if($holder !== '')<div class="row"><dt>Holder</dt><dd>{{ $holder }}</dd></div>@endif
            @if($result->shows('program'))<div class="row"><dt>Programme</dt><dd>{{ $result->programName }}</dd></div>@endif
            @if($result->shows('issue_date'))<div class="row"><dt>Issued</dt><dd>{{ $fmt($result->issuedOn) }}</dd></div>@endif
            @if($result->shows('grade') && $result->grade)<div class="row"><dt>Grade</dt><dd>{{ $result->grade }}</dd></div>@endif
            @if($result->shows('branch') && $result->branchName)<div class="row"><dt>Campus</dt><dd>{{ $result->branchName }}</dd></div>@endif
            @if($result->shows('institute') && $result->instituteName)<div class="row"><dt>Issued by</dt><dd>{{ $result->instituteName }}</dd></div>@endif
            @if($result->shows('serial'))<div class="row"><dt>Serial no.</dt><dd>{{ $result->serialNo }}</dd></div>@endif
            @if($result->fingerprint)<div class="row"><dt>Fingerprint</dt><dd style="font-family:ui-monospace,Menlo,Consolas,monospace;letter-spacing:.04em">{{ $result->fingerprint }}</dd></div>@endif
        </dl>
        @if($result->integrity === 'mismatch')
            <p class="warn">Warning: the stored record of this certificate does not match its security signature. Do not accept it until the institute confirms it.</p>
        @endif
        @if($result->downloadUrl)
            <p class="note" style="padding-bottom:0"><a href="{{ $result->downloadUrl }}" style="display:inline-block;padding:10px 16px;border-radius:12px;background:#0a7d3b;color:#fff;text-decoration:none;font-weight:600">Download verified copy (PDF)</a></p>
        @endif
        <p class="note">Verification code {{ $result->code }}. @if(($nameMode ?? 'masked') !== 'full')Name is partly hidden to protect the holder's privacy. @endif Compare it with the printed certificate and the holder's identity card.</p>
    @endif
</main>
</body>
</html>
