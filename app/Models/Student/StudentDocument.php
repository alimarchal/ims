<?php

namespace App\Models\Student;

use App\Enums\StudentDocumentKind;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Photo / CNIC image / other file of a student on the PRIVATE disk.
 *
 * Table `student_documents`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class StudentDocument extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'student_documents';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'kind',
        'disk',
        'path',
        'mime',
        'size_bytes',
        'taken_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => StudentDocumentKind::class,
            'size_bytes' => 'integer',
            'taken_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
