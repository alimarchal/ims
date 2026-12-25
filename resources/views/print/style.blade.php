{{-- Shared look of every printed financial document: black on white, ruled like a set of accounts. Optional: $font (pt), $pad (mm), $tone (heading colour of colour prints) --}}
@php($__f = $font ?? 9)
<style>
    @page { margin: 11mm 11mm 17mm 11mm; margin-footer: 6mm; footer: html_finfooter; }
    body { font-family: {{ $fonts['sans'] }}; color: #000; font-size: {{ $__f }}pt; }
    .ur { font-family: {{ $fonts['urdu'] }}; font-size: 12pt; direction: rtl; }
    .muted { color: #333; }
    .small { font-size: {{ max(6.5, $__f - 1.2) }}pt; }
    .right, .r, .num { text-align: right; }
    .num { white-space: nowrap; }
    .center, .c { text-align: center; }
    .bold { font-weight: bold; }
    h2 { font-size: {{ $__f + 1 }}pt; margin: 4.5mm 0 1.2mm 0; page-break-after: avoid; color: {{ $tone ?? '#000' }}; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th { border-top: 0.9px solid #000; border-bottom: 0.9px solid #000; padding: {{ $pad ?? 1.3 }}mm 1.4mm; text-align: left; vertical-align: bottom; font-size: {{ max(6.5, $__f - 0.7) }}pt; }
    table.grid th.num, table.grid th.right, table.grid th.r { text-align: right; }
    table.grid th.c, table.grid th.center { text-align: center; }
    table.grid td { border-bottom: 0.3px solid #aaa; padding: {{ $pad ?? 1.1 }}mm 1.4mm; vertical-align: top; }
    table.grid tr.section td { font-weight: bold; border-bottom: none; padding-top: 2.4mm; }
    table.grid td.in { padding-left: 5mm; }
    /* sub-total: one rule above the figures; grand total: one above, a double rule below */
    table.grid tr.sub td { font-weight: bold; border-bottom: none; }
    table.grid tr.sub td.num, table.grid tr.sub td.right, table.grid tr.sub td.r { border-top: 0.8px solid #000; }
    table.grid tr.total td { font-weight: bold; border-top: 0.8px solid #000; border-bottom: none; }
    table.grid tr.total td.num, table.grid tr.total td.right, table.grid tr.total td.r { border-bottom: 3px double #000; }
    table.meta td { padding: 0.6mm 2mm 0.6mm 0; vertical-align: top; }
    .box { border: 0.8px solid #000; padding: 2.5mm; }
    .void { font-weight: bold; }
    .stamp { border: 1.4px solid #000; padding: 1.5mm 4mm; font-size: 12pt; font-weight: bold; }
</style>
