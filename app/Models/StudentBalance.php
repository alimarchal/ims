<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentBalance extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'fee_schedule_id',
        'balance',
        'type',
    ];
}
