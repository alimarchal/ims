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

    <h2 style="color: black;">Hello,</h2>
    <p style="color: black;text-align: justify;">I wanted to share the fortnightly fee schedule for our students currently registered in the Institute Management System (IMS).
        This reflects all active registrations as of {{ \Carbon\Carbon::now()->format('d-m-Y H:i:s') }}. As part of my role with the system,
        I’ll be sending you reminders about any pending fees each day at 17:30. Don’t worry—I’ll give you a heads-up in advance about any outstanding payments.
        Today, I’m sending you the fee schedule for the period from <span style="font-weight: bold; color: red;">{{ \Carbon\Carbon::parse('2024-09-01')->format('d-M-Y') }} to {{ \Carbon\Carbon::now()->addWeek(2)->format('d-M-Y') }}</span>. You can expect to receive this every day at 17:30, so you’ll always have the latest information at your fingertips.
        Please take a look at the table below for fortnightly fee schedule:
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
        @foreach ($students_data as $item)
            <tr>
                <td style="text-align: center;">{{ $loop->iteration }}</td>
                <td style="text-align: center;">{{ $item->student_id }}</td>
                <td>{{ $item->name }}</td>
                <td>{{ \Carbon\Carbon::parse($item->course_start_time)->format('h-') . \Carbon\Carbon::parse($item->course_end_time)->format('ha') }}</td>
                <td>{{ \App\Models\Course::find($item->course_id)->name }}</td>
                <td>
                    @if(!empty($item->teacher_id))
                        {{ \App\Models\User::find($item->teacher_id)->name }}
                    @else
                        Office
                    @endif
                </td>
                <td style="text-align: center;  @if(\Carbon\Carbon::parse($item->issue_date) < \Carbon\Carbon::now()) background-color: orangered; color: white; @endif">{{ \Carbon\Carbon::parse($item->issue_date)->format('d/M/y') }}</td>
                <td style="text-align: center;">{{ \Carbon\Carbon::parse($item->due_date)->format('d/M/y') }}</td>
                <td style="text-align: center;">{{ number_format($item->fee_amount,2) }}</td>
                <td style="text-align: center;">{{ number_format($item->fee_amount_after_due_date,2) }}</td>
                <td style="text-align: center;">{{ $item->status }}</td>
                <td style="text-align: center;">{{ $item->student_status }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p style="color: black;">
        <strong>This message has been sent automatically.</strong>
        If you have any questions, please feel free to contact us at UAN: +92.335.999.1441.<br>
        Thanks,
        <br>{{ config('app.name') }}
    </p>
</div>

</body>
</html>