<?php

namespace App\Services\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Per-user permission overrides (`user_permission_overrides`: effect grant|deny). Memoised per request per user.
 * Deny always wins over roles; grant adds a permission without a role.
 */
class EffectivePermissions
{
    /** @var array<int, array<string, string>> */
    private array $cache = [];

    /** 'grant' | 'deny' | null */
    public function override(User $user, string $permission): ?string
    {
        return $this->overrides($user)[$permission] ?? null;
    }

    /** @return array<string, string> permission name => effect */
    public function overrides(User $user): array
    {
        if ($user->id === null) {
            return [];
        }

        return $this->cache[$user->id] ??= DB::table('user_permission_overrides as o')
            ->join('permissions as p', 'p.id', '=', 'o.permission_id')
            ->where('o.user_id', $user->id)
            ->pluck('o.effect', 'p.name')
            ->all();
    }

    /** Final permission names: roles + direct + grants - denies. */
    public function names(User $user): array
    {
        $names = $user->getAllPermissions()->pluck('name');
        $overrides = $this->overrides($user);

        $names = $names->merge(array_keys(array_filter($overrides, fn ($e) => $e === 'grant')))
            ->reject(fn ($n) => ($overrides[$n] ?? null) === 'deny');

        return $names->unique()->sort()->values()->all();
    }

    public function forget(?User $user = null): void
    {
        if ($user === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$user->id]);
        }
    }
}
