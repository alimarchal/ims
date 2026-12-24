{{-- Signature lines, never split from each other. $signs? list of labels --}}
<table width="100%" style="page-break-inside: avoid; margin-top: 16mm; font-size: 8.5pt;"><tr>
    @foreach ($signs ?? ['Prepared by', 'Checked by', 'Approved by'] as $__s)
        @if (! $loop->first)<td width="5%"></td>@endif
        <td style="border-top: 0.8px solid #000; padding-top: 1mm; text-align: center;">{!! \App\Services\Pdf\ListDocument::text($__s, $rtl ?? false) !!}</td>
    @endforeach
</tr></table>
