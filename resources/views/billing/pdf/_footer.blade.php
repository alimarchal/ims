<htmlpagefooter name="docfooter">
    <table width="100%" style="border-top: 0.6px solid {{ $bw ? '#000' : '#9aa3ad' }}; font-size: 7.2pt; color: #555;">
        <tr>
            <td width="70%" style="padding-top: 1mm;">
                @php
                    $__phone = \App\Support\Validation\Pk::displayPhone($branch?->phone ?? $company?->phone);
                    $__line = collect([$company?->name, $__phone ? 'Tel '.$__phone : null, $company?->email])->filter()->implode(' | ');
                @endphp
                {{ $__line }}
                @if (! empty($footer_note))
                    <br>{{ $footer_note }}
                @endif
                <br>Computer generated document. Printed {{ $printed_at }}.
            </td>
            <td width="30%" style="text-align: right; padding-top: 1mm;">Page {PAGENO} of {nbpg}</td>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="docfooter" value="on" />
