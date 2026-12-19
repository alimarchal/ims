<style>
    body { font-family: {{ $fonts['sans'] }}; color: #111; font-size: 9.5pt; }
    .ur { font-family: {{ $fonts['urdu'] }}; font-size: 12pt; direction: rtl; }
    h1 { font-size: 15pt; margin: 0 0 2mm 0; }
    h2 { font-size: 11pt; margin: 4mm 0 2mm 0; color: {{ $bw ? '#000' : ($accent ?? '#111') }}; }
    .muted { color: #555; }
    .small { font-size: 8pt; }
    .right { text-align: right; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th { background: {{ $bw ? '#ffffff' : '#eef2f7' }}; color: {{ $bw ? '#000' : ($accent ?? '#111') }}; border-bottom: 1.2px solid #222; padding: 1.6mm 1.4mm; text-align: left; font-size: 8.5pt; }
    table.grid td { border-bottom: 0.4px solid {{ $bw ? '#444' : '#c8ccd2' }}; padding: 1.4mm; vertical-align: top; }
    table.grid tr.total td { border-top: 1.2px solid #222; border-bottom: none; font-weight: bold; }
    table.meta td { padding: 0.8mm 2mm 0.8mm 0; vertical-align: top; }
    .box { border: 0.8px solid {{ $bw ? '#000' : '#9aa3ad' }}; padding: 2.5mm; }
    .stamp { border: 1.6px solid #000; padding: 1.5mm 4mm; font-size: 13pt; font-weight: bold; letter-spacing: 1px; }
    .void { color: {{ $bw ? '#000' : '#b42318' }}; }
    .tint { background: {{ $bw ? '#ffffff' : '#f6f8fa' }}; }
</style>
