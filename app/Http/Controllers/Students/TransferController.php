<?php

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Http\Requests\Students\TransferStudentRequest;
use App\Models\Academic\Enrollment;
use App\Models\Branch;
use App\Services\Students\StudentAccess;
use App\Services\Students\StudentService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Branch transfer wizard: choose branch -> date + reason -> review. Billing reacts to StudentTransferred. */
class TransferController extends Controller
{
    public function create(Request $request, string $student): Response
    {
        $model = StudentAccess::find($student, $request->user());
        $model->load(['branch:id,name,code', 'status:id,code,label_en,label_ur']);
        $tenant = app(CurrentTenant::class);
        $branches = $tenant->withoutTenancy(fn () => Branch::query()->where('company_id', $model->company_id)->where('is_active', true)
            ->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'code', 'city', 'address']));

        $open = Enrollment::allBranches()->where('student_id', $model->id)->whereIn('status', ['active', 'frozen'])->count();

        return Inertia::render('Students/Transfer', [
            'student' => [
                'uuid' => $model->id, 'name' => $model->full_name, 'admission_no' => $model->admission_no,
                'admitted_on' => $model->admitted_on->toDateString(),
                'branch' => ['id' => $model->branch?->id, 'name' => $model->branch?->name, 'code' => $model->branch?->code],
                'open_enrolments' => $open,
            ],
            'branches' => $branches->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code, 'city' => $b->city, 'address' => $b->address,
                'current' => $b->id === $model->branch_id])->values(),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(TransferStudentRequest $request, string $student, StudentService $service): RedirectResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $data = $request->validated();
        $service->transfer($model, $data['to_branch_id'], $data['effective_on'], $data['reason'], $request->user());
        $visible = in_array($data['to_branch_id'], app(CurrentTenant::class)->accessibleBranchIds(), true)
            && app(CurrentTenant::class)->branchId() === null;

        return ($visible ? redirect()->route('students.show', $model->id) : redirect()->route('students.index'))
            ->with('success', __(':name moved to the new branch.', ['name' => $model->full_name]));
    }
}
