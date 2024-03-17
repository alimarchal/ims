<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionYear extends Model
{
    use HasFactory;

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
