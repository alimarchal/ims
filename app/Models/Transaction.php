<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'branch_id',
        'student_id',
        'teacher_id',
        'fee_schedule_id',
        'transaction_date',
        'description',
        'instrument_number',
        'amount',
        'transaction_type',
        'balance',
        'account_id',
        'account_category_id',
        'path_attachment',
    ];


    public function account_category(): BelongsTo
    {
        return $this->belongsTo(AccountCategory::class, 'account_category_id','id');
    }


    public function scopeStartsBetween(Builder $query, $date): Builder
    {

        if (!empty($date)) {
            $datetime1 = null;
            $datetime2 = null;

            if (isset($date) && !empty($date)) {
                $dates = explode(' – ', $date);
                $fdate = @$dates[0];
                $tdate = @$dates[1];
                if (!empty($fdate) && !empty($tdate)) {
                    $datetime1 = new \DateTime($fdate);
                    $datetime2 = new \DateTime($tdate);
                }
            }

            $date_from = null;
            $date_to = null;

            if (!empty($date)) {
                $date_from = $datetime1->format('Y-m-d');
                $date_to = $datetime2->format('Y-m-d');
            }
        }
//
//dd( $date_from, $date_to);

        return $query->whereBetween('transaction_date', [$date_from, $date_to]);
    }

}
