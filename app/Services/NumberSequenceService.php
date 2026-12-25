<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Support\Database\Sql;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Gapless human document numbers. The counter row is locked (SELECT ... FOR UPDATE) and incremented in the CALLER's
 * transaction: a rollback returns the number, concurrent callers queue on the row lock, so numbers are never skipped or doubled.
 * Unique per company + branch (scope=branch) + type + year (yearly=true). Types: config/numbering.php + module manifests.
 *
 *     DB::transaction(fn () => $invoice->number = app(NumberSequenceService::class)->next('invoice'));
 */
class NumberSequenceService
{
    private const NIL = '00000000-0000-0000-0000-000000000000';

    public function next(string $type, Branch|string|null $branch = null, ?CarbonInterface $at = null, ?string $companyId = null): string
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('NumberSequenceService::next() must run inside a DB transaction (gapless numbers).');
        }

        [$row, $config, $branchCode, $companyId, $at] = $this->counter($type, $branch, $at, $companyId);
        DB::table('number_sequences')->where('id', $row->id)->forCompany($companyId)->update(['next_value' => $row->next_value + 1, 'updated_at' => now()]);

        $prefix = strtr((string) $config['prefix'], [
            '{yyyy}' => $at->format('Y'),
            '{yy}' => $at->format('y'),
            '{branch}' => $branchCode,
            '{company}' => str_contains((string) $config['prefix'], '{company}') ? $this->companyCode($companyId) : '',
        ]);

        return $prefix.str_pad((string) $row->next_value, (int) $config['padding'], '0', STR_PAD_LEFT);
    }

    /** Wait for every open transaction that took a number of this kind, and keep new ones out until the caller's transaction ends. */
    public function hold(string $type, Branch|string $branch, CarbonInterface $at): void
    {
        $this->counter($type, $branch, $at, null);
    }

    /** @return array{0: object, 1: array<string, mixed>, 2: string, 3: string, 4: CarbonInterface} the locked counter row (made when missing) and what formats its number */
    private function counter(string $type, Branch|string|null $branch, ?CarbonInterface $at, ?string $companyId): array
    {
        $config = PermissionCatalog::numberingTypes()[$type] ?? throw new InvalidArgumentException("Unknown number sequence type [{$type}].");
        $config += ['prefix' => '', 'padding' => 5, 'scope' => 'branch', 'yearly' => true];
        $tenant = app(CurrentTenant::class);
        $companyId ??= ($branch instanceof Branch ? $branch->company_id : null) ?? $tenant->companyId() ?? throw new LogicException('No company in context for number sequence.');
        $at ??= now();
        $year = $config['yearly'] ? (int) $at->format('Y') : 0;

        $branchId = null;
        $branchCode = '';
        if ($config['scope'] === 'branch') {
            $model = $branch instanceof Branch ? $branch
                : Branch::withoutGlobalScopes()->where('company_id', $companyId)->find($branch ?? $tenant->branchId());
            $model ?? throw new LogicException("Sequence [{$type}] needs a branch.");

            if ($model->company_id !== $companyId) {
                throw new LogicException('Branch belongs to another company.');
            }

            $branchId = $model->id;
            $branchCode = strtoupper($model->code);
        }

        $row = $this->lockRow($companyId, $branchId, $type, $year);

        if ($row === null) {
            $new = ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => $branchId, 'type' => $type, 'year' => $year, 'next_value' => 1];
            // MariaDB/MySQL: an ignored duplicate only shares the row lock, and two callers then wait for each other; an upsert takes it whole
            Sql::isMySql() ? DB::table('number_sequences')->upsert([$new], ['id'], ['type']) : DB::table('number_sequences')->insertOrIgnore($new);
            $row = $this->lockRow($companyId, $branchId, $type, $year);
        }

        return [$row, $config, $branchCode, $companyId, $at];
    }

    /** Next value without consuming it (display only, never use it as the real number). */
    public function peek(string $type, ?string $companyId, ?string $branchId, int $year): int
    {
        $row = DB::table('number_sequences')->forCompany($companyId)
            ->where('branch_id', $branchId)
            ->where('type', $type)->where('year', $year)->first(['next_value']);

        return (int) ($row->next_value ?? 1);
    }

    private function lockRow(string $companyId, ?string $branchId, string $type, int $year): ?object
    {
        // the expression the unique index of each database is built on
        $scope = Sql::pick("COALESCE(branch_id, '".self::NIL."')", 'branch_id_key');
        $nil = Sql::pick(self::NIL, '');

        return DB::table('number_sequences')->where('company_id', $companyId)->where('type', $type)->where('year', $year)
            ->whereRaw("{$scope} = ?", [$branchId ?? $nil])->lockForUpdate()->first(['id', 'next_value']);
    }

    private function companyCode(string $companyId): string
    {
        $c = Company::query()->whereKey($companyId)->first(['short_name', 'slug']);

        return strtoupper((string) ($c?->short_name ?: $c?->slug ?: 'IMS'));
    }
}
