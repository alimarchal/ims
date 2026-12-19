<?php

namespace Tests\Feature\Core;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Helpers for core tests: real PostgreSQL, institutes built through the production onboarding action. */
abstract class CoreTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.testing.ensure_pages_exist' => false]);
    }

    /** @return array{company: Company, branch: Branch, owner: User} */
    protected function institute(string $name = 'Alpha Institute', ?string $short = null): array
    {
        $short ??= strtoupper(Str::substr(Str::slug($name, ''), 0, 5)).random_int(10, 99);

        return app(CreateCompanyWithDefaults::class)([
            'name' => $name,
            'short_name' => $short,
            'owner_name' => $name.' Owner',
            'owner_email' => Str::lower($short).'.owner@example.test',
            'owner_password' => 'secret-123',
        ]);
    }

    protected function branch(Company $company, string $code, string $name = 'Branch'): Branch
    {
        return app(CurrentTenant::class)->withoutTenancy(function () use ($company, $code, $name) {
            $b = new Branch;
            $b->forceFill(['company_id' => $company->id, 'code' => $code, 'name' => $name.' '.$code, 'is_main' => false, 'is_active' => true])->save();

            return $b;
        });
    }

    /** @param list<string> $roles @param list<Branch> $branches */
    protected function staff(Company $company, array $roles, array $branches, ?string $email = null): User
    {
        $u = new User;
        $u->forceFill([
            'name' => 'Staff '.Str::random(4),
            'email' => $email ?? Str::lower(Str::random(8)).'@example.test',
            'password' => Hash::make('secret-123'),
            'company_id' => $company->id,
            'default_branch_id' => $branches[0]->id ?? null,
            'is_active' => true,
            'password_changed_at' => now(),
        ])->save();
        $u->syncBranches(array_map(fn ($b) => $b->id, $branches));
        $u->syncRoles($roles);

        return $u;
    }
}
