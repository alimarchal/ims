{{-- Institute header: logo | institute + branch address | QR. Expects $company, $branch, $logo, $qr, $title, $number --}}
<table width="100%" style="border-bottom: 1.4px solid {{ $bw ? '#000' : ($accent ?? '#000') }}; margin-bottom: 3mm;">
    <tr>
        @if ($logo)
            <td width="18%" style="vertical-align: middle;"><img src="{{ $logo }}" style="max-height: 18mm; max-width: 30mm;"></td>
        @endif
        <td style="vertical-align: middle;">
            <div style="font-size: 14pt; font-weight: bold;">{{ $company?->name }}</div>
            <div class="small">{{ $branch?->name }}@if ($branch?->code) ({{ $branch->code }})@endif</div>
            <div class="small muted">{{ trim(($branch?->address ?? $company?->address).' '.($branch?->city ?? $company?->city)) }}</div>
            @if (! empty($registration))<div class="small muted">{{ $registration }}</div>@endif
            <div class="small muted">@if ($branch?->phone ?? $company?->phone) Tel: {{ $branch?->phone ?? $company?->phone }} @endif @if ($company?->email) &nbsp; {{ $company->email }} @endif</div>
        </td>
        <td width="30%" class="right" style="vertical-align: middle;">
            <div style="font-size: 13pt; font-weight: bold;">{{ $title }}</div>
            @isset($number)<div class="bold">{{ $number }}</div>@endisset
        </td>
        @if ($qr)
            <td width="20mm" class="right" style="vertical-align: middle;"><img src="{{ $qr }}" style="width: 19mm; height: 19mm;"></td>
        @endif
    </tr>
</table>
