<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentMarksRequest;
use App\Http\Requests\UpdateStudentMarksRequest;
use App\Models\Student;
use App\Models\StudentMarks;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class StudentMarksController extends Controller implements HasMiddleware
{

    public static function middleware(): array
    {
        return [

            new Middleware('role_or_permission:student-assessment-access', only: ['courseMarks']),
            new Middleware('role_or_permission:student-assessment-create', only: ['store']),

        ];
    }
    /**
     * Display a listing of the resource.
     */
    public function courseMarks(Student $student)
    {
        $student = Student::with(['fee_schedules'])->findOrFail($student->id);
        return view('students.course-marks', compact('student'));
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
    public function store(Request $request, Student $student)
    {
        $messages = [
            'fee_schedule_id.exists' => 'The selected fee schedule does not exist.',
            'fee_schedule_id.required' => 'The course name field is required.',
            'teacher_id.required' => 'The student name field is required.',
        ];

        $validated = $request->validate([
            'fee_schedule_id' => 'required|exists:fee_schedules,id',
            'teacher_id' => 'required',
            'student_class_start_time' => 'required',
            'student_class_end_time' => 'required',
            'theory' => 'required|numeric|min:0',
            'practical' => 'required|numeric|min:0',
            'viva' => 'required|numeric|min:0',
            'assignment' => 'required|numeric|min:0',
            'attendance' => 'required|numeric|min:0',
            'others' => 'nullable|numeric|min:0',
        ], $messages);


        // Corrected file storage logic for each file type
        if ($request->hasFile('attachment')) {
            $profilePic = $request->file('attachment')->store('students_assessment_attachments', 'public');
            $request->merge(['attachment_path' => $profilePic]);
        }

        $data = [
            'student_id' => $student->id,
            'user_id' => auth()->id(), // Corrected from auth()->id to auth()->id()
            'fee_schedule_id' => $request->fee_schedule_id,
            'teacher_id' => $request->teacher_id,
            'student_class_start_time' => $request->student_class_start_time,
            'student_class_end_time' => $request->student_class_end_time,
            'theory' => $request->theory,
            'practical' => $request->practical,
            'viva' => $request->viva,
            'assignment' => $request->assignment,
            'attendance' => $request->attendance,
            'others' => $request->others,
            'attachment_path' => $request->attachment_path,
            'obtain_marks' => ($request->theory + $request->practical + $request->viva + $request->assignment + $request->attendance + $request->others),
            'test_taken_by_id' => auth()->id(), // Corrected from auth()->id to auth()->id()
        ];

        DB::beginTransaction();

        try {
            StudentMarks::create($data);
            DB::commit();
            // Success response
            session()->flash('success', 'Student record for marks created successfully.');
            return to_route('admission.course-marks', $student->id);
        } catch (\Exception $e) {
            DB::rollBack();
            // Error response
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
            return back()->withInput();
        }

    }

    /**
     * Display the specified resource.
     */
    public function show(StudentMarks $studentMarks)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(StudentMarks $studentMarks)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateStudentMarksRequest $request, StudentMarks $studentMarks)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(StudentMarks $studentMarks)
    {
        //
    }
}
