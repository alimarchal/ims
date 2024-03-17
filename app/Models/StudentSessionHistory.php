<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentSessionHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'student_id',
        'session_year_id',
        'created_by_id',
    ];


    // Assuming each StudentSessionHistory belongs to one Session
    public function session()
    {
        return $this->belongsTo(SessionYear::class, 'session_year_id', 'id');
    }


    public function getSessionYearRangeAttribute()
    {
        if ($this->start_year && $this->end_year) {
            $startYear = Carbon::parse($this->start_year)->year;
            $endYear = Carbon::parse($this->end_year)->year;
            return "{$startYear}-{$endYear}";
        }

        return null;
    }
}
