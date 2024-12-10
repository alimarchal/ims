<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeeSchedule extends Model
{
    use SoftDeletes;
    protected $fillable = [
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
        'course_selection',
        'issue_date',
        'class_joining_date',
        'due_date',
        'fine_discount_category_id',
        'is_discounted',
        'discount_type',
        'discounted_number',
        'fee_amount',
        'fee_amount_after_due_date',
        'generated_user_id',
        'teacher_id',
        'fee_collected_by_id',
        'payment_amount',
        'payment_date',
        'payment_scanned_path',
        'day_pass_overdue',
        'comments',
        'is_return_voucher',
        'is_certificate_issued',
        'is_course_completed',
        'is_return_voucher',
        'send_mail_student',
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


    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class,'student_id')->withDefault();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withDefault(['branch_custom_code' => 'MC-0001']);
    }

    public function institute_class_time(): BelongsTo
    {
        return $this->belongsTo(InstituteClassTime::class);
    }

    public function institute_class(): BelongsTo
    {
        return $this->belongsTo(InstituteClass::class,'institute_class_id')->withDefault();
    }

    public function institute_class_time_latest(): HasMany
    {
        return $this->hasMany(InstituteClassTime::class)->latest();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

}
