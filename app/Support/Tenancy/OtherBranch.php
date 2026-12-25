<?php

namespace App\Support\Tenancy;

use App\Models\Branch;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Students\StudentAccess;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Turns "not found" into something useful when the record exists but not in the chosen branch (used by bootstrap/app.php):
 *  - the user switched branch while the record was open: go to the list it came from;
 *  - the record is in another branch the user may work in: say which one, with a button that switches to it;
 *  - a student who left this branch but still has documents here: say so (nothing else about the student is shown).
 */
final class OtherBranch
{
    /** Session flash set by the branch switcher for the one request that follows. */
    public const SWITCHED = 'branch_switched';

    public static function redirect(Throwable $e, Request $request): ?Response
    {
        if (! $e instanceof NotFoundHttpException || ! $request->isMethod('GET') || ! $request->hasSession() || ! $request->session()->get(self::SWITCHED)) {
            return null;
        }

        // /crm/leads/{lead} -> /crm/leads, /payroll/runs/{run} -> /payroll: the nearest page above the record
        $path = Str::before((string) $request->route()?->uri(), '/{');
        $pages = collect(Route::getRoutes()->getRoutesByMethod()['GET'])->map(fn ($r) => $r->uri());
        while ($path !== '' && ! $pages->contains($path)) {
            $path = str_contains($path, '/') ? Str::beforeLast($path, '/') : '';
        }

        return redirect('/'.$path)->with('info', __('The record you had open belongs to another branch. This is the list of the chosen branch.'));
    }

    /** @return array{message: ?string, branch: ?array{id: string, name: string}} props of the error page */
    public static function explain(Throwable $e, Request $request): array
    {
        $previous = $e->getPrevious();
        if (! $previous instanceof ModelNotFoundException) {
            return ['message' => $e instanceof HttpExceptionInterface && $e->getMessage() !== '' ? $e->getMessage() : null, 'branch' => null];
        }

        $user = $request->user();
        $model = $previous->getModel();
        $ids = collect($request->route()?->originalParameters())->filter(fn ($v) => is_string($v) && Str::isUuid($v))->values();
        $none = ['message' => null, 'branch' => null]; // never the technical text of the exception
        if (! $user instanceof User || $ids->isEmpty() || ! (new $model)->hasGlobalScope(BranchScope::class)) {
            return $none;
        }

        $branchId = $model::query()->withoutGlobalScope(BranchScope::class)->whereKey($ids->all())->value('branch_id');
        $tenant = app(CurrentTenant::class);
        if ($branchId !== null && $branchId !== $tenant->branchId() && in_array($branchId, $tenant->accessibleBranchIds($user), true)) {
            $branch = Branch::query()->findOrFail($branchId);

            return ['message' => __('This record belongs to :branch. Switch to that branch to open it.', ['branch' => $branch->name]), 'branch' => ['id' => $branch->id, 'name' => $branch->name]];
        }

        return $model === Student::class ? ['message' => StudentAccess::leftMessage($ids[0], $user), 'branch' => null] : $none;
    }
}
