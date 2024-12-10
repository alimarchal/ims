<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;

class Student extends Model
{
    protected $with = [
        'branch',
        'latestStatus',
        'latestStatus.status',
        'sessionYear.session',
        'adt',
        'blood_group',
        'cfs',
    ];

    protected $fillable = [
        'user_id',
        'branch_id',
        'session_year_id',
        'blood_group_id',
        'firstname',
        'lastname',
        'gender',
        'guardian_is',
        'guardian_name',
        'address',
        'dob',
        'district',
        'qualification',
        'cnic',
        'email',
        'mobile_no',
        'certification_required',
        'admission_type',
        'computer_knowledge',
        'guardian_emergency_contact',
        'phone_network_id',
        'mobile_number_for_sms_alert',
        'religion',
        'profile_picture',
        'cnic_front_picture',
        'cnic_back_picture',
        'is_lock',
    ];


    public function scopeStartsBetween(Builder $query, $date): Builder
    {

        if (!empty($date)) {
            $datetime1 = null;
            $datetime2 = null;

            if (isset($date) && !empty($date)) {
                $dates = explode(' – ', $date);
                $fdate = @$dates[0];
                $tdate = @$dates[1];
                if (!empty($fdate) && !empty($tdate)) {
                    $datetime1 = new \DateTime($fdate);
                    $datetime2 = new \DateTime($tdate);
                }
            }

            $date_from = null;
            $date_to = null;

            if (!empty($date)) {
                $date_from = $datetime1->format('Y-m-d 00:00:00');
                $date_to = $datetime2->format('Y-m-d 23:59:59');
            }
        }


        return $query->whereBetween('created_at', [$date_from, $date_to]);
    }

    public function scopeAgeBetween(Builder $query, $minAge, $maxAge)
    {
        // Assuming your 'dob' field is the date of birth
        return $query->whereBetween('dob', [
            now()->subYears($maxAge),
            now()->subYears($minAge)->endOfDay()
        ]);
    }

    //However, since I already have the relationship properly defined in this model
    public function scopeCertificateIssued(Builder $query, $value): Builder
    {
        if ($value === 'Yes') {
            // calling this model funcation
            return $query->has('certificate_issued');
        } else if ($value === 'No') {
            return $query->doesntHave('certificate_issued');
        }

        return $query;
    }

    public function applied_for_certificates(): HasMany
    {
        return $this->hasMany(AppliedForCertificate::class);
    }

    public function latestStatus(): HasOne
    {
        return $this->hasOne(StudentStatusHistory::class)->latestOfMany();
    }

    // Define a relationship to get the latest status history
    public function latestStatusHistory(): HasOne
    {
        return $this->hasOne(StudentStatusHistory::class)->latestOfMany();
    }

    public function sessionYear(): HasOne
    {
        return $this->hasOne(StudentSessionHistory::class)->latestOfMany();
    }


    public function schedules(): HasMany
    {
        return $this->hasMany(ScheduleCart::class);
    }

    public function fee_schedules(): HasMany
    {
        return $this->hasMany(FeeSchedule::class);
    }

    public function student_balance(): HasMany
    {
        return $this->hasMany(StudentBalance::class);
    }

    public function exam_marks(): HasMany
    {
        return $this->hasMany(StudentMarks::class);
    }


    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function issued_certificates(): HasMany
    {
        return $this->hasMany(IssuedCertificate::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }


    public function blood_group(): BelongsTo
    {
        return $this->belongsTo(BloodGroup::class);
    }

    public function cfs(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'certification_required', 'id');
    }

    public function adt(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'admission_type', 'id');
    }

    public function teachers()
    {
        return $this->belongsToMany(User::class, 'teacher_students', 'student_id', 'teacher_id')
            ->withPivot('branch_id', 'course_selection', 'institute_class_time_id', 'class_start_time', 'class_end_time')
            ->withTimestamps();
    }

    public function teacherStudents()
    {
        return $this->hasMany(TeacherStudent::class);
    }


    public function certificate_issued(): HasMany
    {
        return $this->hasMany(IssuedCertificate::class, 'student_id');
    }



}
