<?php

namespace App\Models\Certificate;

use App\Enums\CertificateOrientation;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Certificate design of a company (key matches App\Services\Certificates\CertificateTemplates).
 *
 * Table `certificate_templates`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class CertificateTemplate extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'certificate_templates';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'key',
        'name',
        'orientation',
        'layout_view',
        'accent_primary',
        'accent_secondary',
        'logo_placement',
        'default_wording',
        'is_bw_friendly',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'orientation' => CertificateOrientation::class,
            'is_bw_friendly' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function issues(): HasMany
    {
        return $this->hasMany(CertificateIssue::class, 'template_id');
    }
}
