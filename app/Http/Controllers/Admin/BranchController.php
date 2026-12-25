<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Sql;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends AdminController
{
    public function index(Request $request): Response
    {
        $q = is_string($v = $request->query('filter')['q'] ?? null) ? addcslashes(trim($v), '\\%_') : '';
        $status = $request->query('filter')['status'] ?? null;

        $branches = $this->visible($request)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', Sql::ilike(), "%{$q}%")->orWhere('code', Sql::ilike(), "%{$q}%")->orWhere('city', Sql::ilike(), "%{$q}%")))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($b) => $b->where('is_active', $status === 'active'))
            ->withCount('users')
            ->orderByDesc('is_main')->orderBy('name')
            ->get(['id', 'code', 'name', 'city', 'phone', 'is_main', 'is_active']);

        return Inertia::render('Admin/Branches/Index', [
            'branches' => $branches,
            'can' => ['create' => $request->user()->can('branches.create'), 'update' => $request->user()->can('branches.update')],
        ]);
    }

    /** The page gets the branch as `record`: the shared prop `branch` feeds the menu and the branch switcher. */
    public function create(): Response
    {
        return Inertia::render('Admin/Branches/Form', ['record' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $branch = DB::transaction(function () use ($data, $request) {
            $branch = new Branch;
            $branch->forceFill($data + ['company_id' => $this->companyId(), 'is_main' => false])->save();
            // the creator can work in the new branch straight away
            $request->user()->grantBranches([$branch->id]);
            app(AuditLogger::class)->log('branch.created', $branch, $data);

            return $branch;
        });

        return redirect()->route('admin.branches.index')->with('success', __('Branch :name created.', ['name' => $branch->name]));
    }

    public function edit(Request $request, Branch $branch): Response
    {
        $this->ensureVisible($request, $branch);

        return Inertia::render('Admin/Branches/Form', [
            'record' => $branch->only(['id', 'code', 'name', 'phone', 'email', 'address', 'city', 'is_main', 'is_active']),
        ]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $this->ensureVisible($request, $branch);
        $data = $this->validated($request, $branch);

        if ($branch->is_main && ($data['is_active'] ?? true) === false) {
            throw new RuleViolation('main_branch_inactive', __('The head-office branch cannot be deactivated.'));
        }

        $before = $branch->only(array_keys($data));
        $branch->forceFill($data)->save();
        app(AuditLogger::class)->log('branch.updated', $branch, ['old' => $before, 'new' => $data]);

        return redirect()->route('admin.branches.index')->with('success', __('Branch saved.'));
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        $companyId = $this->companyId();

        Normalize::request($request, ['phone' => 'phone', 'email' => 'email', 'code' => 'code', 'name' => 'text']);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('branches', 'code')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($branch?->id)],
            'name' => ['required', 'string', 'max:150'],
            'phone' => Fields::phone(),
            'email' => Fields::email(),
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['code'] = strtoupper($data['code']);

        return $data;
    }

    private function visible(Request $request)
    {
        $user = $request->user();

        return Branch::query()->when(! $user->can('branches.view_all'), fn ($q) => $q->whereIn('id', $this->tenant()->accessibleBranchIds($user)));
    }

    private function ensureVisible(Request $request, Branch $branch): void
    {
        if (! $request->user()->can('branches.view_all') && ! in_array($branch->id, $this->tenant()->accessibleBranchIds($request->user()), true)) {
            abort(404);
        }
    }
}
