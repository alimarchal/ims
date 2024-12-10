<!DOCTYPE html>
<html>
<head>
    <style>
        /* General styles for responsive design */
        body {
            margin: 20px;
            padding: 20px;
            font-family: Arial, sans-serif;
            background-color: #f8f9fa;
            color: #000;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        .email-container {
            background-color: #ffffff;
            border: 1px solid #e4e4e4;
            border-radius: 8px;
            overflow: hidden;
        }
        .header {
            background-color: #4CAF50;
            color: #ffffff;
            padding: 20px;
            text-align: center;
            font-size: 24px;
        }

        table, td, th {
            border: 1px solid;
            padding: 5px;
            margin: 5px;
            text-align: center;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer {
            background-color: #f1f1f1;
            color: #777;
            text-align: center;
            padding: 10px;
            font-size: 12px;
            border-radius: 10px;
        }


    </style>
    <title>Pending Fee Notification</title>
</head>
<body>
<table>
    <tr>
        <td>
            <div class="email-container">
                <!-- Header Section -->
                <div class="header">
                    <strong>Pending Fee Notification</strong>
                </div>

                <!-- Content Section -->
                <div class="content" style="padding: 50px;">
                    <p>Dear Student,</p>
                    <p>This is a reminder that your pending fee for the current course is due. Below are the details:</p>

                    <div class="table-container">
                        <table>
                            <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Course Name</th>
                                <th>Fee Date</th>
                                <th>Amount</th>
                                <th>Due Date</th>
                                <th>After Due Amount</th>
                            </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>{{ $fee_schedule->student_id }}</td>
                                    <td>{{ $fee_schedule->student->firstname . ' ' .  $fee_schedule->student->lastname}}</td>
                                    <td>{{ \App\Models\Course::find($fee_schedule->course_id)->name }}</td>
                                    <td>{{ \Carbon\Carbon::parse($fee_schedule->issue_date)->format('d-M-y') }}</td>
                                    <td>{{ number_format($fee_schedule->fee_amount,2) }}</td>
                                    <td>{{ \Carbon\Carbon::parse($fee_schedule->due_date)->format('d-M-y') }}</td>
                                    <td>{{ number_format($fee_schedule->fee_amount_after_due_date,2) }}</td>
                                </tr>

                            </tbody>
                        </table>
                    </div>
                    <br>

                    <p>Please make the payment by {{ \Carbon\Carbon::parse($fee_schedule->due_date)->format('d-M-y') }} to avoid any further penalties. You can pay to our office during business hours.</p>

                    <p>If you have any questions, feel free to contact our support team - 05822-448762</p>

                    <p>Thank you for your attention to this matter.</p>

                    <p>Best Regards,</p>
                    <p>Institute Management System</p>
                </div>

                <!-- Footer Section -->
                <div class="footer">
                    <p>© {{ date('Y') }} MOON CREATIONS. All rights reserved.</p>
                    <p>This is an automated email. Please do not reply.</p>
                </div>
            </div>
        </td>
    </tr>
</table>
</body>
</html>
