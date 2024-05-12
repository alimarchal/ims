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
        'fee_schedule_id',
        'account_id',
        'account_category_id',
        'transaction_date',
        'transaction_type',
        'amount',
        'description',
        'path_attachment',
    ];
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id','id');
    }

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
                $date_from = $datetime1->format('Y-m-d 00:00:00');
                $date_to = $datetime2->format('Y-m-d 23:59:59');
            }
        }
//
//dd( $date_from, $date_to);

        return $query->whereBetween('transaction_date', [$date_from, $date_to]);
    }

}
