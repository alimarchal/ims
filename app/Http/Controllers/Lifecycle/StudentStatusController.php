<?php

namespace App\Http\Controllers\Lifecycle;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lifecycle\StudentStatusRequest;
use App\Services\Lifecycle\StudentStatusService;
use Illuminate\Http\JsonResponse;

/** "Change status" dialog (JSON) for one student or up to 200. Students outside the user's company, branch or classes are not found. */
class StudentStatusController extends Controller
{
    public function __construct(private readonly StudentStatusService $service) {}

    public function preview(StudentStatusRequest $request): JsonResponse
    {
        $ids = $request->ids() ?: $this->service->matching(array_filter($request->validated('filters') ?? [], fn ($v) => $v !== null && $v !== ''), $request->user());

        return response()->json($this->service->preview($ids, $request->validated(), $request->user()));
    }

    public function apply(StudentStatusRequest $request): JsonResponse
    {
        $ids = $request->ids();
        if ($request->validated('action') === 'drop' && count($ids) > 1 && (int) $request->validated('confirm_count') !== count($ids)) {
            throw new RuleViolation('confirm_count', __('Type the number of students to confirm.'));
        }
        if (! app()->runningUnitTests()) {
            set_time_limit(300);   // up to 200 students, each in its own transaction
        }

        return response()->json($this->service->apply($ids, $request->validated(), $request->user()));
    }
}
