<?php

namespace App\Http\Controllers\Admin;

use App\Http\Middleware\ResolveTenant;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\OtherBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** POST /branch/switch {branch_id: uuid | null}. null = "all branches" (needs branches.view_all). */
class BranchSwitchController extends AdminController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['present', 'nullable', 'uuid']]);
        $user = $this->actor($request);
        $target = $data['branch_id'];

        if ($target === null ? ! $user->can('branches.view_all') : ! in_array($target, $this->tenant()->accessibleBranchIds($user), true)) {
            throw ValidationException::withMessages(['branch_id' => __('You do not have access to this branch.')]);
        }

        $request->session()->put(ResolveTenant::SESSION_BRANCH, $target);
        app(AuditLogger::class)->log('branch.switched', null, ['branch_id' => $target]);

        return back(303)->with(OtherBranch::SWITCHED, true);
    }
}
