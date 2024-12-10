<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentStatusHistory extends Model
{
    protected $fillable = [
        'user_id',
        'student_id',
        'session_year_id',
        'status_id',
        'created_by_id',
    ];

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class,'status_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

}
