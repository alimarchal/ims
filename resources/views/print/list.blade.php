{{-- A4 list. Data: App\Services\Pdf\ListDocument (see there), plus Letterhead::data() --}}
@php
    $X = fn ($v) => \App\Services\Pdf\ListDocument::text($v, $rtl);
    $end = $rtl ? 'left' : 'right';
    $start = $rtl ? 'right' : 'left';
    $tint = $bw ? '#ffffff' : '#eef2f7';
@endphp
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>@include('print.style')
<style>
    table.grid th { text-align: {{ $start }}; background: {{ $tint }}; border-bottom: 0.9px solid #000; }
    table.grid td { text-align: {{ $start }}; }
    table.grid th.e, table.grid td.e { text-align: {{ $end }}; }
    table.grid td.e { white-space: nowrap; }
    table.grid tr.total td.e { border-bottom: 3px double #000; }
    .second { font-size: {{ $font - 1.2 }}pt; color: {{ $bw ? '#000' : '#444' }}; }
    .ur { font-size: {{ $font + 3 }}pt; line-height: 1.15; }
    th .ur { font-size: {{ $font + 2.2 }}pt; }
    .second .ur { font-size: {{ $font + 1.4 }}pt; }
</style></head>
<body>
@include('print.footer')
@include('print.letterhead', ['currency' => $currency ?? false])
@foreach ($sections as $s)
    @if (! empty($s['heading']))<h2 style="text-align: {{ $start }};">{!! $X($s['heading']) !!}</h2>@endif
    <table class="grid" repeat_header="1">
        <thead><tr>@foreach ($s['columns'] as $i => $c)<th width="{{ $s['widths'][$i] }}%" class="{{ ($c['align'] ?? '') === 'end' ? 'e' : '' }}">{!! $X($c['header']) !!}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($s['rows'] as $row)
            <tr style="page-break-inside: avoid;">@foreach ($s['columns'] as $i => $c)<td class="{{ ($c['align'] ?? '') === 'end' ? 'e' : '' }}">{!! $X($row[$i] ?? '') !!}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($s['columns']) }}">{!! $X($tr('Nothing to show for these filters.')) !!}</td></tr>
        @endforelse
        @if (! empty($s['totals']))
            <tr class="total">@foreach ($s['columns'] as $i => $c)<td class="{{ ($c['align'] ?? '') === 'end' ? 'e' : '' }}">{!! $X($s['totals'][$i] ?? '') !!}</td>@endforeach</tr>
        @endif
        </tbody>
    </table>
@endforeach
@foreach ($notes as $n)<p style="text-align: {{ $start }};">{!! $X($n) !!}</p>@endforeach
@if (! empty($signs))@include('print.signatures', ['signs' => is_array($signs) ? $signs : [$tr('Prepared by'), $tr('Checked by'), $tr('Approved by')]])@endif
</body>
</html>
