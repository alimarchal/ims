<?php

namespace App\Models;

use App\Jobs\Accounting\ProvisionAccountingBooks;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Tenant root (one institute). Not tenant-scoped itself: query it through the current user / CurrentTenant.
 *
 * @property string $id
 * @property string $name
 * @property ?string $short_name
 * @property ?int $accounting_company_id
 */
class Company extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = ['id', 'accounting_company_id'];

    protected static function booted(): void
    {
        // accounting books for every new institute / branch, after commit (docs/design/requests/accounting-to-core.md)
        static::created(fn (Company $company) => ProvisionAccountingBooks::forCompany((string) $company->id));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'accounting_company_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function mainBranch(): ?Branch
    {
        return Branch::withoutGlobalScopes()->where('company_id', $this->id)->where('is_main', true)->first();
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
