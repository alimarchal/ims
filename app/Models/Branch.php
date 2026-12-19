<?php

namespace App\Models;

use App\Jobs\Accounting\ProvisionAccountingBooks;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A campus of an institute. Company-scoped (CompanyScope), never branch-scoped.
 *
 * @property string $id
 * @property string $company_id
 * @property string $code
 * @property string $name
 * @property bool $is_main
 * @property bool $is_active
 * @property ?int $accounting_branch_id
 */
class Branch extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $guarded = ['id', 'company_id', 'accounting_branch_id'];

    protected static function booted(): void
    {
        // accounting books for every new institute / branch, after commit (docs/design/requests/accounting-to-core.md)
        static::created(fn (Branch $branch) => ProvisionAccountingBooks::forCompany((string) $branch->company_id));
    }

    protected function casts(): array
    {
        return [
            'is_main' => 'boolean',
            'is_active' => 'boolean',
            'accounting_branch_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_user')->withPivot('company_id');
    }
}
