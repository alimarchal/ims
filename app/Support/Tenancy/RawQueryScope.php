<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Query\Builder;

/**
 * Query-builder counterpart of CompanyScope/BranchScope for raw `DB::table()` calls:
 *
 *     DB::table('invoices as i')->forCompany()->forBranch()->where(...)
 *
 * forCompany(): no tenant and no bypass -> matches nothing (fail closed); tenant -> `<alias>.company_id = ?`; withoutTenancy() -> no filter.
 * forBranch(): current branch -> `<alias>.branch_id = ?`; "all branches" (view_all) -> no filter; locked out -> nothing.
 */
final class RawQueryScope
{
    public static function register(): void
    {
        if (Builder::hasMacro('forCompany')) {
            return;
        }

        Builder::macro('forCompany', function (?string $companyId = null) {
            /** @var Builder $this */
            $tenant = app(CurrentTenant::class);

            if ($companyId === null && $tenant->failClosed()) {
                return $this->whereRaw('1 = 0');
            }

            $id = $companyId ?? $tenant->companyId();
            if ($id === null) {
                return $this;
            }

            return $this->where(RawQueryScope::qualifier($this).'company_id', $id);
        });

        Builder::macro('forBranch', function (?string $branchId = null) {
            /** @var Builder $this */
            $tenant = app(CurrentTenant::class);

            if ($branchId === null && $tenant->isBranchLocked()) {
                return $this->whereRaw('1 = 0');
            }

            $id = $branchId ?? $tenant->branchId();

            return $id === null ? $this : $this->where(RawQueryScope::qualifier($this).'branch_id', $id);
        });
    }

    public static function qualifier(Builder $query): string
    {
        $from = is_string($query->from) ? $query->from : null;

        if ($from === null) {
            return '';
        }

        return (preg_split('/\s+as\s+/i', $from)[1] ?? $from).'.';
    }
}
