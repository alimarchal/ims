<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TeacherStudent extends Model
{
    use HasFactory;
    protected $fillable = [
        'teacher_id',
        'student_id',
        'branch_id',
        'course_selection',
        'fine_discount_category_id',
        'is_discounted',
        'discount_type',
        'discounted_number',
        'institute_class_time_id',
        'class_start_time',
        'class_end_time',
    ];


    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
