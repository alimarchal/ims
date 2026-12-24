{{-- Letterhead: institute, branch, address, phone | report title, period, details. $company, $branch (null = all branches), $logo?; $title, $period?, $details? (list of lines), $currency?; $registration?, $qr? (data uri), $tone? (rule colour of colour prints), $rtl? (Urdu document) --}}
@php
    $__rtl = $rtl ?? false;
    $__x = fn ($v) => \App\Services\Pdf\ListDocument::text($v, $__rtl);
    $__t = fn (string $v) => $__x($__rtl ? __($v, [], 'ur') : $v);
    [$__s, $__e] = $__rtl ? ['right', 'left'] : ['left', 'right'];
    $__address = trim(($branch?->address ?? $company?->address).' '.($branch?->city ?? $company?->city));
    $__phone = \App\Support\Validation\Pk::displayPhone($branch?->phone ?? $company?->phone);
    $__contact = collect([$__phone ? 'Tel: '.$__phone : null, $company?->email, ($company?->ntn ?? null) ? 'NTN: '.$company->ntn : null])->filter()->implode('  |  ');
@endphp
<table width="100%" style="border-bottom: 1.4px solid {{ $tone ?? '#000' }}; margin-bottom: 3mm;"><tr>
    @if (! empty($logo))<td width="20mm" style="vertical-align: middle; padding-bottom: 2mm;"><img src="{{ $logo }}" style="max-height: 16mm; max-width: 18mm;"></td>@endif
    <td style="vertical-align: middle; padding-bottom: 2mm; text-align: {{ $__s }};">
        <div style="font-size: 14pt; font-weight: bold;">{{ $company?->name }}</div>
        <div style="font-size: 9pt;">{!! $branch ? $__x($branch->name.($branch->code ? ' ('.$branch->code.')' : '')) : $__t('All branches') !!}</div>
        @if ($__address !== '')<div style="font-size: 8pt;">{{ $__address }}</div>@endif
        @if (! empty($registration))<div style="font-size: 8pt;">{{ $registration }}</div>@endif
        @if ($__contact !== '')<div style="font-size: 8pt;">{{ $__contact }}</div>@endif
    </td>
    <td width="{{ empty($qr) ? 42 : 34 }}%" style="text-align: {{ $__e }}; vertical-align: middle; padding-bottom: 2mm;">
        <div style="font-size: 13pt; font-weight: bold;">{!! str_replace('class="ur"', 'class="ur" style="font-size: 18pt;"', $__x($title)) !!}</div>
        @if (! empty($period))<div style="font-size: 9.5pt; font-weight: bold;">{!! str_replace('class="ur"', 'class="ur" style="font-size: 13pt;"', $__x($period)) !!}</div>@endif
        @foreach ($details ?? [] as $__d)<div style="font-size: 8pt;">{!! $__x($__d) !!}</div>@endforeach
        @if ($currency ?? true)<div style="font-size: 8pt;">{!! $__t('Amounts in Pakistani Rupees (Rs)') !!}</div>@endif
    </td>
    @if (! empty($qr))<td width="21mm" style="text-align: right; vertical-align: middle; padding-bottom: 2mm;"><img src="{{ $qr }}" style="width: 19mm; height: 19mm;"></td>@endif
</tr></table>
