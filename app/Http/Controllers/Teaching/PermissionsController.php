<?php

namespace App\Http\Controllers\Teaching;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Access\EffectivePermissions;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;

/**
 * Per-teacher switches (enter marks, mark attendance, see contacts, see fee status). Stored as per-user permission
 * overrides: a switch that matches the role's default removes the override, otherwise a grant / deny row is written.
 * So the normal permission checks (routes, marks, attendance, profile) enforce them everywhere.
 */
class PermissionsController extends Controller
{
    public const SWITCHES = ['marks.enter', 'attendance.mark', 'teaching.contacts', 'teaching.fees'];

    public function index(Request $request, CurrentTenant $tenant): Response
    {
        $teachers = $this->teachers($request, $tenant)->orderBy('users.name')->get();

        return Inertia::render('Teaching/Permissions', [
            'switches' => self::SWITCHES,
            'teachers' => $teachers->map(fn (User $u) => [
                'uuid' => $u->uuid,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => (bool) $u->is_active,
                'values' => collect(self::SWITCHES)->mapWithKeys(fn ($p) => [$p => $u->can($p)])->all(),
                'defaults' => collect(self::SWITCHES)->mapWithKeys(fn ($p) => [$p => $this->roleGrants($u, $p)])->all(),
            ])->values()->all(),
        ]);
    }

    public function update(Request $request, CurrentTenant $tenant, string $user): JsonResponse
    {
        abort_unless(Str::isUuid($user), 404);
        $data = $request->validate(['values' => ['required', 'array'], 'values.*' => ['boolean']]);
        $values = array_intersect_key($data['values'], array_flip(self::SWITCHES));
        $model = $this->teachers($request, $tenant)->where('users.uuid', $user)->firstOrFail();
        $ids = Permission::query()->whereIn('name', self::SWITCHES)->pluck('id', 'name');
        $before = collect(self::SWITCHES)->mapWithKeys(fn ($p) => [$p => $model->can($p)])->all();

        DB::transaction(function () use ($model, $values, $ids, $request) {
            foreach ($values as $perm => $on) {
                $default = $this->roleGrants($model, $perm);
                DB::table('user_permission_overrides')->where('user_id', $model->id)->where('permission_id', $ids[$perm])->delete();
                if ((bool) $on !== $default) {
                    DB::table('user_permission_overrides')->insert([
                        'id' => (string) Str::uuid7(), 'company_id' => $model->company_id, 'user_id' => $model->id, 'permission_id' => $ids[$perm],
                        'effect' => $on ? 'grant' : 'deny', 'reason' => 'Teacher permissions', 'granted_by' => $request->user()->id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
        app(EffectivePermissions::class)->forget($model);
        $after = collect(self::SWITCHES)->mapWithKeys(fn ($p) => [$p => $model->can($p)])->all();
        app(AuditLogger::class)->log('teacher.permissions_changed', $model, ['old' => $before, 'new' => $after]);

        return response()->json(['values' => $after]);
    }

    /** Teachers of the institute the admin may manage (own branches unless branches.view_all). */
    private function teachers(Request $request, CurrentTenant $tenant)
    {
        $q = User::query()->forCompany((string) $tenant->companyId())->select('users.*')->whereHas('roles', fn ($r) => $r->where('name', 'teacher'));
        if (! $request->user()->can('branches.view_all')) {
            $mine = $tenant->accessibleBranchIds($request->user());
            $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $mine));
        }

        return $q;
    }

    private function roleGrants(User $u, string $permission): bool
    {
        return $u->getPermissionsViaRoles()->contains('name', $permission);
    }
}
