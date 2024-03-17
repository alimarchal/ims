<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AppliedForCertificate extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'student_id',
        'certificate_category_id',
        'created_by_id',
    ];

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(CertificateCategory::class,'certificate_category_id');
    }
}
