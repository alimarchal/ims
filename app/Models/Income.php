<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Income extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'student_id',
        'fee_schedule_id',
        'amount',
        'type',
    ];
}
