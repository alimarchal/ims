<?php

namespace Tests\Feature\Students;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Schema\SchemaTestCase;

/** Real PostgreSQL; institutes built by the onboarding action + lookups/catalogue. Students are admitted through the HTTP API. */
abstract class StudentsTestCase extends SchemaTestCase
{
    protected Company $company;

    protected Branch $main;

    protected Branch $other;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $i = $this->institute('Students Institute');
        $this->company = $i['company'];
        $this->main = $i['branch'];
        $this->owner = $i['owner'];
        $this->other = $this->branch($this->company, 'GD');
    }

    /** @param list<string> $roles @param list<Branch> $branches */
    protected function staff(array $roles, array $branches, ?Company $company = null): User
    {
        $u = new User;
        $u->forceFill([
            'name' => 'Staff '.Str::random(4), 'email' => Str::lower(Str::random(10)).'@example.test', 'password' => Hash::make('secret-123'),
            'company_id' => ($company ?? $this->company)->id, 'default_branch_id' => $branches[0]->id ?? null, 'is_active' => true, 'password_changed_at' => now(),
        ])->save();
        $u->syncBranches(array_map(fn ($b) => $b->id, $branches));
        $u->syncRoles($roles);

        return $u;
    }

    protected function payload(array $overrides = []): array
    {
        return array_replace([
            'first_name' => 'Ayesha', 'last_name' => 'Khan', 'gender' => 'female', 'dob' => '2004-05-06', 'cnic' => '82101-1234567-1',
            'admitted_on' => now()->toDateString(),
            'district_id' => DB::table('districts')->where('company_id', $this->company->id)->value('id'),
            'contacts' => [
                ['kind' => 'mobile', 'value' => '0300-1234567', 'is_primary' => true, 'sms_opt_in' => true, 'whatsapp_opt_in' => true, 'email_opt_in' => true],
                ['kind' => 'email', 'value' => 'Ayesha@Example.test', 'email_opt_in' => true],
            ],
            'guardians' => [
                ['name' => 'Muhammad Khan', 'cnic' => '82101-7654321-3', 'relationship' => 'father', 'is_primary' => true,
                    'contacts' => [['kind' => 'mobile', 'value' => '03451234567', 'whatsapp_opt_in' => true]]],
            ],
        ], $overrides);
    }

    /** Admits through the API as $user (a receptionist of the main branch by default); returns the student uuid. */
    protected function admit(array $overrides = [], ?User $user = null): string
    {
        $user ??= $this->staff(['receptionist'], [$this->main]);
        $res = $this->actingAs($user)->postJson('/students', $this->payload($overrides))->assertCreated();

        return (string) $res->json('uuid');
    }

    protected function statusId(string $code): string
    {
        return $this->idOf('student_statuses', $this->company->id, $code);
    }
}
