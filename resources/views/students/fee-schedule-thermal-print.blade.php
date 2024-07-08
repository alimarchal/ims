<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <link rel="stylesheet" href="style.css">
    <title>Receipt example</title>
    <style>
        * {
            font-size: 10px;
            margin: 3px;
            font-family: 'Tahoma';
        }

        .centered {
            font-weight: bold;
            text-align: center;
        }

        table, td, th {
            border: 1px solid black;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        @page {
            margin: 3px;
            size: 80mm auto;  /* width height (auto means no fixed height) */
            .hidden-print,
            .hidden-print * {
                display: none !important;
            }
        }

        /* Styles for screen */
        .hidden-print {
            display: block;
        }

        /* Styles for print */
        @media print {
            .hidden-print {
                display: none !important;
            }

            .break-after {
                page-break-after: always; /* Old syntax */
                break-after: page; /* New syntax */
            }
        }

        body {
            margin: 3px;
        }

    </style>
</head>
<body>


<div class="ticket">
    <p class="centered">
        <br> {{ $student->branch->name }}
        <br>
        {{ $student->branch->address }}
        <br>{{ $student->branch->city }}, {{ $student->branch->country }}
        - {{ \App\Models\Branch::find($feeSchedule->branch_id)->branch_custom_code }}
        <br>Telephone Office: {{ $student->branch->telephone }}
    </p>

    <p>
        Challan / Receipt #: {{ $feeSchedule->id }}
        <br>Issue Date #: {{ \Carbon\Carbon::parse($feeSchedule->issue_date)->format('d-M-Y H:i:s') }}
        <br>
        {{ $student->gender == 'Male' ? 'Mr.' : 'Ms.' }} {{ $student->firstname . ' ' . $student->lastname }}<br>
        Course: {{ $feeSchedule->course->name }}<br>
        Fee Amount: Rs.{{ number_format($feeSchedule->fee_amount, 2) }}<br>
         Due Date: {{ \Carbon\Carbon::parse($feeSchedule->due_date)->format('d-m-Y') }}<br>
         Fee After Due Date: Rs.{{ number_format($feeSchedule->fee_amount_after_due_date, 2) }}
    </p>

    <p class="centered" style="font-size: 16px;text-transform: uppercase;">
        {{ $feeSchedule->status }}
    </p>

    <p class="centered">
        This is computer generated receipt and does not need signature or stamp.
    </p>
    <p>
    @if($feeSchedule->status == "Paid")
        <p >
            <span class="text-left"> Payment Date: {{ \Carbon\Carbon::parse($feeSchedule->payment_date)->format('d-M-Y H:i:s') }}</span><br>
            <span class="text-left"> Amount: Rs.{{ number_format($feeSchedule->payment_amount,2) }}</span><br>
            <span class="text-left capitalize"> In Words: {{ Number::spell($feeSchedule->payment_amount) }} only</span><br>
            <span class="text-left capitalize"> Fee Received By: {{ \App\Models\User::find($feeSchedule->fee_collected_by_id)->name }}</span><br>
            <span class="text-left capitalize"> Comments: {{ $feeSchedule->comments }}</span><br>
            {{--                                                                            <span class="text-left capitalize"> <img src="{{ url('icons-images/paidstamp.png') }}" class="w-32" alt=""></span>--}}
        </p>

        <p class="centered">
            This is computer generated receipt and does not need signature or stamp.
        </p>
        <p style="margin-left: 30%; margin-top: 5px;">
            @php $qrcode_data = "Payment Date: " . \Carbon\Carbon::parse($feeSchedule->payment_date)->format('d-M-Y H:i:s') . "\n" . "Amount: Rs." . number_format($feeSchedule->payment_amount,2) . "\nReceipt No: " . $feeSchedule->id ; @endphp
            {!! DNS2D::getBarcodeSVG($qrcode_data, 'QRCODE',3,3) !!}
            @endif
        </p>

</div>

<button id="btnPrint" class="hidden-print" onclick="window.print()">Print</button>
<div class="break-after"></div>
<script>
    window.onload = function() {
        window.print();
        // Add event listener for the afterprint event
        window.onafterprint = function() {
            // Close the window after printing
            window.close();
        }
    }
</script>
</body>
</html>