<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\AppliedForCertificate;
use App\Models\Course;
use App\Models\FeeSchedule;
use App\Models\InstituteClassTime;
use App\Models\IssuedCertificate;
use App\Models\SessionYear;
use App\Models\Status;
use App\Models\Student;
use App\Models\StudentBalance;
use App\Models\StudentSessionHistory;
use App\Models\StudentStatusHistory;
use App\Models\TeacherStudent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Illuminate\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;  // Add this import



class StudentController extends Controller implements HasMiddleware
{

    /**
     * Display a listing of the resource.
     */



    public static function middleware(): array
    {
        return [

            new Middleware('role_or_permission:student-new-admission', only: ['create']),
            new Middleware('role_or_permission:student-profile-access', only: ['index']),
            new Middleware('role_or_permission:student-profile-update', only: ['update']),
            new Middleware('role_or_permission:student-planner-access', only: ['generateSchedule']),
            new Middleware('role_or_permission:student-make-certificate-access', only: ['issue_certificate']),
            new Middleware('role_or_permission:student-issued-certificate-access', only: ['issued_certificate']),
            new Middleware('role_or_permission:student-log-access', only: ['logs']),
            new Middleware('role_or_permission:student-profile-print-access', only: ['print']),

        ];
    }

    public function index()
    {
        $user = auth()->user();

        $query = QueryBuilder::for(Student::class)
            ->allowedIncludes([
                'branch',
                'latestStatus',
                'latestStatus.status',
                'sessionYear.session',
                'applied_for_certificates.certificate_category_id',
                'adt',
                'blood_group',
                'cfs',
                'schedules',
                'fee_schedules',
                'student_balance',
                'exam_marks',
                'notes',
                'issued_certificates',
                'certificateIssued',
            ])
            ->allowedFilters([

                AllowedFilter::callback('teacher_id', function (Builder $query, $value) {
                    $query->whereHas('fee_schedules', function ($q) use ($value) {
                        $q->where('teacher_id', $value);
                    });
                }),
                AllowedFilter::callback('course_start_time', function (Builder $query, $value) {
                    $query->whereHas('fee_schedules', function ($q) use ($value) {
                        $q->where('course_start_time', $value);
                    });
                }),
                AllowedFilter::callback('course_end_time', function (Builder $query, $value) {
                    $query->whereHas('fee_schedules', function ($q) use ($value) {
                        $q->where('course_end_time', $value);
                    });
                }),
                AllowedFilter::callback('course_start_date', function (Builder $query, $value) {
                    $query->whereHas('fee_schedules', function ($q) use ($value) {
                        $q->whereBetween('course_start_date', [$value, Carbon::parse($value)->endOfMonth()->format('Y-m-d')]);
                    });
                }),
                AllowedFilter::callback('course_end_date', function (Builder $query, $value) {
//                    $query->whereHas('fee_schedules', function ($q) use ($value) {
//                        $q->where('course_end_date', '<=', $value);
//                    });
                }),


                AllowedFilter::exact('id'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('blood_group_id'),
                AllowedFilter::exact('gender'),
                AllowedFilter::exact('district'),
                AllowedFilter::scope('age_between', 'ageBetween'),
                AllowedFilter::exact('cnic'),
                AllowedFilter::exact('qualification'),
                AllowedFilter::exact('mobile_no'),
                AllowedFilter::exact('guardian_emergency_contact'),
                AllowedFilter::exact('mobile_number_for_sms_alert'),
                AllowedFilter::exact('certification_required'),
                AllowedFilter::exact('admission_type'),
                AllowedFilter::exact('computer_knowledge'),
                AllowedFilter::exact('phone_network_id'),
                AllowedFilter::exact('session_year_id'),

                AllowedFilter::scope('age_between', 'ageBetween'),
                AllowedFilter::exact('admission_date'),
                AllowedFilter::partial('admission_no'),
                AllowedFilter::partial('roll_no'),
                AllowedFilter::partial('firstname'),
                AllowedFilter::partial('lastname'),
                AllowedFilter::partial('father_name'),
                AllowedFilter::partial('email'),
//                AllowedFilter::exact('bloodGroup.id'),
                AllowedFilter::exact('latestStatus.status_id'),
                AllowedFilter::exact('applied_for_certificates.certificate_category_id'),
                AllowedFilter::scope('certificateIssued'),
                AllowedFilter::scope('starts_between'),
                'section.id',
                'category.id',
                'dob', 'religion', 'cast', 'house', 'height', 'weight', 'measure_date', 'fees_discount',
            ])
            ->orderByDesc('id')
            ->with([
                'branch',
                'latestStatus',
                'latestStatus.status',
                'sessionYear.session',
                'applied_for_certificates.certificate',
                'adt',
                'blood_group',
                'cfs',
                'schedules',
                'fee_schedules',
                'student_balance',
                'exam_marks',
                'notes',
                'issued_certificates',
            ]);

        // Check if the user is a teacher
        if ($user->hasRole('teacher')) {
            // Filter students based on the teacher's ID
            $query->whereHas('fee_schedules', function ($q) use ($user) {
                $q->where('teacher_id', $user->id);
            });
        }
        // For SuperAdmin or admin, no additional filtering is needed
        $students = $query->paginate(15)->withQueryString();

        return view('students.index', compact('students'));
    }

    public function print(Student $student)
    {
        // Fetching IDs of applied certificates
        $student_applied_for_ids = $student->applied_for_certificates()->pluck('certificate_category_id')->toArray();

        // Eager load the sessionYear relationship if not already loaded.
        // This assumes you have a 'sessionYear' relationship defined in your Student model.
        if (!$student->relationLoaded('sessionYear')) {
            $student->load('sessionYear.session');
        }

        $sessionYear = null;
        if ($student->sessionYear && $student->sessionYear->session) {
            $startYear = Carbon::parse($student->sessionYear->session->start_year)->year;
            $endYear = Carbon::parse($student->sessionYear->session->end_year)->year;
            $sessionYear = "{$startYear}-{$endYear}";
        }


        $dateOfBirth = $student->dob; // Example date of birth
        $age = $this->calculateAgeInYearsMonthsDays($dateOfBirth);

        return view('students.print', compact('student', 'sessionYear', 'age', 'student_applied_for_ids'));
    }


    public function calculateAgeInYearsMonthsDays($dateOfBirth)
    {
        $dob = Carbon::parse($dateOfBirth);
        $now = Carbon::now();
        $years = $now->diffInYears($dob);
        $months = $now->copy()->subYears($years)->diffInMonths($dob);
        $days = $now->copy()->subYears($years)->subMonths($months)->diffInDays($dob);

//        return "{$years} years, {$months} months, {$days} days";
        return "{$years} years";
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $teachers = User::role('teacher')->get();
        return view('students.create', compact('teachers'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreStudentRequest $request)
    {
        DB::beginTransaction();
        try {
            $user = Auth::user();
            $currentSessionYearId = $this->getCurrentSessionYear();
            $studentData = $this->prepareStudentData($request, $user, $currentSessionYearId);
            $admission = Student::create($studentData);
            $currentStatusId = 2;
            $this->createAppliedForCertificates($admission, $request->applied_for, $user);
            $this->createStudentSessionHistory($admission, $user, $currentSessionYearId);
            $this->createStudentStatusHistory($admission, $user, $currentSessionYearId, $currentStatusId);
            DB::commit();
            Log::info('Student record created successfully', ['student_id' => $admission->id]);
            session()->flash('success', 'Student record created successfully.');
            return to_route('admission.generate-schedule', $admission->id);
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error creating student record: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            session()->flash('error', 'An error occurred while creating the student record.');
            return back()->withInput();
        }
    }


    private function getCurrentSessionYear()
    {
        $latestSessionYear = SessionYear::where('status', 1)
            ->orderBy('end_year', 'desc')
            ->first();

        $currentSessionYearId = null;
        if ($latestSessionYear) {
            $currentSessionYearId = $latestSessionYear->id;
        } else {
            // Handle the case where no active session year is found
            Log::warning('No active session year found.');
            // Optionally, you could throw an exception here if a session year is required
            // throw new \Exception('No active session year available.');
        }
        return $currentSessionYearId;
    }

    private function prepareStudentData(StoreStudentRequest $request, $user, $sessionYearId)
    {
        $data = $request->validated();
        $data = $request->all();
        $data['user_id'] = $user->id;
        $data['session_year_id'] = $sessionYearId;

        $fileFields = ['profile_pic' => 'profile_picture', 'cnic_front' => 'cnic_front_picture', 'cnic_back' => 'cnic_back_picture'];
        foreach ($fileFields as $requestField => $dbField) {
            if ($request->hasFile($requestField)) {
                $data[$dbField] = $this->storeFile($request->file($requestField), $requestField);
            }
        }

        return $data;
    }

    private function storeFile($file, $type)
    {
        $directory = $type === 'profile_pic' ? 'students_profile_pictures' : 'cnic_pictures';
        return $file->store($directory, 'public');
    }


    private function createAppliedForCertificates($student, $categories, $user)
    {
        foreach ($categories as $categoryId) {
            AppliedForCertificate::create([
                'user_id' => $user->id,
                'student_id' => $student->id,
                'certificate_category_id' => $categoryId,
                'created_by_id' => $user->id,
            ]);
        }
    }


    private function createStudentSessionHistory($student, $user, $sessionYearId)
    {
        StudentSessionHistory::create([
            'user_id' => $user->id,
            'student_id' => $student->id,
            'session_year_id' => $sessionYearId,
            'created_by_id' => $user->id,
        ]);
    }

    private function createStudentStatusHistory($student, $user, $sessionYearId, $currentStatusId)
    {
        $status = Status::findOrFail($currentStatusId);
        StudentStatusHistory::create([
            'user_id' => $user->id,
            'student_id' => $student->id,
            'session_year_id' => $sessionYearId,
            'status_id' => $status->id,
            'created_by_id' => $user->id,
        ]);
    }


    /**
     * Display the specified resource.
     */
    public function show(Student $student)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Student $student)
    {
        // Fetching IDs of applied certificates
        $student_applied_for_ids = $student->applied_for_certificates()->pluck('certificate_category_id')->toArray();

        // Pass these IDs, along with other necessary data, to the view
        return view('students.edit', compact('student', 'student_applied_for_ids'));
    }

    public function generateSchedule(Student $student)
    {
        return view('students.schedule', compact('student'));
    }


    public function submitSchedule(Student $student)
    {
        // Check for an empty schedule upfront to reduce nesting and improve readability
        if ($student->schedules->isEmpty()) {
            session()->flash('error', 'You cannot submit empty schedule.');
            return to_route('admission.generate-schedule', $student->id);
        }


        $total_fee_amount = $student->schedules->sum('fee_amount');
        $is_it_cp_ft_rg = null;
        DB::beginTransaction();
        try {
            // Use the Eloquent collection's each method to iterate over schedules
            // and create FeeSchedules without converting to an array first
            $student->schedules->each(function ($schedule) {
                FeeSchedule::create($schedule->only([
                    'user_id',
                    'session_year_id',
                    'branch_id',
                    'student_id',
                    'institute_class_id',
                    'institute_class_time_id',
                    'course_id',
                    'certificate_category_id',
                    'course_start_date',
                    'course_end_date',
                    'course_start_time',
                    'course_end_time',
                    'issue_date',
                    'class_joining_date',
                    'due_date',
                    'fine_discount_category_id',
                    'is_discounted',
                    'discount_type',
                    'discounted_number',
                    'fee_amount',
                    'fee_amount_after_due_date',
                    'status',
                    'generated_user_id',
                    'teacher_id',
                    'course_selection',
                    'is_return_voucher',
                    'is_course_completed',
                    'status',
                ]));
            });

            $uniqueTeacherIds = $student->schedules->pluck('teacher_id')->unique();
            $uniqueClassTimeIds = $student->schedules->pluck('institute_class_time_id')->unique();
            $is_it_cp_ft_rg = $student->schedules->pluck('course_selection')->unique();
            $teacher_student_ids = [];
            // Delete the schedules after successfully creating FeeSchedules
            $student->schedules()->delete();


            // Check if the collection has exactly one item
            if ($is_it_cp_ft_rg->count() == 1) {
                // Get the first item in the collection
                $programType = $is_it_cp_ft_rg->first();

                // Ensure the item is not empty
                if (!empty($programType)) {
                    // Determine the number of times to assign teachers based on the program type
                    $iterations = match ($programType) {
                        'Regular' => 1,
                        'Fast Track' => 2,
                        'Crash Program' => 4,
                        default => 0,
                    };


                    $uid = [];
                    $i = 1;
                    foreach ($uniqueClassTimeIds as $uctid) {
                        $uid[$i] = $uctid;
                        $i++;
                    }
                    // Loop through each unique teacher ID and create the necessary entries in the TeacherStudent table
                    for ($i = 1; $i <= $iterations; $i++) {
                        foreach ($uniqueTeacherIds as $uniqueTeacherId) {
                            $teacher_student = TeacherStudent::create([
                                'student_id' => $student->id,
                                'teacher_id' => $uniqueTeacherId,
                                'branch_id' => $student->branch_id,
                                'course_selection' => $programType,
                                'institute_class_time_id' => $uid[$i],
                                'class_start_time' => Carbon::parse(InstituteClassTime::find($uid[$i])->start_time)->format('H:i:s'),
                                'class_end_time' => Carbon::parse(InstituteClassTime::find($uid[$i])->end_time)->format('H:i:s'),
                            ]);
                            $teacher_student_ids[$teacher_student->id] = 0;
                        }
                    }
                }
            }

            DB::commit(); // Commit the transaction only if all operations succeed

            // Optionally, add a success message
            session()->flash('success', 'Schedule submitted successfully.');

            // Redirect to a relevant route upon success
            return to_route('admission.fee-schedule', $student->id);
        } catch (\Exception $e) {
            DB::rollback(); // Rollback the transaction in case of an error

            // Handle error with user feedback
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
            return back()->withInput();
        }
    }


    /**
     * Update the specified resource in storage.
     */
    public function update(StoreStudentRequest $request, Student $student)
    {
        DB::beginTransaction();
        try {
            $user = Auth::user();
            $currentSessionYearId = $request->session_year_id;
            $currentStatusId = $request->status_id;
            // Update student's information except for file fields initially
            $student->update($request->except(['profile_pic', 'cnic_front', 'cnic_back']));

            $this->uploadProfileCnic($student, $request);
            $student->save();
            // First, remove old records
            $student->applied_for_certificates()->delete();
            // Then, add new ones
            $this->createAppliedForCertificates($student, $request->applied_for, $user);
            $this->createStudentSessionHistory($student, $user, $currentSessionYearId);
            $this->createStudentStatusHistory($student, $user, $currentSessionYearId, $currentStatusId);
            DB::commit();
            session()->flash('success', 'Student record updated successfully.');
            return to_route('admission.edit', $student->id);
        } catch (\Exception $e) {
            DB::rollback();
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
            return back()->withInput();
        }
    }


    private function uploadProfileCnic($student, $request){
        // Handle profile picture
        if ($request->hasFile('profile_pic')) {
            // Delete old profile picture if exists
            if ($student->profile_picture) {
                Storage::disk('public')->delete($student->profile_picture);
            }
            $profilePic = $request->file('profile_pic')->store('students_profile_pictures', 'public');
            $student->profile_picture = $profilePic;
        }

        // Handle CNIC front picture
        if ($request->hasFile('cnic_front')) {
            // Delete old CNIC front picture if exists
            if ($student->cnic_front_picture) {
                Storage::disk('public')->delete($student->cnic_front_picture);
            }
            $cnicFrontPic = $request->file('cnic_front')->store('cnic_front_pictures', 'public');
            $student->cnic_front_picture = $cnicFrontPic;
        }

        // Handle CNIC back picture
        if ($request->hasFile('cnic_back')) {
            // Delete old CNIC back picture if exists
            if ($student->cnic_back_picture) {
                Storage::disk('public')->delete($student->cnic_back_picture);
            }
            $cnicBackPic = $request->file('cnic_back')->store('cnic_back_pictures', 'public');
            $student->cnic_back_picture = $cnicBackPic;
        }
    }

    public function issue_certificate(Request $request, Student $student)
    {
        return view('students.issue-certificate', compact('student'));
    }

    public function issued_certificate(Request $request, Student $student)
    {
        return view('students.issued-certificates', compact('student'));
    }


    /**
     * Remove the specified resource from storage.
     */
    public function certificate_show_three_month_cp(Request $request, Student $student)
    {
        $certificate_id = decrypt($request->cid);
        $certificate = IssuedCertificate::find($certificate_id);
        $course_id = json_decode($certificate->course_id);
        $courses = Course::whereIn('id', $course_id)->get();
        return view('certificates.three_months_computer_applications', compact('student', 'certificate', 'courses'));
    }

    public function six_cp_diploma(Request $request, Student $student)
    {
        $certificate_id = decrypt($request->cid);
        $certificate = IssuedCertificate::find($certificate_id);
        $course_id = json_decode($certificate->course_id);
        $courses = Course::whereIn('id', $course_id)->get();
        return view('certificates.six_month_computer_diploma', compact('student', 'certificate', 'courses'));
    }

    public function one_year_cp_diploma(Request $request, Student $student)
    {
        $certificate_id = decrypt($request->cid);
        $certificate = IssuedCertificate::find($certificate_id);
        $course_id = json_decode($certificate->course_id);
        $courses = Course::whereIn('id', $course_id)->get();
        return view('certificates.one_year_computer_diploma', compact('student', 'certificate', 'courses'));
    }


    public function three_month_english_certificate(Request $request, Student $student)
    {
        $certificate_id = decrypt($request->cid);
        $certificate = IssuedCertificate::find($certificate_id);
        $course_id = json_decode($certificate->course_id);
        $courses = Course::whereIn('id', $course_id)->get();
        return view('certificates.three_month_english_certificate', compact('student', 'certificate', 'courses'));
    }


    public function logs(Request $request, Student $student)
    {
        $applied_for_certificate_history = AppliedForCertificate::where('student_id', $student->id)->withTrashed()->get();
        $student_status_history = StudentStatusHistory::where('student_id', $student->id)->get();
        $student_session_history = StudentSessionHistory::where('student_id', $student->id)->get();
        $student_deleted_fee_schedule = FeeSchedule::where('student_id', $student->id)->whereNotNull('deleted_at')->get();

        return view('students.logs', compact('student', 'applied_for_certificate_history', 'student_status_history', 'student_session_history', 'student_deleted_fee_schedule'));
    }


    public function audits(Request $request, Student $student)
    {
//        $applied_for_certificate_history = AppliedForCertificate::where('student_id', $student->id)->withTrashed()->get();
//        $student_status_history = StudentStatusHistory::where('student_id', $student->id)->get();
//        $student_session_history = StudentSessionHistory::where('student_id', $student->id)->get();
//        $student_deleted_fee_schedule = FeeSchedule::where('student_id', $student->id)->whereNotNull('deleted_at')->get();
//
//        return view('students.logs', compact('student','applied_for_certificate_history','student_status_history','student_session_history','student_deleted_fee_schedule'));
    }


    public function settings(Request $request, Student $student)
    {
        $get_teachers_students = TeacherStudent::where('student_id', $student->id)->get();
        return view('students.settings', compact('student', 'get_teachers_students'));
    }


    public function settings_store(Request $request, Student $student)
    {
        // Retrieve the validated input data...
        $validated = $request->validate([
            'teacher_id' => 'required',
            'branch_id' => 'required',
            'course_selection' => 'required',
            'institute_class_time_id' => 'required',
        ]);


        DB::beginTransaction();
        try {

            $class_start_time = Carbon::parse(InstituteClassTime::find($request->institute_class_time_id)->start_time)->format('H:i:s');
            $class_end_time = Carbon::parse(InstituteClassTime::find($request->institute_class_time_id_two)->start_time)->format('H:i:s');
            $is_discounted = 0;
            if ($request->discount_type == "FLAT" || $request->discount_type == "PERCENTAGE") {
                $is_discounted = 1;
            }

            $ts = TeacherStudent::create([
                'teacher_id' => $request->teacher_id,
                'student_id' => $student->id,
                'branch_id' => $request->branch_id,
                'is_discounted' => $is_discounted,
                'discount_type' => $request->discount_type,
                'discounted_number' => $request->discounted_number,
                'course_selection' => $request->course_selection,
                'institute_class_time_id' => $request->institute_class_time_id,
                'class_start_time' => $class_start_time,
                'class_end_time' => $class_end_time,
            ]);
            DB::commit(); // Commit the transaction only if all operations succeed

            // Optionally, add a success message
            session()->flash('success', 'Settings submitted successfully.');

            // Redirect to a relevant route upon success
            return to_route('student.settings', $student->id);
        } catch (\Exception $e) {
            DB::rollback(); // Rollback the transaction in case of an error

            // Handle error with user feedback
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
            return back()->withInput();
        }
    }


    public function settings_destroy(Student $student, TeacherStudent $teacherStudent)
    {
        // Detach the teacher-student relationship using the pivot id
        $student->teachers()->detach($teacherStudent->id);

        // Delete the specific pivot record if necessary
        $teacherStudent->delete();

        // Redirect back with a success message
        return redirect()->route('student.settings', $student->id)->with('success', 'Teacher Student setting item deleted successfully.');
    }


}
