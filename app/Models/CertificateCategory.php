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


    public function certificate_category_courses($branch_id = null): HasMany
    {

//        if (empty($branch_id)) {
//            $branch_id = 1;
//        }
//        return $this->hasMany(CertificateCategoryCourse::class)->where('branch_id', $branch_id);
        return $this->hasMany(CertificateCategoryCourse::class);
    }

}
