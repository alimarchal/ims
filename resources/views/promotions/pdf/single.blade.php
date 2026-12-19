<html><head><meta charset="utf-8"><style>body { font-family: {{ $fonts['sans'] }}; color: #111; margin: 0; padding: 0; }</style></head><body>
@include('promotions.pdf._card', ['card' => $card, 'design' => $design, 'bw' => $bw, 'fonts' => $fonts])
</body></html>
