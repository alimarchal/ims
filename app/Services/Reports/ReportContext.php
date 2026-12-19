<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Dashboard\DashboardScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * What a report run knows: the tenant scope, the (sanitised) filters and the user. `q()` / `c()` are the ONLY way definitions reach
 * tables, so a report can never leave the company or the branches of the signed-in user.
 */
final class ReportContext
{
    public const NO_BRANCH = '00000000-0000-0000-0000-000000000000';

    private DashboardScope $scope;

    /** @param array<string, string> $filters sanitised `filter[...]` values */
    public function __construct(DashboardScope $base, public readonly array $filters, public readonly User $user)
    {
        // a branch filter narrows an "all branches" view; users pinned to a branch ignore it (they can never widen it)
        $requested = $filters['branch'] ?? null;
        if ($base->branchId === null && $requested !== null && $requested !== '') {
            $allowed = in_array($requested, $base->branchIds, true);
            $this->scope = new DashboardScope($base->companyId, $allowed ? $requested : self::NO_BRANCH, $allowed ? [$requested] : [], $base->userId, $base->kind, $base->today, $base->fiscalStartMonth);
        } else {
            $this->scope = $base;
        }
    }

    public function scope(): DashboardScope
    {
        return $this->scope;
    }

    public function today(): CarbonImmutable
    {
        return $this->scope->today;
    }

    /** Branch table scoped to company + effective branch. */
    public function q(string $table): Builder
    {
        return $this->scope->q($table);
    }

    /** Company table scoped to the company. */
    public function c(string $table): Builder
    {
        return $this->scope->c($table);
    }

    public function filter(string $key): ?string
    {
        $v = $this->filters[$key] ?? null;

        return $v === null || $v === '' ? null : $v;
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        $v = $this->filter($key);

        return $v === null ? [] : array_values(array_filter(explode(',', $v), fn ($x) => $x !== ''));
    }

    public function date(string $key, ?CarbonImmutable $default = null): CarbonImmutable
    {
        $v = $this->filter($key);

        return $v !== null ? CarbonImmutable::parse($v) : ($default ?? $this->today());
    }

    /** `from` .. `to`, defaulting to the running month. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function period(): array
    {
        $from = $this->date('from', $this->today()->startOfMonth());
        $to = $this->date('to', $this->today());

        return $from->greaterThan($to) ? [$to, $from] : [$from, $to];
    }

    /** `%term%`-safe LIKE pattern. */
    public static function like(string $term, bool $prefix = false): string
    {
        $t = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($term)));

        return $prefix ? $t.'%' : '%'.$t.'%';
    }
}
