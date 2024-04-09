<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Certificate</title>
    <style>
        @font-face {
            font-family: nameFont;
            src: url('{{ url('certificate_blank/certificate_font.ttf') }}');
        }
        @page {
            size: A4 landscape;
            margin: 0;
        }
        body, html {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
        }
        .certificate-container {
            position: relative;
            width: 297mm;
            height: 210mm;
            page-break-after: always;
        }
        .certificate-container img {
            width: 100%;
            height: 100%;
            display: block;
        }
        .student-name {
            /*border: 1px solid black;*/
            font-family: nameFont!important;
            text-decoration: underline;
            position: absolute;
            top: 457px; /* Adjust this value to position the name correctly */
            left: 53%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 22px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            font-weight: bold;
            white-space: nowrap;
        }

        .student-profile-picture {
            border: 1px solid darkgray;
            position: absolute;
            top: 385px; /* Adjust this value to position the name correctly */
            left: 85%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 28px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            font-weight: bold;
            white-space: nowrap;
        }



        .student-registration {
            /*border: 1px solid black;*/
            font-family: Tahoma;
            position: absolute;
            top: 340px; /* Adjust this value to position the name correctly */
            left: 11.5%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 12px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            font-weight: bold;
            white-space: nowrap;
        }



        .student-registration-qr-code {
            /*border: 1px solid black;*/
            position: absolute;
            top: 495px; /* Adjust this value to position the name correctly */
            left: 86.5%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            color: #000; /* Change the text color as needed */
            white-space: nowrap;
        }


        .student-courses {
            /*border: 1px solid black;*/
            font-family: "Times New Roman";
            position: absolute;
            top: 655px; /* Adjust this value to position the name correctly */
            left: 15%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 18px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            white-space: nowrap;
        }


        .student-courses-two {
            /*border: 1px solid black;*/
            font-family: "Times New Roman";
            position: absolute;
            top: 655px; /* Adjust this value to position the name correctly */
            left: 30%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 18px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            white-space: nowrap;
        }



        .student-courses-three {
            /*border: 1px solid black;*/
            font-family: "Times New Roman";
            position: absolute;
            top: 655px; /* Adjust this value to position the name correctly */
            left: 45%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 18px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            white-space: nowrap;
        }


        .student-courses-four {
            /*border: 1px solid black;*/
            font-family: "Times New Roman";
            position: absolute;
            top: 655px; /* Adjust this value to position the name correctly */
            left: 60%;
            margin-left: 20px;
            transform: translate(-50%, -50%);
            font-size: 18px; /* Adjust the size as needed */
            color: #000; /* Change the text color as needed */
            white-space: nowrap;
        }



        @media print {

            body, html {
                width: 297mm;
                height: 210mm;
            }
            .certificate-container {
                border: none;
                page-break-after: always;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
<div class="certificate-container">
    <img src="{{url('certificate_blank/' . $certificate->certificate_path)}}" alt="Certificate">

    <div class="student-registration" >
        Regd No. 376/MCSIT/SB/1457<br>
        Date of Issue: 15/03/2024<br>
        Cell No. 0311-0890391
    </div>


    <div class="student-registration-qr-code"  style="width: 1in; height: 1in;  margin: auto">
        @php
            $qr_code_data = 'Branch Code: ' . "Developed By: SeeChange Innovative". "\n" . "03008169924";
        @endphp
        {!! DNS2D::getBarcodeSVG($qr_code_data, 'QRCODE',3,3) !!}
    </div>

    <div class="student-name" >
        {{ $student->gender == 'Male' ? 'Mr.' : 'Ms.' }} {{ $student->firstname . ' ' . $student->lastname }}
        {{ $student->guardian_is }} {{ $student->guardian_name }}
    </div>


    <div class="student-profile-picture" >
        @if ($student->profile_picture)
            <img src="{{ Storage::url($student->profile_picture) }}" alt="Certificate Picture" style="width: 1in; height: 1in;  margin: auto">
        @endif
    </div>


    <div class="student-courses">
        @foreach($courses as $course)
            @if($loop->iteration <= 2)
                <span>* {{ $course->name }}</span><br>
            @elseif($loop->iteration == 3)
                <span>* {{ $course->name }}</span>
            @endif
        @endforeach
    </div>

    <div class="student-courses-two">
        @foreach($courses as $course)
            @if($loop->iteration > 3 && $loop->iteration <= 5)
                <span>* {{ $course->name }}</span><br>
            @elseif($loop->iteration == 6)
                <span>* {{ $course->name }}</span>
            @endif
        @endforeach
    </div>




    <div class="student-courses-three" >
        @foreach($courses as $course)
            @if($loop->iteration > 6 && $loop->iteration <= 8)
                <span>* {{ $course->name }}</span><br>
            @elseif($loop->iteration == 9)
                <span>* {{ $course->name }}</span>
            @endif
        @endforeach
    </div>


    <div class="student-courses-four" >
        @foreach($courses as $course)
            @if($loop->iteration > 9 && $loop->iteration <= 11)
                <span>* {{ $course->name }}</span><br>
            @elseif($loop->iteration == 12)
                <span>* {{ $course->name }}</span>
            @endif
        @endforeach
    </div>
</div>
</body>
</html>