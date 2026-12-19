<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:16px;background:#f5f5f7;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1d1d1f;">
<div style="max-width:720px;margin:0 auto;background:#fff;border-radius:16px;padding:24px;">
    <h2 style="margin:0 0 4px;font-size:20px;">Certificates issued on {{ $date }}</h2>
    <p style="margin:0 0 16px;color:#6e6e73;font-size:14px;">{{ $institute }} - {{ count($rows) }} {{ count($rows) === 1 ? 'certificate' : 'certificates' }}</p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
        <tr style="text-align:left;color:#6e6e73;">
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">#</th>
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">Serial</th>
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">Holder</th>
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">Programme</th>
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">Campus</th>
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">Grade</th>
            <th style="padding:8px 6px;border-bottom:1px solid #e5e5ea;">Issued by</th>
        </tr>
        </thead>
        <tbody>
        @foreach($rows as $i => $r)
            <tr>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;">{{ $i + 1 }}</td>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;white-space:nowrap;">{{ $r['serial'] }}@if($r['revoked']) <span style="color:#b42318;">(revoked)</span>@endif</td>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;">{{ $r['holder'] }}</td>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;">{{ $r['program'] }}</td>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;">{{ $r['branch'] }}</td>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;">{{ $r['grade'] ?? '-' }}</td>
                <td style="padding:8px 6px;border-bottom:1px solid #f0f0f2;">{{ $r['issued_by'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p style="margin:16px 0 0;color:#6e6e73;font-size:12px;">Automatic daily summary. Recipients are set in Certificate settings.</p>
</div>
</body>
</html>
