@php use Carbon\Carbon; @endphp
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

        /* Typography */
        .header {
            color: #2c3e50;
            margin-bottom: 20px;
            font-size: 24px;
            text-align: center;
        }

        .text-content {
            color: #444;
            text-align: justify;
            margin-bottom: 20px;
            font-size: 16px;
            line-height: 1.6;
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

    <h1 class="header">Certificate Issuance Report</h1>

    <p class="text-content">
        Today's report includes all certificates generated and issued as of
        <span class="timestamp">{{ Carbon::now()->format('d-m-Y H:i:s') }}</span>.
        You can find the complete list of today's issued certificates in the table below:
    </p>
    <table>
        <thead>
        <tr>
            <th style="text-align: center;">#</th>
            <th style="text-align: center;">StudentID</th>
            <th style="text-align: center;">BranchID</th>
            <th>Name</th>
            <th>Certificate No</th>
            <th>Date</th>
            <th>Mobile</th>
            <th>Certificate</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($issued_certificate as $item)
            <tr>
                <td style="text-align: center;">{{ $loop->iteration }}</td>
                <td style="text-align: center;">{{ $item->student_id }}</td>
                <td>{{ $item->branch?->branch_custom_code }}</td>
                <td style="text-align: center;">
                    {{ $item->student?->gender == 'Male' ? 'Mr.' : 'Ms.' }} {{ $item->student?->firstname . ' ' . $item->student?->lastname }}
                    {{  $item->student?->guardian_is }} {{ $item->student?->guardian_name }}
                </td>
                <td>{{ $item->id }}</td>
                <td>{{ Carbon::parse($item->created_at)->format('D, d M Y H:i:s') }}</td>
                <td>{{ $item->cell_no }}</td>
                <td>{{ $item->certificate_name }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <p style="color: black;text-align: justify;">
        Thanks,
        <br>{{ config('app.name') }}
    </p>
</div>

</body>
</html>