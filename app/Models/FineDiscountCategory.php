<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FineDiscountCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'amount',
        'type',
        'category',
        'status',
    ];
}
