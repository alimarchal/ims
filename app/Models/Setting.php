<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'favicon',
        'logo',
        'certificate_logo',
        'certificate_template_one', 
        'certificate_template_two', 
        'certificate_template_three', 
        'certificate_template_four', 
        'certificate_template_five', 
        'name',
        'sub_company_name',
        'short_name',
        'telephone',
        'cell_phone',
        'city',
        'address',
        'status',
    ];
}
