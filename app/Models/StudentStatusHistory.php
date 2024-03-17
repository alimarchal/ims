<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentStatusHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'student_id',
        'session_year_id',
        'status_id',
        'created_by_id',
    ];
}
