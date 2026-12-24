{{-- 80 mm slip, same look as the fee receipt: one block per row (first column and the last amount on top, the rest as label / value).
     Data: App\Services\Pdf\ListDocument, plus Letterhead::data() --}}
@php
    $X = fn ($v) => \App\Services\Pdf\ListDocument::text($v, $rtl);
    $end = $rtl ? 'left' : 'right';
    $start = $rtl ? 'right' : 'left';
    $empty = fn ($v) => in_array(trim((string) $v), ['', '-', '—', '–'], true);
@endphp
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}"><head>@include('billing.pdf._style')
<style>
    body { font-size: 8pt; color: #000; }
    table { border-collapse: collapse; }
    td { padding: 0.4mm 0; vertical-align: top; text-align: {{ $start }}; }
    td.e { text-align: {{ $end }}; }
    .line { border-top: 0.6px dashed #000; margin: 1.5mm 0; }
    .ur { font-size: 11pt; line-height: 1.1; }
    .second { font-size: 7.3pt; }
    .second .ur { font-size: 9.5pt; }
    tr.next td { border-top: 0.3px solid #888; padding-top: 1mm; }
    tr.last td { padding-bottom: 1mm; }
</style></head>
<body>
<div class="center bold" style="font-size: 10.5pt;">{{ $company?->name }}</div>
<div class="center">{!! $X($branch ? $branch->name.($branch->code ? ' ('.$branch->code.')' : '') : $tr('All branches')) !!}</div>
<div class="line"></div>
<div class="center bold" style="font-size: 10pt;">{!! str_replace('class="ur"', 'class="ur" style="font-size: 15pt;"', $X($title)) !!}</div>
@if (! empty($period))<div class="center bold">{!! $X($period) !!}</div>@endif
@foreach ($details ?? [] as $d)<div class="center small">{!! $X($d) !!}</div>@endforeach
@if (! empty($pairs))
<table width="100%" style="margin-top: 1mm;">@foreach ($pairs as [$label, $value])@continue($empty($value))<tr><td>{!! $X($label) !!}</td><td class="e bold">{!! $X($value) !!}</td></tr>@endforeach</table>
@endif
@foreach ($sections as $s)
    @php
        $ends = array_keys(array_filter($s['columns'], fn ($c, $i) => $i > 0 && ($c['align'] ?? '') === 'end', ARRAY_FILTER_USE_BOTH));
        $key = array_key_last(array_filter($s['columns'], fn ($c) => ! empty($c['money']))) ?? (count($ends) ? end($ends) : null);
        $rest = array_values(array_filter(array_keys($s['columns']), fn ($i) => $i !== 0 && $i !== $key));
    @endphp
    <div class="line"></div>
    @if (! empty($s['heading']))<div class="bold" style="font-size: 9pt; text-align: {{ $start }};">{!! $X($s['heading']) !!}</div>@endif
    <table width="100%">
    @forelse ($s['rows'] as $row)
        @php($lines = array_values(array_filter($rest, fn ($i) => ! $empty($row[$i] ?? ''))))
        <tr class="{{ $loop->first ? '' : 'next' }} {{ $lines ? '' : 'last' }}">
            <td class="bold" width="62%">{!! $X($row[0] ?? '') !!}</td>
            <td class="e bold">@if ($key !== null && ! $empty($row[$key] ?? ''))@if (! in_array($s['columns'][$key]['header'], ['', 'Rs'], true))<div class="second" style="font-weight: normal;">{!! $X($s['columns'][$key]['header']) !!}</div>@endif<div>{!! $X($row[$key]) !!}</div>@endif</td>
        </tr>
        @if ($lines)<tr class="last"><td colspan="2">@foreach ($lines as $i)<div><span class="second">{!! $X($s['columns'][$i]['header']) !!}:</span> {!! implode(' · ', array_map($X, explode("\n", $row[$i]))) !!}</div>@endforeach</td></tr>@endif
    @empty
        <tr><td>{!! $X($tr('Nothing to show for these filters.')) !!}</td></tr>
    @endforelse
    </table>
    @if (! empty($s['totals']))
        <div class="line"></div>
        <table width="100%">@foreach ($s['columns'] as $i => $c)@continue($i === 0 || $empty($s['totals'][$i] ?? ''))<tr><td class="bold">{!! $X($tr('Total').($i === $key && count(array_filter($s['totals'], fn ($t) => ! $empty($t))) <= 2 ? '' : ': '.$c['header'])) !!}</td><td class="e bold" style="font-size: {{ $i === $key ? 10 : 8.5 }}pt;">{!! $X($s['totals'][$i]) !!}</td></tr>@endforeach</table>
    @endif
@endforeach
@foreach ($notes as $n)<div class="line"></div><div class="small" style="text-align: {{ $start }};">{!! $X($n) !!}</div>@endforeach
@if (! empty($signs) && is_array($signs))
<table width="100%" style="margin-top: 11mm;"><tr>@foreach ($signs as $sign)@if (! $loop->first)<td width="6%"></td>@endif<td class="center" style="border-top: 0.6px solid #000;">{!! $X($sign) !!}</td>@endforeach</tr></table>
@endif
<div class="line"></div>
<div class="center small">{!! $X(empty($printed_by) ? $printed_at : $tr('Printed :date by :name', ['date' => $printed_at, 'name' => $printed_by])) !!}</div>
</body></html>
