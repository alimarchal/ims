{{-- Footer of every page. $company, $title?, $printed_at?, $printed_by?, $footer_note?, $rtl? (Urdu document) --}}
@php
    $__rtl = $rtl ?? false;
    $__x = fn ($v) => \App\Services\Pdf\ListDocument::text($v, $__rtl);
    $__by = $printed_by ?? $printedBy ?? auth()->user()?->name;
@endphp
<htmlpagefooter name="finfooter">
    <table width="100%" style="border-top: 0.6px solid #000; font-size: 7.2pt; color: #222;"><tr>
        @if ($__rtl)
        <td width="75%" style="padding-top: 1mm; text-align: right;">{!! collect([$company?->name, $title ?? null])->filter()->map($__x)->implode(' | ') !!} | {!! $__x(__('Printed :date by :name', ['date' => $printed_at ?? now()->format('d-M-Y H:i'), 'name' => $__by], 'ur')) !!}</td>
        <td width="25%" style="text-align: left; padding-top: 1mm;" dir="ltr">{PAGENO} / {nbpg}</td>
        @else
        <td width="75%" style="padding-top: 1mm;">{!! collect([$company?->name, $title ?? null])->filter()->map($__x)->implode(' | ') !!} | Printed {{ $printed_at ?? now()->format('d-M-Y H:i') }}@if ($__by) by {{ $__by }}@endif | Computer generated document @if (! empty($footer_note))<br>{{ $footer_note }}@endif</td>
        <td width="25%" style="text-align: right; padding-top: 1mm;">Page {PAGENO} of {nbpg}</td>
        @endif
    </tr></table>
</htmlpagefooter>
<sethtmlpagefooter name="finfooter" page="ALL" value="on" />
