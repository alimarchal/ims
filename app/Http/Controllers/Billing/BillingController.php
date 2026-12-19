<?php

namespace App\Http\Controllers\Billing;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Student\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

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

    protected static function student(Student $s): array
    {
        return ['id' => $s->id, 'name' => $s->full_name, 'admission_no' => $s->admission_no];
    }
}
