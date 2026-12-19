@if ($student)
<table class="meta" width="100%">
    <tr>
        <td width="18%" class="muted">Student</td><td width="40%" class="bold">{{ $student->full_name }}</td>
        <td width="18%" class="muted">Student ID</td><td class="bold">{{ $student->admission_no }}</td>
    </tr>
    @if ($student_phone)
    <tr><td class="muted">Mobile</td><td>{{ $student_phone }}</td><td></td><td></td></tr>
    @endif
</table>
@endif
