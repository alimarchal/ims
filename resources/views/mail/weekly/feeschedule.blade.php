<html>
<head>
    <style>
        body {
            color: black;
            font-family: Arial, sans-serif;
            line-height: 1.6;
            margin: 0;
            padding: 0;
        }
        table {
            color: black;
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        th, td {
            border: 1px solid black; /* Collapse border */
            padding: 2px;
            text-align: center;
        }
        th {
            background-color: lightgray; /* Light gray background for header */
        }
        h1 {
            color: #333; /* Darker text for the header */
        }
    </style>
</head>
<body>


<div style="padding: 30px;">

    <p style="color: black;text-align: justify;">Institute Management System (IMS) Fee Schedule From <span style="font-weight: bold; color: red;">{{ \Carbon\Carbon::now()->format('d-M-Y') }} to {{ \Carbon\Carbon::now()->addWeek(2)->format('d-M-Y') }}</span>.
    </p>

    <table>
        <thead>
        <tr>
            <th style="text-align: center;">#</th>
            <th style="text-align: center;">SID</th>
            <th>Name</th>
            <th>Time</th>
            <th>Course</th>
            <th>Teacher</th>
            <th>Fee Date</th>
            <th style="text-align: center;">Due Date</th>
            <th style="text-align: center;">Amount</th>
            <th style="text-align: center;">After Due</th>
            <th style="text-align: center;">Fee Status</th>
            <th style="text-align: center;">Student</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($students_data as $index => $item)
            <tr>
                <td style="text-align: center;">{{ $index + 1 }}</td>
                <td style="text-align: center;">{{ $item['student_id'] }}</td>
                <td>{{ $item['name'] }}</td>
                <td>{{ $item['time'] }}</td>
                <td>{{ $item['course_name'] }}</td>
                <td>{{ $item['teacher_name'] }}</td>
                <td style="text-align: center; @if($item['issue_date_highlight']) background-color: orangered; color: white; @endif">
                    {{ $item['issue_date'] }}
                </td>
                <td style="text-align: center;">{{ $item['due_date'] }}</td>
                <td style="text-align: center;">{{ $item['fee_amount'] }}</td>
                <td style="text-align: center;">{{ $item['fee_amount_after_due_date'] }}</td>
                <td style="text-align: center;">{{ $item['status'] }}</td>
                <td style="text-align: center;">{{ $item['student_status'] }}</td>
            </tr>
        @endforeach
        <!-- Total Row -->
        <tr>
            <td colspan="8" style="text-align: right; font-weight: bold;">Total</td>
            <td style="text-align: center; font-weight: bold;">{{ $total_fee_amount }}</td>
            <td style="text-align: center; font-weight: bold;">{{ $total_fee_amount_after_due }}</td>
            <td colspan="2"></td>
        </tr>
        </tbody>
    </table>
    <p style="color: black;">
        Thanks,
        <br>{{ config('app.name') }}
    </p>
</div>

</body>
</html>