<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIssuedCertificateRequest;
use App\Http\Requests\UpdateIssuedCertificateRequest;
use App\Models\IssuedCertificate;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PhpParser\Node\Scalar\String_;
use Validator;

class IssuedCertificateController extends Controller
{
    public function make_certificate(Request $request, Student $student)
    {
        $messages = [
            'branch_id.exists' => 'The selected branch does not exist.',
            'certificate_name.required' => 'The certificate name field is required.',
            'status.in' => 'The status must be either "Issue Certificate" or "Only View".',
            'course_id.array' => 'The course ID must be an array.',
            'course_id.min' => 'The course taken must have at least 3 elements.',
            'course_id.max' => 'The course ID must have at most 12 elements.',
        ];

        $validated = $request->validate([
            'branch_id' => 'exists:branches,id',
            'certificate_name' => 'required',
            'status' => 'in:Issue Certificate,Only View',
            'course_id' => 'array|min:1|max:12',
        ], $messages);


        if ($request->certificate_name === "03 Months Computer Applications" && count($request->course_id) === 3) {
            $course_id = json_encode($request->course_id);

            $certificate = IssuedCertificate::create([
                'user_id' => Auth::user()->id,
                'branch_id' => $request->branch_id,
                'student_id' => $student->id,
                'date_of_issue' => now()->format('Y-m-d'),
                'cell_no' => $student->mobile_no,
                'course_id' => $course_id,
                'certificate_name' => $request->certificate_name,
                'certificate_status' => $request->certificate_status,
                'certificate_path' => "03 Months Computer Applications.jpeg",

                'firstname' => $student->firstname,
                'lastname' => $student->lastname,
                'gender' => $student->gender,
                'guardian_is' => $student->guardian_is,
                'guardian_name' => $student->guardian_name,
                'profile_picture' => $student->profile_picture,
                'comments' => $request->comments,
                'status' => 'Active',
            ]);

            $certificate->registration_no = $student->id . "/MCSIT/SB/" .$certificate->id;
            $certificate->save();

            session()->flash('success', '03 Months Computer Applications has been issued');
            return to_route('student.issued_certificate', $student->id);

        }
        elseif ($request->certificate_name === "06 Months Computer Diploma Courses" && count($request->course_id) === 6) {
            $course_id = json_encode($request->course_id);

            $certificate = IssuedCertificate::create([
                'user_id' => Auth::user()->id,
                'branch_id' => $request->branch_id,
                'student_id' => $student->id,
                'date_of_issue' => now()->format('Y-m-d'),
                'cell_no' => $student->mobile_no,
                'course_id' => $course_id,
                'certificate_name' => $request->certificate_name,
                'certificate_status' => $request->certificate_status,
                'certificate_path' => "06 Months Computer Diploma Courses.jpeg",

                'firstname' => $student->firstname,
                'lastname' => $student->lastname,
                'gender' => $student->gender,
                'guardian_is' => $student->guardian_is,
                'guardian_name' => $student->guardian_name,
                'profile_picture' => $student->profile_picture,
                'comments' => $request->comments,
                'status' => 'Active',
            ]);

            $certificate->registration_no = $student->id . "/MCSIT/SB/" .$certificate->id;
            $certificate->save();

            session()->flash('success', '06 Months Computer Diploma Courses has been issued');
            return to_route('student.issued_certificate', $student->id);

        }
        elseif ($request->certificate_name === "01 Year Computer Diploma Courses" && count($request->course_id) === 12) {
            $course_id = json_encode($request->course_id);

            $certificate = IssuedCertificate::create([
                'user_id' => Auth::user()->id,
                'branch_id' => $request->branch_id,
                'student_id' => $student->id,
                'date_of_issue' => now()->format('Y-m-d'),
                'cell_no' => $student->mobile_no,
                'course_id' => $course_id,
                'certificate_name' => $request->certificate_name,
                'certificate_status' => $request->certificate_status,
                'certificate_path' => "01 Year Computer Diploma Courses.jpeg",

                'firstname' => $student->firstname,
                'lastname' => $student->lastname,
                'gender' => $student->gender,
                'guardian_is' => $student->guardian_is,
                'guardian_name' => $student->guardian_name,
                'profile_picture' => $student->profile_picture,
                'comments' => $request->comments,
                'status' => 'Active',
            ]);

            $certificate->registration_no = $student->id . "/MCSIT/SB/" .$certificate->id;
            $certificate->save();

            session()->flash('success', '01 Year Computer Diploma Courses has been issued');
            return to_route('student.issued_certificate', $student->id);

        }
        elseif ($request->certificate_name === "03 Months Spoken English Language Course" && count($request->course_id) === 1) {
            $course_id = json_encode($request->course_id);

            $certificate = IssuedCertificate::create([
                'user_id' => Auth::user()->id,
                'branch_id' => $request->branch_id,
                'student_id' => $student->id,
                'date_of_issue' => now()->format('Y-m-d'),
                'cell_no' => $student->mobile_no,
                'course_id' => $course_id,
                'certificate_name' => $request->certificate_name,
                'certificate_status' => $request->certificate_status,
                'certificate_path' => "03 Months Spoken English Language Course.jpg",

                'firstname' => $student->firstname,
                'lastname' => $student->lastname,
                'gender' => $student->gender,
                'guardian_is' => $student->guardian_is,
                'guardian_name' => $student->guardian_name,
                'profile_picture' => $student->profile_picture,
                'comments' => $request->comments,
                'status' => 'Active',
            ]);

            $certificate->registration_no = $student->id . "/MCSIT/SB/" .$certificate->id;
            $certificate->save();

            session()->flash('success', '01 Year Computer Diploma Courses has been issued');
            return to_route('student.issued_certificate', $student->id);

        }
        else {
            session()->flash('error', '03 Months Computer Applications must have at least 3 courses..');
            return to_route('student.issue_certificate', $student->id);
        }

    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreIssuedCertificateRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(IssuedCertificate $issuedCertificate)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(IssuedCertificate $issuedCertificate)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateIssuedCertificateRequest $request, IssuedCertificate $issuedCertificate)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(IssuedCertificate $issuedCertificate)
    {
        //
    }
}
