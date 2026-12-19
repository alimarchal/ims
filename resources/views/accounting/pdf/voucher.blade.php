{{-- A4 voucher, black & white. $v = AccountingBridge::voucher(), $company, $printed_at --}}
<html><head>@include('accounting.pdf._style')</head><body>
<table width="100%" style="border-bottom: 1.4px solid #000; margin-bottom: 3mm;">
    <tr>
        <td>
            <div style="font-size: 14pt; font-weight: bold;">{{ $company?->name }}</div>
            <div class="small">{{ $v['branch'] }}</div>
            <div class="small muted">{{ trim(($company?->address ?? '').' '.($company?->city ?? '')) }}</div>
        </td>
        <td class="right" width="45%">
            <div style="font-size: 13pt; font-weight: bold;">{{ $v['type_name'] ?: $v['type'] }}</div>
            <div class="bold">{{ $v['number'] }}</div>
            <div class="small">Date: {{ \Carbon\Carbon::parse($v['date'])->format('d-M-Y') }}</div>
        </td>
    </tr>
</table>

<table width="100%" class="small" style="margin-bottom: 3mm;">
    <tr><td width="18%" class="muted">Description</td><td>{{ $v['description'] }}</td></tr>
    @if ($v['reference'])<tr><td class="muted">Reference</td><td>{{ $v['reference'] }}</td></tr>@endif
    @if ($v['reverses'])<tr><td class="muted">Reverses</td><td>{{ $v['reverses'] }}</td></tr>@endif
    @if ($v['reversed_by'])<tr><td class="muted">Reversed by</td><td class="bold">{{ $v['reversed_by'] }}</td></tr>@endif
</table>

<table class="grid">
    <thead><tr><th width="12%">Code</th><th>Account</th><th>Narration</th><th class="num" width="16%">Debit (Rs)</th><th class="num" width="16%">Credit (Rs)</th></tr></thead>
    <tbody>
    @foreach ($v['lines'] as $l)
        <tr><td>{{ $l['code'] }}</td><td>{{ $l['account'] }}</td><td class="small">{{ $l['description'] }}</td>
            <td class="num">{{ (float) $l['debit'] ? number_format((float) $l['debit'], 2) : '' }}</td><td class="num">{{ (float) $l['credit'] ? number_format((float) $l['credit'], 2) : '' }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3">Total</td><td class="num">{{ number_format((float) $v['amount'], 2) }}</td><td class="num">{{ number_format((float) $v['amount'], 2) }}</td></tr>
    </tbody>
</table>
<p class="small"><b>Amount in words:</b> {{ $v['amount_words'] }}</p>

<table width="100%" class="sign"><tr>
    <td><span>Prepared by{{ $v['created_by'] ? ': '.$v['created_by'] : '' }}</span></td><td><span>Checked by</span></td><td><span>Approved by</span></td>
</tr></table>
<p class="small muted" style="margin-top: 6mm;">Printed {{ $printed_at }}</p>
</body></html>
