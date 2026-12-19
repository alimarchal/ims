<?php

namespace App\Models\Certificate;

use App\Models\Academic\Enrollment;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Issued certificate (legal record). Student/program via enrollment; snapshot holds what was printed. Immutable except
 * revocation (database trigger). verify_code is globally unique (public /c/{code}).
 *
 * Table `certificate_issues`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class CertificateIssue extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'certificate_issues';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'enrollment_id',
        'template_id',
        'serial',
        'verify_code',
        'issued_on',
        'grade',
        'snapshot',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'immutable_date',
            'snapshot' => 'array',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }
}
