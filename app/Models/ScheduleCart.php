<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleCart extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'session_year_id',
        'branch_id',
        'student_id',
        'institute_class_id',
        'institute_class_time_id',
        'course_id',
        'certificate_category_id',
        'issue_date',
        'class_joining_date',
        'due_date',
        'course_start_date',
        'course_end_date',
        'course_start_time',
        'course_end_time',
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
        'status',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function session_year(): BelongsTo
    {
        return $this->belongsTo(SessionYear::class);
    }


    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function institute_class_time(): BelongsTo
    {
        return $this->belongsTo(InstituteClassTime::class);
    }


}
