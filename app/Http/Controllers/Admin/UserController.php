<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Services\Access\EffectivePermissions;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditTrail;
use App\Support\Database\Sql;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Rbac\RoleManager;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Staff users of the current institute. A user without branches.view_all only sees (and edits) users who share one of their branches.
 * Role / branch / per-user permission changes need users.manage_access and can never exceed the actor's own permissions.
 */
class UserController extends AdminController
{
    /** Input canonicalised before validation: E.164 mobile, lower-case e-mail. */
    private const NORMALIZE = ['phone' => 'mobile', 'email' => 'email', 'name' => 'text'];

    public function index(Request $request): Response
    {
        $users = QueryBuilder::for($this->visibleUsers($request))
            ->allowedFilters([
                // a comma in the text arrives as an array (Spatie splits filter values)
                AllowedFilter::callback('q', fn ($q, $v) => ($v = implode(',', (array) $v)) === '' ? $q : $q->where(fn ($w) => $w->where('users.name', Sql::ilike(), '%'.$v.'%')->orWhere('users.email', Sql::ilike(), '%'.$v.'%')->orWhere('users.phone', Sql::ilike(), '%'.$v.'%'))),
                AllowedFilter::callback('role', fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->whereIn('name', (array) $v))),
                AllowedFilter::callback('branch', fn ($q, $v) => $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', array_filter((array) $v, fn ($id) => Str::isUuid($id))))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->where('users.is_active', $v === 'active')),
                AllowedFilter::callback('login_from', fn ($q, $v) => $this->loginDay($q, '>=', $v)),
                AllowedFilter::callback('login_to', fn ($q, $v) => $this->loginDay($q, '<=', $v)),
            ])
            ->allowedSorts(['name', 'email', AllowedSort::callback('last_login_at', fn ($q, bool $desc) => $q->orderByRaw(Sql::order('users.last_login_at', $desc))), 'created_at'])
            ->defaultSort('name')->orderBy('users.id')
            ->with(['roles:id,name', 'branches:id,name,code'])
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Admin/Users/Index', [
            'users' => [
                'data' => collect($users->items())->map(fn (User $u) => $this->row($u))->all(),
                'meta' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'per_page' => $users->perPage(),
                    'total' => $users->total(), 'from' => $users->firstItem(), 'to' => $users->lastItem()],
            ],
            'options' => $this->options($request),
            'can' => [
                'create' => $request->user()->can('users.create'),
                'update' => $request->user()->can('users.update'),
                'manage_access' => $request->user()->can('users.manage_access'),
            ],
        ]);
    }

    /** Last sign-in compared as a calendar day of the institute. */
    private function loginDay($query, string $operator, mixed $day): void
    {
        if (is_string($day) && preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $day)) {
            $start = CarbonImmutable::parse($day, app(AuditTrail::class)->timezone())->startOfDay();
            $operator === '>=' ? $query->where('users.last_login_at', '>=', $start->setTimezone(config('app.timezone'))) : $query->where('users.last_login_at', '<', $start->addDay()->setTimezone(config('app.timezone')));
        }
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Users/Form', ['user' => null, 'default_locale' => Setting::lookup('locale.default_language', 'en'), 'options' => $this->options($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        Normalize::request($request, self::NORMALIZE);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [...Fields::email(required: true), Rule::unique('users', 'email')],
            'phone' => Fields::mobile(),
            'locale' => ['nullable', 'in:en,ur'],
            'account_type' => ['nullable', 'in:staff,teacher'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($this->assignableRoles($actor))],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['uuid', Rule::in($this->tenant()->accessibleBranchIds($actor))],
            'default_branch_id' => ['nullable', 'uuid'],
        ]);

        $temporary = $data['password'] ?? Str::password(12, symbols: false);

        $user = DB::transaction(function () use ($data, $temporary) {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'locale' => $data['locale'] ?? Setting::lookup('locale.default_language', 'en'),
                'account_type' => $data['account_type'] ?? 'staff',
                'password' => Hash::make($temporary),
                'company_id' => $this->companyId(),
                'default_branch_id' => in_array($data['default_branch_id'] ?? null, $data['branch_ids'], true) ? $data['default_branch_id'] : $data['branch_ids'][0],
                'is_active' => true,
                'password_changed_at' => null, // must change at first sign-in
            ])->save();
            $user->syncBranches($data['branch_ids']);
            $user->syncRoles($data['roles']);
            app(AuditLogger::class)->log('user.created', $user, ['roles' => $data['roles'], 'branch_ids' => $data['branch_ids']]);

            return $user;
        });

        return redirect()->route('admin.users.edit', $user)
            ->with('success', __('User created.'))
            ->with('temporary_password', $data['password'] ?? null ? null : $temporary);
    }

    public function edit(Request $request, string $user): Response
    {
        $model = $this->findUser($request, $user);
        $model->load(['roles:id,name', 'branches:id,name,code']);
        $overrides = DB::table('user_permission_overrides as o')->join('permissions as p', 'p.id', '=', 'o.permission_id')
            ->where('o.user_id', $model->id)->forCompany()->orderBy('p.name')->get(['p.name as permission', 'o.effect', 'o.reason']);

        return Inertia::render('Admin/Users/Form', [
            'user' => $this->row($model) + [
                'default_branch_id' => $model->default_branch_id,
                'account_type' => $model->account_type,
                'locale' => $model->locale,
                'two_factor' => $model->hasTwoFactorEnabled(),
                'overrides' => $overrides,
                'effective_permissions' => app(EffectivePermissions::class)->names($model),
                'explain' => $this->explain($model),
            ],
            'options' => $this->options($request, $model),
            'can' => [
                'update' => $request->user()->can('users.update') && ! $this->outranks($request, $model),
                'access' => $request->user()->can('users.manage_access') && ! $this->outranks($request, $model),
            ],
            'temporary_password' => session('temporary_password'),
        ]);
    }

    public function update(Request $request, string $user): RedirectResponse
    {
        $model = $this->editableUser($request, $user);
        Normalize::request($request, self::NORMALIZE);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [...Fields::email(required: true), Rule::unique('users', 'email')->ignore($model->id)],
            'phone' => Fields::mobile(),
            'locale' => ['nullable', 'in:en,ur'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (($data['is_active'] ?? true) === false && $model->is($request->user())) {
            throw new RuleViolation('cannot_disable_self', __('You cannot deactivate your own account.'));
        }

        if (($data['is_active'] ?? true) === false && $model->hasRole('owner') && $this->ownerCount() <= 1) {
            throw new RuleViolation('last_owner', __('The last owner of the institute cannot be deactivated.'));
        }

        $before = $model->only(['name', 'email', 'phone', 'locale', 'is_active']);
        $model->forceFill(['email' => strtolower($data['email'])] + $data)->save();
        app(AuditLogger::class)->log('user.updated', $model, ['old' => $before, 'new' => $model->only(array_keys($before))]);

        return back(303)->with('success', __('User saved.'));
    }

    public function resetPassword(Request $request, string $user): RedirectResponse
    {
        $model = $this->editableUser($request, $user);
        $temporary = Str::password(12, symbols: false);
        $model->forceFill(['password' => Hash::make($temporary), 'password_changed_at' => null, 'remember_token' => Str::random(60)])->save();
        app(AuditLogger::class)->log('user.password_reset', $model);

        return back(303)->with('success', __('Temporary password created.'))->with('temporary_password', $temporary);
    }

    /** Roles, branches and per-user grant/deny overrides in one atomic change. */
    public function updateAccess(Request $request, string $user): RedirectResponse
    {
        $actor = $request->user();
        $model = $this->editableUser($request, $user);
        $mine = app(EffectivePermissions::class)->names($actor);

        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($this->rolesFor($actor, $model))],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['uuid', Rule::in($this->tenant()->accessibleBranchIds($actor))],
            'default_branch_id' => ['nullable', 'uuid'],
            'overrides' => ['array'],
            'overrides.*.permission' => ['required', 'string', 'distinct', Rule::in(PermissionCatalog::names())],
            'overrides.*.effect' => ['required', 'in:grant,deny'],
            'overrides.*.reason' => ['nullable', 'string', 'max:255'],
        ], ['overrides.*.permission.distinct' => __('This permission is in the list twice.')]);

        foreach ($data['overrides'] ?? [] as $o) {
            if ($o['effect'] === 'grant' && ! in_array($o['permission'], $mine, true)) {
                throw new RuleViolation('grant_exceeds_own', __('You can only grant permissions you have yourself (:p).', ['p' => $o['permission']]));
            }
        }

        if ($model->hasRole('owner') && ! in_array('owner', $data['roles'], true) && $this->ownerCount() <= 1) {
            throw new RuleViolation('last_owner', __('The institute must keep at least one owner.'));
        }

        // branches the actor cannot see stay as they are (a branch manager cannot remove head-office assignments)
        $actorBranches = $this->tenant()->accessibleBranchIds($actor);
        $kept = $model->branches()->pluck('branches.id')->diff($actorBranches)->all();
        $branchIds = array_values(array_unique([...$data['branch_ids'], ...$kept]));

        DB::transaction(function () use ($model, $data, $branchIds, $actor) {
            $before = ['roles' => $model->getRoleNames()->all(), 'branch_ids' => $model->branches()->pluck('branches.id')->all()];
            $model->syncRoles($data['roles']);
            $model->syncBranches($branchIds);
            $model->forceFill(['default_branch_id' => in_array($data['default_branch_id'] ?? null, $branchIds, true) ? $data['default_branch_id'] : $branchIds[0]])->save();

            DB::table('user_permission_overrides')->where('user_id', $model->id)->delete();
            $ids = Permission::query()->whereIn('name', array_column($data['overrides'] ?? [], 'permission'))->pluck('id', 'name');
            foreach ($data['overrides'] ?? [] as $o) {
                DB::table('user_permission_overrides')->insert([
                    'id' => (string) Str::uuid7(), 'company_id' => $model->company_id, 'user_id' => $model->id,
                    'permission_id' => $ids[$o['permission']], 'effect' => $o['effect'], 'reason' => $o['reason'] ?? null,
                    'granted_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            app(EffectivePermissions::class)->forget($model);
            app(AuditLogger::class)->log('user.access_changed', $model, [
                'old' => $before, 'new' => ['roles' => $data['roles'], 'branch_ids' => $branchIds, 'overrides' => $data['overrides'] ?? []],
            ]);
        });

        return back(303)->with('success', __('Access saved.'));
    }

    /** Roles the actor may hand out, plus the ones this user already has: keeping a role is not giving it. @return list<string> */
    private function rolesFor(User $actor, ?User $user): array
    {
        return array_values(array_unique([...$this->assignableRoles($actor), ...($user?->getRoleNames()->all() ?? [])]));
    }

    /** Resolve a user of the current institute by uuid; outside the actor's company or branches = 404. */
    private function findUser(Request $request, string $uuid): User
    {
        abort_unless(Str::isUuid($uuid), 404);

        return $this->visibleUsers($request)->where('users.uuid', $uuid)->firstOrFail();
    }

    /** findUser() for changes: nobody edits, disables or resets the password of a person who may administer more than they may. */
    private function editableUser(Request $request, string $uuid): User
    {
        $model = $this->findUser($request, $uuid);

        if ($this->outranks($request, $model)) {
            throw new RuleViolation('user_outranks_you', __('This person has more administration rights than you. Ask the owner to change this account.'));
        }

        return $model;
    }

    /** Has $user administration permissions (users, roles, branches, settings ...) the signed-in person does not have? */
    private function outranks(Request $request, User $user): bool
    {
        $admin = array_keys(array_filter(PermissionCatalog::permissions(), fn ($p) => $p['module'] === 'core'));
        $names = fn (User $u) => array_intersect(app(EffectivePermissions::class)->names($u), $admin);

        return ! $user->is($request->user()) && array_diff($names($user), $names($request->user())) !== [];
    }

    private function visibleUsers(Request $request)
    {
        $actor = $request->user();
        $query = User::query()->forCompany($this->companyId())->select('users.*');

        if (! $actor->can('branches.view_all')) {
            $mine = $this->tenant()->accessibleBranchIds($actor);
            $query->where(fn ($q) => $q->whereKey($actor->id)->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $mine)));
        }

        return $query;
    }

    /**
     * Why the user has (or lacks) each permission: the roles that grant it and the per-user override. Feeds the
     * "effective permissions" drawer. @return list<array{permission:string, module:string, roles:list<string>, override:?string, effective:bool}>
     */
    private function explain(User $user): array
    {
        $viaRoles = [];
        foreach ($user->roles()->with('permissions:id,name')->get() as $role) {
            foreach ($role->permissions as $p) {
                $viaRoles[$p->name][] = $role->name;
            }
        }
        $direct = $user->getDirectPermissions()->pluck('name')->flip();
        $overrides = app(EffectivePermissions::class)->overrides($user);
        $effective = array_flip(app(EffectivePermissions::class)->names($user));

        $out = [];
        foreach (PermissionCatalog::permissions() as $name => $meta) {
            $out[] = [
                'permission' => $name,
                'module' => $meta['module'],
                'roles' => $viaRoles[$name] ?? [],
                'direct' => isset($direct[$name]),
                'override' => $overrides[$name] ?? null,
                'effective' => isset($effective[$name]),
            ];
        }

        return $out;
    }

    private function ownerCount(): int
    {
        return User::query()->forCompany($this->companyId())->where('is_active', true)->role('owner')->count();
    }

    private function row(User $u): array
    {
        return [
            'uuid' => $u->uuid,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'is_active' => $u->is_active,
            'roles' => $u->roles->pluck('name')->values()->all(),
            'branches' => $u->branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code])->values()->all(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
        ];
    }

    private function options(Request $request, ?User $user = null): array
    {
        $actor = $request->user();
        $ids = $this->tenant()->accessibleBranchIds($actor);

        return [
            'roles' => RoleManager::visibleQuery($this->tenant()->companyId())->whereIn('name', $this->rolesFor($actor, $user))->get()
                ->map(fn (Role $r) => ['value' => $r->name, 'label' => RoleManager::label($r), 'description' => $r->getAttribute('description')])->values(),
            'modules' => collect(PermissionCatalog::modules())->map(fn ($m, $k) => (array) ($m['label'] ?? ['en' => ucfirst($k), 'ur' => ucfirst($k)])),
            'role_labels' => RoleManager::visibleQuery($this->tenant()->companyId())->get()->mapWithKeys(fn (Role $r) => [$r->name => RoleManager::label($r)]),
            'branches' => Branch::query()->whereIn('id', $ids)->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'code']),
            'permissions' => collect(PermissionCatalog::permissions())->map(fn ($m, $n) => ['name' => $n, 'module' => $m['module'], 'label' => $m['label']])->values(),
        ];
    }
}
