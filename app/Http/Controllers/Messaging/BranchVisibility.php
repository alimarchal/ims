<?php

namespace App\Http\Controllers\Messaging;

use App\Models\Messaging\MessageOutbox;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The outbox table has no branch scope of its own (company-level rows exist): restrict by the user's branches here. */
trait BranchVisibility
{
    protected function visibleOutbox(Request $request): Builder
    {
        $tenant = app(CurrentTenant::class);
        $user = $request->user();
        $current = $tenant->branchId();
        $q = MessageOutbox::query();

        if ($current !== null) {
            return $q->where('message_outbox.branch_id', $current);
        }

        if ($user->can('branches.view_all')) {
            return $q;
        }

        return $q->whereIn('message_outbox.branch_id', $tenant->accessibleBranchIds($user));
    }

    protected function findVisible(Request $request, MessageOutbox $message): MessageOutbox
    {
        return $this->visibleOutbox($request)->whereKey($message->getKey())->firstOrFail();
    }

    /** @return list<string> */
    protected function accessibleBranches(Request $request): array
    {
        return app(CurrentTenant::class)->accessibleBranchIds($request->user());
    }
}
