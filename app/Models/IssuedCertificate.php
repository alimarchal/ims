<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssuedCertificate extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'branch_id',
        'student_id',
        'registration_no',
        'date_of_issue',
        'cell_no',
        'course_id',
        'certificate_name',
        'certificate_status',
        'certificate_path',
        'firstname',
        'lastname',
        'gender',
        'guardian_is',
        'guardian_name',
        'profile_picture',
        'comments',
        'status',
        'is_emailed',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
