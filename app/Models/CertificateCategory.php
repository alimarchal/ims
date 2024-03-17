<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CertificateCategory extends Model
{
    use HasFactory;
//    use HasUuids;

    protected $fillable = ['name', 'status'];


    public function certificate_category_courses(): HasMany
    {
        return $this->hasMany(CertificateCategoryCourse::class);
    }
}
