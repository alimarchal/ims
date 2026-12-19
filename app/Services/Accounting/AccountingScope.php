<?php

namespace App\Services\Accounting;

use App\Models\Branch;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Which IMS branches an accounting screen may read or write for the signed-in user. This is the ONLY source of branch
 * isolation for accounting: the bridge maps these IMS branches to accounting branch ids and every query/posting is pinned to them.
 *
 *  - readable(): users with `accounting.consolidated.view` + `branches.view_all` (head office) read every branch of the institute;
 *    everyone else reads the IMS current branch (session, validated by ResolveTenant) or, with none selected, their assigned branches.
 *  - resolve($requested): the branch selection of a report/list: 'all' (head office only), one readable branch uuid, or the default.
 *  - A branch that is not readable is answered with 404 (never "forbidden": ids of other branches are not confirmed to exist).
 */
final class AccountingScope
{
    /** @param list<string> $branchIds IMS branch uuids */
    private function __construct(
        public readonly string $companyId,
        public readonly array $branchIds,
        public readonly bool $consolidated,
    ) {}

    public static function forUser(User $user, ?string $requested = null): self
    {
        $tenant = app(CurrentTenant::class);
        $companyId = $tenant->companyId() ?? throw new NotFoundHttpException;
        $readable = self::readable($user);

        if ($readable === []) {
            throw new NotFoundHttpException;
        }

        if ($requested === 'all') {
            if (! self::canConsolidate($user)) {
                throw new NotFoundHttpException;
            }

            return new self($companyId, $readable, true);
        }

        if ($requested !== null && $requested !== '') {
            if (! in_array($requested, $readable, true)) {
                throw new NotFoundHttpException;
            }

            return new self($companyId, [$requested], false);
        }

        $current = $tenant->branchId();

        if ($current !== null && in_array($current, $readable, true)) {
            return new self($companyId, [$current], false);
        }

        if (self::canConsolidate($user)) {
            return new self($companyId, $readable, true);
        }

        return new self($companyId, [$readable[0]], false);
    }

    /** A single branch to post into (forms): must be readable by the user. */
    public static function branchForWrite(User $user, ?string $branchId): Branch
    {
        $readable = self::readable($user);
        $branchId = $branchId ?: app(CurrentTenant::class)->branchId() ?: ($readable[0] ?? null);

        if ($branchId === null || ! in_array($branchId, $readable, true)) {
            throw new NotFoundHttpException;
        }

        return app(CurrentTenant::class)->withoutTenancy(fn () => Branch::query()->whereKey($branchId)->firstOrFail());
    }

    /** @return list<string> */
    public static function readable(User $user): array
    {
        $tenant = app(CurrentTenant::class);
        $accessible = array_values(array_map('strval', $tenant->accessibleBranchIds($user)));

        if (self::canConsolidate($user)) {
            return $accessible;
        }

        $current = $tenant->branchId();

        if ($current !== null) {
            return in_array($current, $accessible, true) ? [$current] : [];
        }

        return $tenant->isBranchLocked() ? [] : $accessible;
    }

    public static function canConsolidate(User $user): bool
    {
        return $user->can('accounting.consolidated.view') && $user->can('branches.view_all');
    }

    /**
     * Branch options for selectors: [{id, name, code}] of the readable branches.
     *
     * @return list<array{id: string, name: string, code: string}>
     */
    public static function options(User $user): array
    {
        $ids = self::readable($user);

        return DB::table('branches')->where('company_id', app(CurrentTenant::class)->companyId())->whereIn('id', $ids)->whereNull('deleted_at')->orderByDesc('is_main')->orderBy('name')
            ->get(['id', 'name', 'code'])->map(fn ($b) => ['id' => (string) $b->id, 'name' => (string) $b->name, 'code' => (string) $b->code])->all();
    }

    public function single(): ?string
    {
        return count($this->branchIds) === 1 && ! $this->consolidated ? $this->branchIds[0] : null;
    }

    public function selection(): string
    {
        return $this->consolidated ? 'all' : $this->branchIds[0];
    }
}
