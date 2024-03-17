<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    use HasFactory;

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

    public function applied_for_certificates(): HasMany
    {
        return $this->hasMany(AppliedForCertificate::class);
    }

    public function latestStatus(): HasOne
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class,'branch_id');
    }


    public function blood_group(): BelongsTo
    {
        return $this->belongsTo(BloodGroup::class);
    }

    public function cfs(): BelongsTo
    {
        return $this->belongsTo(Category::class,'certification_required','id');
    }

    public function adt(): BelongsTo
    {
        return $this->belongsTo(Category::class,'admission_type','id');
    }

}
