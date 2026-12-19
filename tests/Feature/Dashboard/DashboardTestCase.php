<?php

namespace Tests\Feature\Dashboard;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Core\CoreTestCase;

/** Shared fixtures: a demo institute with two branches and a small, deterministic dataset. */
abstract class DashboardTestCase extends CoreTestCase
{
    protected Company $company;

    protected Branch $main;

    protected Branch $second;

    protected function demo(int $students = 30): void
    {
        $i = $this->institute();
        $this->company = $i['company'];
        $this->main = $i['branch'];

        $seeder = new DemoSeeder;
        $seeder->companyId = $this->company->id;
        $seeder->students = $students;
        $seeder->run();

        $branches = Branch::withoutGlobalScopes()->where('company_id', $this->company->id)->orderByDesc('is_main')->orderBy('code')->get();
        $this->main = $branches[0];
        $this->second = $branches[1];
    }

    /** The shell's "All branches" mode (head office only): the stored session branch is NULL. */
    protected function allBranches(User $user): static
    {
        return $this->actingAs($user)->withSession(['current_branch_id' => null]);
    }

    protected function user(array $roles, array $branches): User
    {
        return $this->staff($this->company, $roles, $branches);
    }

    /** Sum straight from the tables, used to prove the dashboard never mixes branches. */
    protected function paymentsThisMonth(?string $branchId): string
    {
        return (string) DB::table('payments')->where('company_id', $this->company->id)->where('status', 'posted')
            ->where('received_on', '>=', now('Asia/Karachi')->startOfMonth()->toDateString())->where('received_on', '<=', now('Asia/Karachi')->toDateString())
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->sum('amount');
    }
}
