{{-- Footer of every page. $company, $title?, $printed_at?, $printed_by?, $footer_note? --}}
<htmlpagefooter name="finfooter">
    <table width="100%" style="border-top: 0.6px solid #000; font-size: 7.2pt; color: #222;"><tr>
        <td width="75%" style="padding-top: 1mm;">{{ collect([$company?->name, $title ?? null])->filter()->implode(' | ') }} | Printed {{ $printed_at ?? now()->format('d-M-Y H:i') }}@if ($__by = $printed_by ?? $printedBy ?? auth()->user()?->name) by {{ $__by }}@endif | Computer generated document @if (! empty($footer_note))<br>{{ $footer_note }}@endif</td>
        <td width="25%" style="text-align: right; padding-top: 1mm;">Page {PAGENO} of {nbpg}</td>
    </tr></table>
</htmlpagefooter>
<sethtmlpagefooter name="finfooter" page="ALL" value="on" />
