@php
    /** Generic printed table (registry reports, custom reports): A4 portrait/landscape from PrintLayout, B/W, header row repeats. */
    $fmt = function ($v, $type) {
        if ($v === null || $v === '') return '';
        return match ($type) {
            'money' => \App\Services\Pdf\Figure::money($v, 0),
            'number' => is_numeric($v) ? number_format((float) $v, (float) $v == (int) $v ? 0 : 1) : $v,
            'percent' => $v.'%',
            'date' => \Carbon\Carbon::parse($v)->format('d-M-Y'),
            default => $v,
        };
    };
    $right = fn ($c) => in_array($c['type'] ?? 'text', ['money', 'number', 'percent'], true) || ($c['align'] ?? '') === 'end';
@endphp
<html>
<head>@include('print.style', ['font' => $layout['font'], 'pad' => round($layout['pad'] * 0.35, 1)])</head>
<body>
@include('print.footer')
@include('print.letterhead', ['period' => $period ?? null, 'details' => array_filter([$subtitle ?? null, $filters ?? null]), 'currency' => collect($columns)->contains(fn ($c) => ($c['type'] ?? '') === 'money')])
<table class="grid" repeat_header="1">
    <thead><tr>@foreach ($columns as $c)<th class="{{ $right($c) ? 'r' : '' }}">{{ $c['text'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rows as $i => $row)
        <tr>@foreach ($columns as $c)<td class="{{ $right($c) ? 'r' : '' }}">{{ $fmt($row[$c['key']] ?? null, $c['type'] ?? 'text') }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}">Nothing to show for these filters.</td></tr>
    @endforelse
    @if (! empty($totals))
        <tr class="total">@foreach ($columns as $i => $c)<td class="{{ $right($c) ? 'r' : '' }}">{{ $i === 0 ? 'Total' : (array_key_exists($c['key'], $totals) ? $fmt($totals[$c['key']], $c['type'] ?? 'number') : '') }}</td>@endforeach</tr>
    @endif
    </tbody>
</table>
@if ($truncated)<p class="muted">Only the first {{ count($rows) }} rows are printed; use CSV for the full list.</p>@endif
@include('print.signatures')
</body>
</html>
