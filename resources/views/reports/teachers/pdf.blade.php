@php
    /** Teacher-wise reports, A4 (grid: landscape), black & white, page x of y. */
    $sum = fn (array $rows, string $k) => array_sum(array_column($rows, $k));
@endphp
<html>
<head>@include('print.style', ['font' => 8.5])<style> .names { font-size: 7.5pt; } </style></head>
<body>
@include('print.footer')
@include('print.letterhead', ['period' => $from->format('d-M-Y').' to '.$to->format('d-M-Y'), 'details' => $teacher ? ['Teacher: '.$teacher] : [], 'currency' => false])
@if ($view === 'slots')
    @forelse ($data['rows'] as $t)
        <h2>{{ $t['teacher'] }} — {{ $t['students'] }} students ({{ $t['running'] }} running, {{ $t['completed'] }} completed)</h2>
        <table class="grid">
            <thead><tr><th width="11%">Time</th><th width="7%" class="r">Students</th><th width="7%" class="r">Running</th><th width="8%" class="r">Completed</th><th width="20%">Courses</th><th>Students (admission no · name · course)</th></tr></thead>
            @foreach ($t['slots'] as $s)
                <tr><td>{{ $s['time'] }}<br><span class="muted">{{ implode(', ', $s['rooms']) }}</span></td><td class="r">{{ $s['students'] }}</td><td class="r">{{ $s['running'] }}</td><td class="r">{{ $s['completed'] }}</td>
                    <td>{{ implode(', ', $s['courses']) }}</td>
                    <td class="names">@foreach ($s['list'] as $st){{ $st['admission_no'] }} · {{ $st['name'] }} · {{ $st['course'] }}{{ $st['status'] === 'done' ? ' (completed)' : '' }}{{ $st['role'] ? ' ['.$st['role'].']' : '' }}@if (! $loop->last)<br>@endif @endforeach</td></tr>
            @endforeach
            <tr class="total"><td>Total</td><td class="r">{{ $t['students'] }}</td><td class="r">{{ $t['running'] }}</td><td class="r">{{ $t['completed'] }}</td><td colspan="2"></td></tr>
        </table>
    @empty
        <p>No classes in this period.</p>
    @endforelse
@elseif ($view === 'timetable')
    <table class="grid">
        <thead><tr><th>Teacher</th>@foreach ($data['slots'] as $s)<th class="c">{{ $s }}</th>@endforeach<th class="r">Students</th></tr></thead>
        @foreach ($data['rows'] as $row)
            <tr><td>{{ $row['teacher'] }}</td>@foreach ($data['slots'] as $s)<td class="c">{{ $row['cells'][$s] ?? '' }}</td>@endforeach<td class="r">{{ $row['total'] }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td>@foreach ($data['slots'] as $s)<td class="c">{{ $data['totals'][$s] ?? 0 }}</td>@endforeach<td></td></tr>
    </table>
@elseif ($view === 'load')
    <table class="grid">
        <thead><tr><th>Teacher</th><th class="r">Students</th><th class="r">Running</th><th class="r">Completed</th><th class="r">Course runs</th><th class="r">Courses</th><th class="r">Slots taught</th><th class="r">Hours / day</th></tr></thead>
        @foreach ($data['rows'] as $x)
            <tr><td>{{ $x['teacher'] }}</td><td class="r">{{ $x['students'] }}</td><td class="r">{{ $x['running'] }}</td><td class="r">{{ $x['completed'] }}</td><td class="r">{{ $x['runs'] }}</td><td class="r">{{ $x['courses'] }}</td><td class="r">{{ $x['slots'] }}</td><td class="r">{{ $x['hours_per_day'] }}</td></tr>
        @endforeach
        <tr class="total"><td>Total ({{ count($data['rows']) }} teachers)</td><td class="r">{{ $sum($data['rows'], 'students') }}</td><td class="r">{{ $sum($data['rows'], 'running') }}</td><td class="r">{{ $sum($data['rows'], 'completed') }}</td><td class="r">{{ $sum($data['rows'], 'runs') }}</td><td></td><td class="r">{{ $sum($data['rows'], 'slots') }}</td><td></td></tr>
    </table>
@elseif ($view === 'unassigned')
    <table class="grid">
        <thead><tr><th>Admission no</th><th>Student</th><th>Course</th><th>Room</th><th>Time</th><th>From</th><th>To</th><th>Status</th></tr></thead>
        @forelse ($data['rows'] as $x)
            <tr><td>{{ $x['admission_no'] }}</td><td>{{ $x['student'] }}</td><td>{{ $x['course'] }}</td><td>{{ $x['room'] ?? '—' }}</td><td>{{ $x['time'] ?? '—' }}</td><td>{{ \Carbon\Carbon::parse($x['starts_on'])->format('d-M-Y') }}</td><td>{{ \Carbon\Carbon::parse($x['ends_on'])->format('d-M-Y') }}</td><td>{{ $x['status'] }}</td></tr>
        @empty
            <tr><td colspan="8">Every class has a teacher.</td></tr>
        @endforelse
        <tr class="total"><td colspan="8">Total: {{ count($data['rows']) }} classes without a teacher</td></tr>
    </table>
@else
    <table class="grid">
        <thead><tr><th>Room</th><th>Branch</th><th>Slot</th><th class="r">Students</th><th class="r">Capacity</th><th class="r">Occupancy</th><th>Teachers</th></tr></thead>
        @foreach ($data['rows'] as $x)
            <tr><td>{{ $x['room'] }}</td><td>{{ $x['branch'] }}</td><td>{{ $x['slot'] }}</td><td class="r">{{ $x['students'] }}</td><td class="r">{{ $x['capacity'] }}</td><td class="r">{{ $x['percent'] }}%{{ $x['percent'] > 100 ? ' over' : '' }}</td><td>{{ implode(', ', $x['teachers']) }}</td></tr>
        @endforeach
        <tr class="total"><td colspan="3">Total</td><td class="r">{{ $sum($data['rows'], 'students') }}</td><td class="r">{{ $sum($data['rows'], 'capacity') }}</td><td colspan="2"></td></tr>
    </table>
@endif
@include('print.signatures', ['signs' => ['Prepared by', 'Checked by']])
</body>
</html>
