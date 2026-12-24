<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Rbac\RoleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/**
 * Roles & permissions manager: list, create custom role (optionally cloned), permission matrix per module, rename/delete custom roles.
 * All rules (protected roles, no escalation, shared default roles) live in RoleManager.
 */
class RoleController extends AdminController
{
    public function __construct(private readonly RoleManager $roles) {}

    public function index(Request $request): Response
    {
        $companyId = $this->companyId();
        $actor = $this->actor($request);
        $counts = DB::table('model_has_roles as mr')->join('users as u', 'u.id', '=', 'mr.model_id')
            ->where('mr.model_type', (new User)->getMorphClass())->where('u.company_id', $companyId)->whereNull('u.deleted_at')
            ->groupBy('mr.role_id')->selectRaw('mr.role_id, count(*) as n')->pluck('n', 'role_id');

        $order = array_flip(PermissionCatalog::ROLES);
        $roles = RoleManager::visibleQuery($companyId)->withCount('permissions')->get()
            ->sortBy(fn (Role $r) => [$r->getAttribute('company_id') === null ? 0 : 1, $order[$r->name] ?? 99, RoleManager::label($r)['en']])
            ->map(fn (Role $r) => [
                'name' => $r->name,
                'label' => RoleManager::label($r),
                'description' => $r->getAttribute('description'),
                'is_default' => RoleManager::isDefault($r),
                'is_protected' => RoleManager::isProtected($r),
                'is_customized' => (bool) $r->getAttribute('is_customized'),
                'editable' => $this->roles->canEdit($actor, $r),
                'permissions_count' => RoleManager::isProtected($r) ? count(PermissionCatalog::names()) : $r->permissions_count,
                'users_count' => (int) ($counts[$r->id] ?? 0),
            ])->values();

        return Inertia::render('Admin/Roles/Index', [
            'roles' => $roles,
            'permissions_total' => count(PermissionCatalog::names()),
            'can' => ['manage' => $actor->can('roles.manage')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = $this->companyId();
        $data = $request->validate([
            'label_en' => ['required', 'string', 'min:2', 'max:100'],
            'label_ur' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'clone_from' => ['nullable', 'string', Rule::in(RoleManager::visibleQuery($companyId)->pluck('name')->all())],
        ]);

        if ($this->nameTaken($data['label_en'])) {
            return back(303)->withErrors(['label_en' => __('A role with this name already exists.')]);
        }

        $role = $this->roles->create($this->actor($request), $companyId, $data);

        return redirect()->route('admin.roles.show', $role->name)->with('success', __('Role created. Now choose what it may do.'));
    }

    public function show(Request $request, string $role): Response
    {
        $actor = $this->actor($request);
        $model = $this->find($role);
        $protected = RoleManager::isProtected($model);
        $granted = array_flip($model->permissions()->pluck('name')->all());
        $mine = array_flip($this->roles->actorPermissions($actor));

        $modules = [];
        foreach (PermissionCatalog::permissions() as $name => $meta) {
            $modules[$meta['module']][] = [
                'name' => $name,
                'label' => $meta['label'],
                'granted' => $protected || isset($granted[$name]),
                'grantable' => isset($mine[$name]),
            ];
        }

        $editable = $this->roles->canEdit($actor, $model);

        return Inertia::render('Admin/Roles/Show', [
            'role' => [
                'name' => $model->name,
                'label' => RoleManager::label($model),
                'label_en' => $model->getAttribute('label_en'),
                'label_ur' => $model->getAttribute('label_ur'),
                'description' => $model->getAttribute('description'),
                'is_default' => RoleManager::isDefault($model),
                'is_protected' => $protected,
                'is_customized' => (bool) $model->getAttribute('is_customized'),
                'users_count' => DB::table('model_has_roles as mr')->join('users as u', 'u.id', '=', 'mr.model_id')
                    ->where('mr.role_id', $model->id)->where('mr.model_type', (new User)->getMorphClass())
                    ->where('u.company_id', $this->companyId())->whereNull('u.deleted_at')->count(),
            ],
            'modules' => collect($modules)->map(fn ($perms, $key) => [
                'key' => $key,
                'label' => config("modules.{$key}.label", ['en' => ucfirst($key), 'ur' => ucfirst($key)]),
                'permissions' => $perms,
            ])->sortBy(fn ($m) => $m['label']['en'])->values(),
            'editable' => $editable,
            'reason' => $editable ? null : ($protected ? 'protected' : (! $actor->can('roles.manage') ? 'no_permission' : 'shared')),
        ]);
    }

    public function updatePermissions(Request $request, string $role): RedirectResponse
    {
        $model = $this->find($role);
        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::names())],
        ]);

        $diff = $this->roles->syncPermissions($this->actor($request), $model, $data['permissions']);

        return back(303)->with('success', $diff['added'] === [] && $diff['removed'] === []
            ? __('Nothing changed.')
            : __('Role saved: :a added, :r removed.', ['a' => count($diff['added']), 'r' => count($diff['removed'])]));
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $model = $this->find($role);
        $data = $request->validate([
            'label_en' => ['required', 'string', 'min:2', 'max:100'],
            'label_ur' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        if ($this->nameTaken($data['label_en'], $model)) {
            return back(303)->withErrors(['label_en' => __('A role with this name already exists.')]);
        }

        $this->roles->rename($this->actor($request), $model, $data);

        return back(303)->with('success', __('Role saved.'));
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        $this->roles->delete($this->actor($request), $this->find($role));

        return redirect()->route('admin.roles.index')->with('success', __('Role deleted.'));
    }

    private function nameTaken(string $name, ?Role $except = null): bool
    {
        return RoleManager::visibleQuery($this->companyId())->get()
            ->contains(fn (Role $r) => ! $r->is($except) && strcasecmp(RoleManager::label($r)['en'], trim($name)) === 0);
    }

    /** A role visible to the current institute (platform roles and other institutes' custom roles = 404). */
    private function find(string $name): Role
    {
        return RoleManager::visibleQuery($this->companyId())->where('name', $name)->firstOrFail();
    }
}
