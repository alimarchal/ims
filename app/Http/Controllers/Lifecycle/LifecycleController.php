<?php

namespace App\Http\Controllers\Lifecycle;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lifecycle\LifecycleActionRequest;
use App\Models\Academic\Enrollment;
use App\Services\Lifecycle\LifecycleService;
use App\Services\Students\StudentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enrolment lifecycle actions (JSON; the profile modal calls them). Enrolments are found through the tenant scopes
 * (company + current branch) and the student through StudentAccess: another branch, company or teacher gets 404.
 */
class LifecycleController extends Controller
{
    public function __construct(private readonly LifecycleService $service) {}

    public function preview(LifecycleActionRequest $request, string $enrollment): JsonResponse
    {
        $e = $this->find($request, $enrollment);

        return response()->json($this->service->preview($e, (string) $request->validated('action'), $request->validated(), $request->user()));
    }

    public function apply(LifecycleActionRequest $request, string $enrollment, string $action): JsonResponse
    {
        $e = $this->find($request, $enrollment);
        $event = $this->service->apply($e, $action, $request->validated(), $request->user());
        $e->refresh();

        return response()->json([
            'ok' => true,
            'event_id' => $event->id,
            'status' => $e->status->value,
            'message' => __('Saved: the enrolment is now :status.', ['status' => __($e->status->label())]),
        ]);
    }

    private function find(Request $request, string $id): Enrollment
    {
        $e = Enrollment::query()->whereKey($id)->firstOrFail();
        StudentAccess::find($e->student_id, $request->user());

        return $e;
    }
}
