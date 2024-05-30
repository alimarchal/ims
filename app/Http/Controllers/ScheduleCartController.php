<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreScheduleCartRequest;
use App\Http\Requests\UpdateScheduleCartRequest;
use App\Models\CertificateCategory;
use App\Models\Course;
use App\Models\FineDiscountCategory;
use App\Models\ScheduleCart;
use App\Models\Student;
use App\Models\StudentBalance;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ScheduleCartController extends Controller
{
    public function generateScheduleCart(Request $request, Student $student)
    {
        $messages = [
            'session_year_id.required' => 'The session year field is required.',
            'teacher_id.required' => 'The teacher name field is required.',
            'session_year_id.exists' => 'The selected session year is invalid.',
            'course_selection.required' => 'The course selection field is required.',
            'fine_discount_category_id.required' => 'The discount category field is required.',
            'fine_discount_category_id.exists' => 'The selected discount category is invalid.',
            'discounted_number.required' => 'The discount field is required.',
            'discounted_number.numeric' => 'The discount must be a number.',
            'discounted_number.min' => 'The discount must be at least 0.',
            'institute_class_id.required' => 'The class field is required.',
            'institute_class_id.exists' => 'The selected class is invalid.',
            'institute_class_time_id.required' => 'The class time field is required.',
            'institute_class_time_id.numeric' => 'The class time must be a valid ID.',
            'issue_date.required' => 'The registration date field is required.',
            'issue_date.date' => 'The registration date is not a valid date.',
            'issue_date.after_or_equal' => 'The registration date cannot be in the past.',
            'class_joining_date.required' => 'The class joining date field is required.',
            'class_joining_date.date' => 'The class joining date is not a valid date.',
            'class_joining_date.after_or_equal' => 'The class joining date cannot be in the past.',
        ];

        $validated = $request->validate([
            'session_year_id' => 'required|exists:session_years,id',
            'course_selection' => 'required',
            'teacher_id' => 'required',
            'fine_discount_category_id' => 'required|exists:fine_discount_categories,id',
            'discounted_number' => 'required|numeric|min:0',
            'institute_class_id' => 'required|exists:institute_classes,id',
            'institute_class_time_id' => 'required|numeric',
            'issue_date' => 'required|date|after_or_equal:today',
            'class_joining_date' => 'required|date|after_or_equal:today',
        ], $messages);



        $user = auth()->user(); // Using the auth helper function.
        // Check if 'course_selection' is numeric
        if (is_numeric($request->input('course_selection'))) {

            $course_certificate = CertificateCategory::with('certificate_category_courses')->find($request->course_selection);

            $items = $course_certificate->certificate_category_courses; // Assuming this is an array or collection.
            $totalItems = count($items);
            $currentIndex = 0;
            $institute_class_original_time = $request->input('institute_class_time_id');
            $institute_class_fast_track_time = $request->input('institute_class_time_id') + 1;
            $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('issue_date'))->startOfDay();
            $first = true; // Initialize a boolean flag
            $is_fast_track = $course_certificate->is_fast_track;

            // fast track
            if ($is_fast_track === 1) {
                foreach ($course_certificate->certificate_category_courses as $crs) {
                    $course = Course::find($crs->course_id);
                    // Calculate issue and due dates using Carbon.
                    $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                    $currentIndex++;

                    // Check if it's the first iteration
                    if ($currentIndex === 1) {
                        // do nothing
                    }
                    elseif ($currentIndex === 2 || $currentIndex === 3) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                        if ($currentIndex === 2) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 3) {
                            $request->merge(['institute_class_time_id' => $institute_class_fast_track_time]);
                        }
                    }
                    elseif ($currentIndex === 4 || $currentIndex === 5) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                        if ($currentIndex === 4) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 5) {
                            $request->merge(['institute_class_time_id' => $institute_class_fast_track_time]);
                        }
                    }
                    elseif ($currentIndex === 6 || $currentIndex === 7) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                        if ($currentIndex === 6) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 7) {
                            $request->merge(['institute_class_time_id' => $institute_class_fast_track_time]);
                        }
                    }
                    // fast track 1 year
                    elseif ($currentIndex === 8 || $currentIndex === 9) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->addMonth()->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                        if ($currentIndex === 8) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 9) {
                            $request->merge(['institute_class_time_id' => $institute_class_fast_track_time]);
                        }
                    }

                    elseif ($currentIndex === 10 || $currentIndex === 11) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->addMonth()->addMonth()->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                        if ($currentIndex === 10) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 11) {
                            $request->merge(['institute_class_time_id' => $institute_class_fast_track_time]);
                        }
                    }

                    elseif ($currentIndex === 12 || $currentIndex === 13) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->addMonth()->addMonth()->addMonth()->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                        if ($currentIndex === 12) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 13) {
                            $request->merge(['institute_class_time_id' => $institute_class_fast_track_time]);
                        }
                    }
                    elseif ($currentIndex === $totalItems) {
                        $issueDate->addMonth();
                    }
                    else {
                        $issueDate->addMonth();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                    }

                    // Simplify discount logic with a method call.
                    [$isDiscounted, $discountType, $discountedNumber, $feeAmount, $feeAmountAfterDueDate] = $this->calculateDiscount($request, $course);

                    // Create or update the schedule cart.
                    ScheduleCart::create([
                        'user_id' => $user->id,
                        'student_id' => $student->id,
                        'session_year_id' => $request->input('session_year_id'),
                        'branch_id' => $user->branch_id,
                        'institute_class_id' => $request->input('institute_class_id'),
                        'institute_class_time_id' => $request->input('institute_class_time_id'),
                        'course_id' => $course->id ?? null,
                        'issue_date' => $issueDate,
                        'due_date' => $dueDate,
                        'class_joining_date' => Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay(),
                        'fine_discount_category_id' => $request->input('fine_discount_category_id'),
                        'is_discounted' => $isDiscounted,
                        'discount_type' => $discountType,
                        'discounted_number' => $discountedNumber,
                        'fee_amount' => $feeAmount,
                        'teacher_id' => $request->input('teacher_id'),
                        'course_selection' => 'Fast Track',
                        'generated_user_id' => $user->id,
                        'fee_amount_after_due_date' => $feeAmountAfterDueDate,
                        'status' => "Un-Paid", // Assuming constant value for the demonstration.
                    ]);
                }
            }
            // crash program
            if ($is_fast_track === 2) {
                foreach ($course_certificate->certificate_category_courses as $crs) {
                    $course = Course::find($crs->course_id);
                    // Calculate issue and due dates using Carbon.
                    $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                    $currentIndex++;

                    // Check if it's the first iteration
                    if ($currentIndex === 1) {
                        // do nothing
                    }
                    elseif ($currentIndex === 2 || $currentIndex === 3 ||$currentIndex === 4 || $currentIndex === 5) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                        if ($currentIndex === 2) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 3) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 1]);
                        }

                        elseif ($currentIndex === 4) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 2]);
                        }

                        elseif ($currentIndex === 5) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 3]);
                        }
                    }
                    elseif ($currentIndex === 6 || $currentIndex === 7 || $currentIndex === 8 || $currentIndex === 9) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                        if ($currentIndex === 6) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 7) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 1]);
                        }

                        elseif ($currentIndex === 8) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 2]);
                        }

                        elseif ($currentIndex === 9) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 3]);
                        }
                    }

                    elseif ($currentIndex === 10 || $currentIndex === 11 || $currentIndex === 12 || $currentIndex === 13) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->addMonth()->addMonth()->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                        if ($currentIndex === 10) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time]);
                        }
                        elseif ($currentIndex === 11) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 1]);
                        }
                        elseif ($currentIndex === 12) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 2]);
                        }
                        elseif ($currentIndex === 13) {
                            $request->merge(['institute_class_time_id' => $institute_class_original_time + 3]);
                        }

                    }

                    else {
                        $issueDate->addMonth();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                    }

                    // Simplify discount logic with a method call.
                    [$isDiscounted, $discountType, $discountedNumber, $feeAmount, $feeAmountAfterDueDate] = $this->calculateDiscount($request, $course);

                    // Create or update the schedule cart.
                    ScheduleCart::create([
                        'user_id' => $user->id,
                        'student_id' => $student->id,
                        'session_year_id' => $request->input('session_year_id'),
                        'branch_id' => $user->branch_id,
                        'institute_class_id' => $request->input('institute_class_id'),
                        'institute_class_time_id' => $request->input('institute_class_time_id'),
                        'course_id' => $course->id ?? null,
                        'issue_date' => $issueDate,
                        'due_date' => $dueDate,
                        'class_joining_date' => Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay(),
                        'fine_discount_category_id' => $request->input('fine_discount_category_id'),
                        'is_discounted' => $isDiscounted,
                        'discount_type' => $discountType,
                        'discounted_number' => $discountedNumber,
                        'fee_amount' => $feeAmount,
                        'teacher_id' => $request->input('teacher_id'),
                        'course_selection' => 'Crash Program',
                        'generated_user_id' => $user->id,
                        'fee_amount_after_due_date' => $feeAmountAfterDueDate,
                        'status' => "Un-Paid", // Assuming constant value for the demonstration.
                    ]);
                }
            }
            // regular
            if ($is_fast_track === 0) {
                foreach ($course_certificate->certificate_category_courses as $crs) {
                    $course = Course::find($crs->course_id);

                    // Calculate issue and due dates using Carbon.
                    $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);

                    $currentIndex++;

                    // Check if it's the first iteration
                    if ($currentIndex === 1) {
                        // do nothing
                    }
                    elseif ($currentIndex === 2) {
                        // create date of class joining
                        $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                    }
                    elseif ($currentIndex === $totalItems) {
                        $issueDate->addMonth();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                        // This is the last item
//                    dd($issueDate);
                    }
                    else {
                        $issueDate->addMonth();
                        $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);
                    }

                    // Your existing logic here...

                    // Check if it's the last iteration


                    // Simplify discount logic with a method call.
                    [$isDiscounted, $discountType, $discountedNumber, $feeAmount, $feeAmountAfterDueDate] = $this->calculateDiscount($request, $course);

                    // Create or update the schedule cart.
                    ScheduleCart::create([
                        'user_id' => $user->id,
                        'student_id' => $student->id,
                        'session_year_id' => $request->input('session_year_id'),
                        'branch_id' => $user->branch_id,
                        'institute_class_id' => $request->input('institute_class_id'),
                        'institute_class_time_id' => $request->input('institute_class_time_id'),
                        'course_id' => $course->id ?? null,
                        'issue_date' => $issueDate,
                        'due_date' => $dueDate,
                        'class_joining_date' => Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay(),
                        'fine_discount_category_id' => $request->input('fine_discount_category_id'),
                        'is_discounted' => $isDiscounted,
                        'discount_type' => $discountType,
                        'discounted_number' => $discountedNumber,
                        'fee_amount' => $feeAmount,
                        'teacher_id' => $request->input('teacher_id'),
                        'generated_user_id' => $user->id,
                        'fee_amount_after_due_date' => $feeAmountAfterDueDate,
                        'course_selection' => 'Regular',
                        'status' => "Un-Paid", // Assuming constant value for the demonstration.
                    ]);
                }
            }

            return to_route('admission.generate-schedule', $student->id)->with('success', 'Schedule generated successfully.');
            // Handle the individual course logic here
        }
        else {

            // Proceed with full course logic.
            $course = Course::where('name', $request->input('course_selection'))->first();
            // Calculate issue and due dates using Carbon.
            $issueDate = Carbon::createFromFormat('Y-m-d', $request->input('issue_date'))->startOfDay();
            $dueDate = $issueDate->copy()->addDays(5)->setTime(23, 59, 59);;

            // Simplify discount logic with a method call.
            [$isDiscounted, $discountType, $discountedNumber, $feeAmount, $feeAmountAfterDueDate] = $this->calculateDiscount($request, $course);

            // Create or update the schedule cart.
            ScheduleCart::create([
                'user_id' => $user->id,
                'student_id' => $student->id,
                'session_year_id' => $request->input('session_year_id'),
                'branch_id' => $user->branch_id,
                'institute_class_id' => $request->input('institute_class_id'),
                'institute_class_time_id' => $request->input('institute_class_time_id'),
                'course_id' => $course->id ?? null,
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
                'class_joining_date' => Carbon::createFromFormat('Y-m-d', $request->input('class_joining_date'))->startOfDay(),
                'fine_discount_category_id' => $request->input('fine_discount_category_id'),
                'is_discounted' => $isDiscounted,
                'discount_type' => $discountType,
                'discounted_number' => $discountedNumber,
                'fee_amount' => $feeAmount,
                'fee_amount_after_due_date' => $feeAmountAfterDueDate,
                'teacher_id' => $request->input('teacher_id'),
                'generated_user_id' => auth()->user()->id,
                'course_selection' => 'Regular',
                'status' => "Un-Paid", // Assuming constant value for the demonstration.
            ]);

            return to_route('admission.generate-schedule', $student->id)->with('success', 'Schedule generated successfully.');
        }
    }


    protected function calculateDiscount($request, $course)
    {
        $fineDiscountCategory = FineDiscountCategory::find($request->input('fine_discount_category_id'));
        $isDiscounted = 0;
        $discountType = $fineDiscountCategory->category ?? null;
        $discountedNumber = $request->input('discounted_number', 0);
        $feeAmount = $course->amount ?? 0; // Default to 0 if course is not found.
        $feeAmountAfterDueDate = 0;

        // Calculate discounted amount based on discount type.
        if ($fineDiscountCategory && $fineDiscountCategory->name != "No Discount") {
            $isDiscounted = 1;
            if ($discountType == "PERCENTAGE" && $discountedNumber <= 100) {
                $discountedAmount = round($feeAmount * ($discountedNumber / 100), 0);
            }
            elseif ($discountType == "FLAT") {
                $discountedAmount = min($feeAmount, round($discountedNumber, 0)); // Ensure discount does not exceed the fee amount.
            }
            else {
                $discountedAmount = 0; // Default case if discount number is invalid.
            }
            $feeAmount -= $discountedAmount;
        }

        // Calculate the fee amount after due date with a fixed 5% or 10% late fee.
        $feeAmountAfterDueDate = round($feeAmount * 1.10, 0);

        return [$isDiscounted, $discountType, $discountedNumber, $feeAmount, $feeAmountAfterDueDate];
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
    public function store(StoreScheduleCartRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(ScheduleCart $scheduleCart)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ScheduleCart $scheduleCart)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateScheduleCartRequest $request, ScheduleCart $scheduleCart)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Student $student, ScheduleCart $scheduleCart)
    {
        $scheduleCart->delete();
        return to_route('admission.generate-schedule', $student->id)->with('success', 'Schedule deleted successfully.');
    }
}
