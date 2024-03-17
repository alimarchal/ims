<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_custom_code',
        'name',
        'acronym',
        'sub_company_name',
        'short_name',
        'telephone',
        'cell_phone',
        'city',
        'address',
        'country',
        'status'
    ];
}
