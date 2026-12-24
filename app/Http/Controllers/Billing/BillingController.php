<?php

namespace App\Http\Controllers\Billing;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Student\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;

/** Shared helpers of the enrolment / billing screens. */
abstract class BillingController extends Controller
{
    protected function tenant(): CurrentTenant
    {
        return app(CurrentTenant::class);
    }

    /** The current branch; writing documents needs a concrete one ("all branches" is read-only). */
    protected function branchId(): string
    {
        return $this->tenant()->branchId()
            ?? throw new RuleViolation('branch_required', __('Pick a branch first (top bar): this document belongs to one branch.'));
    }

    protected function perPage(Request $request): int
    {
        return max(5, min(100, (int) $request->query('per_page', 25)));
    }

    /** @return array{data: list<mixed>, meta: array<string, int|null>} */
    protected function page(LengthAwarePaginator $p, callable $map): array
    {
        return [
            'data' => collect($p->items())->map($map)->values()->all(),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(),
                'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()],
        ];
    }

    /** Teachers of the institute who can work in the branch (account type teacher or role teacher). @return list<array{id: string, name: string}> */
    protected function teachers(?string $branchId): array
    {
        $companyId = $this->tenant()->companyId();
        if ($companyId === null) {
            return [];
        }

        return User::query()->forCompany($companyId)->where('is_active', true)
            ->where(fn ($q) => $q->where('account_type', 'teacher')->orWhereHas('roles', fn ($r) => $r->where('name', 'teacher')))
            ->when($branchId, fn ($q) => $q->whereHas('branches', fn ($b) => $b->where('branches.id', $branchId)))
            ->orderBy('name')->limit(200)->get(['id', 'uuid', 'name'])
            ->map(fn (User $u) => ['id' => $u->uuid, 'name' => $u->name])->all();
    }

    /** users.id of a teacher given by uuid (must be a teacher of this institute). */
    protected function teacherId(?string $uuid): ?int
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $companyId = $this->tenant()->companyId();

        return User::query()->forCompany((string) $companyId)->where('uuid', $uuid)->value('id')
            ?? throw new RuleViolation('teacher_invalid', __('The chosen teacher was not found.'));
    }

    /**
     * Branch filter options: only while "all branches" is open (inside one branch the list has one branch anyway).
     *
     * @return list<array{value: string, label: string}>
     */
    protected function branchOptions(): array
    {
        if ($this->tenant()->branchId() !== null) {
            return [];
        }

        return Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds())->orderBy('name')->get(['id', 'name'])
            ->map(fn (Branch $b) => ['value' => $b->id, 'label' => $b->name])->all();
    }

    /** @return list<array{value: string, label: string}> */
    protected function programOptions(): array
    {
        return Program::query()->orderBy('name')->get(['id', 'name'])->map(fn (Program $p) => ['value' => $p->id, 'label' => $p->name])->all();
    }

    /** Multi-value filter: "a,b" or a list. @return list<string> */
    protected static function many(mixed $v): array
    {
        return array_values(array_filter(array_map(fn ($x) => trim((string) $x), is_string($v) ? explode(',', $v) : (array) $v), fn ($x) => $x !== ''));
    }

    /** Uuids only, so a hand-typed URL never reaches the database as a bad cast. @return list<string> */
    protected static function uuids(mixed $v): array
    {
        return array_values(array_filter(self::many($v), fn ($id) => Str::isUuid($id)));
    }

    /** Date bound filter (Y-m-d; anything else is ignored). */
    protected static function dateFilter(string $name, string $column, string $op): AllowedFilter
    {
        return AllowedFilter::callback($name, fn ($q, $v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $q->whereDate($column, $op, $v) : $q);
    }

    /** Money bound filter (plain number; anything else is ignored). */
    protected static function amountFilter(string $name, string|Expression $column, string $op): AllowedFilter
    {
        return AllowedFilter::callback($name, fn ($q, $v) => is_string($v) && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v) ? $q->where($column, $op, $v) : $q);
    }

    protected static function student(Student $s): array
    {
        return ['id' => $s->id, 'name' => $s->full_name, 'admission_no' => $s->admission_no];
    }
}
