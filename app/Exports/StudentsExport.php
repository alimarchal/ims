<?php

namespace App\Exports;

use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\AllowedFilter;

class StudentsExport implements FromCollection, WithHeadings
{
    protected $filters;
    protected $user;

    public function __construct($filters, $user)
    {
        $this->filters = $filters;
        $this->user = $user;
    }

    /**
     * Apply filters and retrieve the collection for exporting.
     *
     * @return \Illuminate\Support\Collection
     */
    public function collection()
    {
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
                    // Implement your logic here if needed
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
                AllowedFilter::exact('admission_date'),
                AllowedFilter::partial('admission_no'),
                AllowedFilter::partial('roll_no'),
                AllowedFilter::partial('firstname'),
                AllowedFilter::partial('lastname'),
                AllowedFilter::partial('father_name'),
                AllowedFilter::partial('email'),
                AllowedFilter::exact('latestStatus.status_id'),
                AllowedFilter::exact('applied_for_certificates.certificate_category_id'),
                AllowedFilter::scope('certificateIssued'),
                AllowedFilter::scope('starts_between'),
                AllowedFilter::exact('section.id'),
                AllowedFilter::exact('category.id'),
                AllowedFilter::exact('dob'),
                AllowedFilter::exact('religion'),
                AllowedFilter::exact('cast'),
                AllowedFilter::exact('house'),
                AllowedFilter::exact('height'),
                AllowedFilter::exact('weight'),
                AllowedFilter::exact('measure_date'),
                AllowedFilter::exact('fees_discount'),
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

//        dd($this->filters);
//        // Apply filters from the request
//        if (!empty($this->filters)) {
//            $query->allowedFilters($this->filters);
//        }

        // Check if the user is a teacher
        if ($this->user->hasRole('teacher')) {
            // Filter students based on the teacher's ID
            $query->whereHas('fee_schedules', function ($q) {
                $q->where('teacher_id', $this->user->id);
            });
        }

//        return $query->get([
//            'id',
//            'firstname',
//            'lastname',
//            'guardian_is',
//            'guardian_name',
//            'cnic',
//            'mobile_no',
//            'mobile_number_for_sms_alert',
//            'guardian_emergency_contact',
//        ]);

        return $query->get()->map(function ($student) {
            $certificates = $student->applied_for_certificates
                ? $student->applied_for_certificates->map(function ($application) {
                    return $application->certificate->name ?? '';
                })->filter()->unique()->implode(', ')
                : '';

            $currentSchedules = $student->fee_schedules
                ? $student->fee_schedules->filter(function ($schedule) {
                    $today = \Carbon\Carbon::today();
                    return $today->between(
                        \Carbon\Carbon::parse($schedule->course_start_date),
                        \Carbon\Carbon::parse($schedule->course_end_date)
                    );
                })
                : collect();

            // Group schedules by their start and end times
            $timeRanges = $currentSchedules->map(function ($schedule) {
                $startTime = \Carbon\Carbon::parse($schedule->course_start_time)->format('h:i A');
                $endTime = \Carbon\Carbon::parse($schedule->course_end_time)->format('h:i A');
                return "$startTime - $endTime";
            })->unique()->implode(', ');



            return [
                'id' => $student->id,
                'firstname' => $student->firstname,
                'lastname' => $student->lastname,
                'guardian_is' => $student->guardian_is,
                'guardian_name' => $student->guardian_name,
                'cnic' => $student->cnic,
                'mobile_no' => $student->mobile_no,
                'mobile_number_for_sms_alert' => $student->mobile_number_for_sms_alert,
                'guardian_emergency_contact' => $student->guardian_emergency_contact,
                'certificates_applied' => $certificates,
                'current_schedule_time' => $timeRanges, // Add the grouped schedule times


            ];
        });

    }

    /**
     * Define the headings for the exported file.
     *
     * @return array
     */
    public function headings(): array
    {
        return [
            'Registration No',
            'First Name',
            'Last Name',
            'Guardian',
            'Guardian Name',
            'CNIC',
            'Mobile No',
            'Mobile Number for SMS Alert / WhatsApp',
            'Guardian Emergency Contact',
            'Applied For Certificates',
//            'Gender',
//            'Qualification',
//            'District',
//            'Certification Required',
//            'Admission Type',
//            'Computer Knowledge',
//            'Phone Network',
//            'Session Year',
//            'Blood Group',
//            'Branch',
//            'Admission Date',
//            'Admission No',
//            'Roll No',
//            'Email',
//            'Status',
//            'Date of Birth',
//            'Religion',
//            'Caste',
//            'House',
//            'Height',
//            'Weight',
//            'Measure Date',
//            'Fees Discount',
            // Add other necessary headings here
        ];
    }
}
