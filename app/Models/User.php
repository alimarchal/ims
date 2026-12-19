<?php

namespace App\Models;

use App\Services\Access\EffectivePermissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Traits\HasRoles;

/**
 * Global table (login by e-mail): NO tenant global scope, the auth provider must find the user before a tenant is known.
 * Query tenant users through $company->users() or ->forCompany($id). company_id NULL = platform super admin.
 * `id` is bigint (COA package needs it); `uuid` is the public route key.
 *
 * @property int $id
 * @property string $uuid
 * @property ?string $company_id
 * @property ?string $default_branch_id
 * @property bool $is_active
 * @property string $locale
 * @property string $account_type
 */
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    use HasRoles {
        hasPermissionTo as protected spatieHasPermissionTo;
    }

    /** Identity/authority columns are set explicitly by services, never mass-assigned. */
    protected $guarded = [
        'id', 'uuid', 'company_id', 'is_active', 'account_type', 'password_changed_at',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'last_login_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** HasUuids fills `uuid` (v7), not the bigint primary key. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function defaultBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'default_branch_id')->withoutGlobalScopes();
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user')->withPivot('company_id')->withoutGlobalScopes();
    }

    public function scopeForCompany($query, string $companyId)
    {
        return $query->where($this->qualifyColumn('company_id'), $companyId);
    }

    public function isPlatformAdmin(): bool
    {
        return $this->company_id === null;
    }

    /** Give the user access to branches of their own company (the composite FK rejects any other company). */
    public function grantBranches(array $branchIds): void
    {
        $this->branches()->syncWithoutDetaching(
            collect($branchIds)->mapWithKeys(fn ($id) => [$id => ['company_id' => $this->company_id]])->all()
        );
    }

    /** Replace the user's branch assignment. */
    public function syncBranches(array $branchIds): void
    {
        $this->branches()->sync(
            collect($branchIds)->mapWithKeys(fn ($id) => [$id => ['company_id' => $this->company_id]])->all()
        );
    }

    /**
     * Single enforcement point for per-user grants/denies (`user_permission_overrides`): can(), Gate, the `permission:`
     * middleware and direct calls all end here. A deny always wins; a grant adds a permission the roles do not give.
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        $name = $permission instanceof Permission ? $permission->name : (is_string($permission) ? $permission : null);

        if ($name !== null) {
            $override = app(EffectivePermissions::class)->override($this, $name);

            if ($override === 'deny') {
                return false;
            }

            if ($override === 'grant') {
                return true;
            }
        }

        try {
            return $this->spatieHasPermissionTo($permission, $guardName);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }
}
