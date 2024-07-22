<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'branch_id',
        'deposit_date',
        'amount',
        'instrument_number',
        'path_attachment',
        'bank_name',
        'account_number',
        'deposit_type',
    ];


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

        return $query->whereBetween('deposit_date', [$date_from, $date_to]);
    }



}
