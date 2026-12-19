<htmlpagefooter name="payfooter">
    <table width="100%" style="border-top: 0.6px solid #000; font-size: 7.2pt; color: #555;">
        <tr>
            <td width="70%" style="padding-top: 1mm;">{{ $company?->name }} &nbsp;|&nbsp; {{ $branch?->name }} &nbsp;|&nbsp; Computer generated payroll document. Printed {{ $printed_at }}.</td>
            <td width="30%" style="text-align: right; padding-top: 1mm;">Page {PAGENO} of {nbpg}</td>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="payfooter" value="on" />
