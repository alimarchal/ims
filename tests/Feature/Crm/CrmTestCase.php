<?php

namespace Tests\Feature\Crm;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Messaging\MessagingTestCase;

abstract class CrmTestCase extends MessagingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DefaultRoles::sync();
    }

    protected function staff(string $companyId, string $branchId, string $role): User
    {
        $u = new User;
        $u->forceFill(['name' => 'S '.Str::random(4), 'email' => Str::lower(Str::random(8)).'@example.test', 'password' => bcrypt('x'), 'company_id' => $companyId,
            'default_branch_id' => $branchId, 'is_active' => true, 'password_changed_at' => now()])->save();
        $u->syncBranches([$branchId]);
        $u->syncRoles([$role]);

        return $u;
    }

    protected function lead(Company $c, Branch $b, string $name = 'Bilal', ?string $phone = '+923001112233', string $status = 'new'): string
    {
        $id = (string) Str::uuid7();
        DB::table('leads')->insert(['id' => $id, 'company_id' => $c->id, 'branch_id' => $b->id, 'name' => $name, 'phone' => $phone, 'source' => 'walk_in', 'status' => $status,
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** @param  array<string, mixed>  $extra */
    protected function contactRow(Company $c, ?Branch $b, string $name, ?string $phone, array $extra = []): string
    {
        $id = (string) Str::uuid7();
        $consent = ($extra['whatsapp_consent'] ?? false) || ($extra['sms_consent'] ?? false) || ($extra['email_consent'] ?? false);
        DB::table('marketing_contacts')->insert($extra + ['id' => $id, 'company_id' => $c->id, 'branch_id' => $b?->id, 'name' => $name, 'phone' => $phone, 'source' => 'import',
            'consent_at' => $consent ? now() : null, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
