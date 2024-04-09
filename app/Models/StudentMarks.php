<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMarks extends Model
{
    use HasFactory;
    protected $fillable = [
        'student_id',
        'user_id',
        'fee_schedule_id',
        'teacher_id',
        'student_class_start_time',
        'student_class_end_time',
        'theory',
        'practical',
        'viva',
        'assignment',
        'attendance',
        'others',
        'obtain_marks',
        'attachment_path',
        'test_taken_by_id',
    ];

    public function fee_schedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class);
    }


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }


    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class,'teacher_id');
    }


    public function test_taken_teacher_name(): BelongsTo
    {
        return $this->belongsTo(User::class,'test_taken_by_id');
    }
}
