@php
    /** Generic printed table (registry reports, custom reports): A4 portrait/landscape from PrintLayout, B/W, header row repeats. */
    $fmt = function ($v, $type) {
        if ($v === null || $v === '') return '';
        return match ($type) {
            'money' => number_format((float) $v, 0),
            'number' => is_numeric($v) ? number_format((float) $v, (float) $v == (int) $v ? 0 : 1) : $v,
            'percent' => $v.'%',
            'date' => \Carbon\Carbon::parse($v)->format('d-M-Y'),
            default => $v,
        };
    };
    $right = fn ($c) => in_array($c['type'] ?? 'text', ['money', 'number', 'percent'], true) || ($c['align'] ?? '') === 'end';
@endphp
<html>
<head>
<style>
    @page { margin: 10mm 9mm 12mm 9mm; footer: html_foot; }
    body { font-family: {{ $fonts['sans'] }}; font-size: {{ $layout['font'] }}pt; color: #000; }
    .inst { font-size: 12.5pt; font-weight: bold; }
    .muted { color: #333; font-size: {{ max(6.5, $layout['font'] - 1) }}pt; }
    .title { font-size: 11pt; font-weight: bold; }
    table.g { width: 100%; border-collapse: collapse; margin-top: 5pt; }
    table.g th, table.g td { border: 0.5pt solid #555; padding: {{ $layout['pad'] }}pt {{ $layout['pad'] + 1 }}pt; vertical-align: top; }
    table.g thead th { border-bottom: 1pt solid #000; text-align: left; font-size: {{ max(6, $layout['font'] - 0.5) }}pt; }
    .r { text-align: right !important; }
    tr.total td { font-weight: bold; border-top: 1pt solid #000; }
    tr.alt td { background: #f2f2f2; }
</style>
</head>
<body>
<htmlpagefooter name="foot">
    <table width="100%" class="muted"><tr>
        <td>{{ $company?->name }} · {{ $title }} · printed {{ now()->format('d-M-Y H:i') }} by {{ $printedBy }}</td>
        <td style="text-align: right">Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>
<table width="100%"><tr>
    <td style="vertical-align: bottom">
        <div class="inst">{{ $company?->name }}</div>
        <div class="muted">{{ $branch ? $branch->name.($branch->address ? ' · '.$branch->address : '') : 'All branches' }}</div>
        <div class="title">{{ $title }}</div>
        @if (! empty($subtitle))<div class="muted">{{ $subtitle }}</div>@endif
    </td>
    <td style="text-align: right; vertical-align: bottom" class="muted">
        @if (! empty($period))<b style="font-size: 9.5pt; color: #000">{{ $period }}</b><br>@endif
        @if (! empty($filters)){{ $filters }}@endif
    </td>
</tr></table>
<table class="g" repeat_header="1">
    <thead><tr>@foreach ($columns as $c)<th class="{{ $right($c) ? 'r' : '' }}">{{ $c['text'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rows as $i => $row)
        <tr class="{{ $i % 2 ? 'alt' : '' }}">@foreach ($columns as $c)<td class="{{ $right($c) ? 'r' : '' }}">{{ $fmt($row[$c['key']] ?? null, $c['type'] ?? 'text') }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}">Nothing to show for these filters.</td></tr>
    @endforelse
    @if (! empty($totals))
        <tr class="total">@foreach ($columns as $i => $c)<td class="{{ $right($c) ? 'r' : '' }}">{{ $i === 0 ? 'Total' : (array_key_exists($c['key'], $totals) ? $fmt($totals[$c['key']], $c['type'] ?? 'number') : '') }}</td>@endforeach</tr>
    @endif
    </tbody>
</table>
@if ($truncated)<p class="muted">Only the first {{ count($rows) }} rows are printed; use CSV for the full list.</p>@endif
</body>
</html>
