<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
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
            DB::table('number_sequences')->insertOrIgnore([
                'id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => $branchId, 'type' => $type, 'year' => $year, 'next_value' => 1,
            ]);
            $row = $this->lockRow($companyId, $branchId, $type, $year);
        }

        DB::table('number_sequences')->where('id', $row->id)->forCompany($companyId)->update(['next_value' => $row->next_value + 1, 'updated_at' => now()]);

        $prefix = strtr((string) $config['prefix'], [
            '{yyyy}' => $at->format('Y'),
            '{yy}' => $at->format('y'),
            '{branch}' => $branchCode,
            '{company}' => str_contains((string) $config['prefix'], '{company}') ? $this->companyCode($companyId) : '',
        ]);

        return $prefix.str_pad((string) $row->next_value, (int) $config['padding'], '0', STR_PAD_LEFT);
    }

    /** Next value without consuming it (display only, never use it as the real number). */
    public function peek(string $type, ?string $companyId, ?string $branchId, int $year): int
    {
        $row = DB::table('number_sequences')->forCompany($companyId)
            ->whereRaw('COALESCE(branch_id, ?::uuid) = COALESCE(?::uuid, ?::uuid)', [self::NIL, $branchId, self::NIL])
            ->where('type', $type)->where('year', $year)->first(['next_value']);

        return (int) ($row->next_value ?? 1);
    }

    private function lockRow(string $companyId, ?string $branchId, string $type, int $year): ?object
    {
        return DB::selectOne(
            'SELECT id, next_value FROM number_sequences
             WHERE company_id = ? AND COALESCE(branch_id, ?::uuid) = COALESCE(?::uuid, ?::uuid) AND type = ? AND year = ?
             FOR UPDATE',
            [$companyId, self::NIL, $branchId, self::NIL, $type, $year],
        );
    }

    private function companyCode(string $companyId): string
    {
        $c = Company::query()->whereKey($companyId)->first(['short_name', 'slug']);

        return strtoupper((string) ($c?->short_name ?: $c?->slug ?: 'IMS'));
    }
}
