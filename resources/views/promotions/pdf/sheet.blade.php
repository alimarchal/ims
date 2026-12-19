<html><head><meta charset="utf-8"><style>body { font-family: {{ $fonts['sans'] }}; color: #111; }</style></head><body>
@php($rows = array_chunk($cards, 2))
@foreach (array_chunk($rows, 5) as $pageRows)
    <table cellpadding="0" cellspacing="0" style="width: 190mm; border-collapse: collapse;">
    @foreach ($pageRows as $row)
        <tr>
        @foreach ($row as $card)
            <td style="width: 95mm; height: 55mm; padding: 0.5mm 2.5mm; border: 0.15mm dashed #aaa; vertical-align: middle;">@include('promotions.pdf._card', ['card' => $card, 'design' => $design, 'bw' => $bw, 'fonts' => $fonts])</td>
        @endforeach
        @if (count($row) < 2)<td style="width: 95mm; height: 55mm; border: 0.15mm dashed #aaa;"></td>@endif
        </tr>
    @endforeach
    </table>
    @if (! $loop->last)<pagebreak />@endif
@endforeach
</body></html>
