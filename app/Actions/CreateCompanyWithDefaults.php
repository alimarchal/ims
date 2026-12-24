<?php

namespace App\Actions;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Rbac\DefaultRoles;
use App\Support\Tenancy\CurrentTenant;
use Database\Seeders\LookupSeeder;
use Database\Seeders\TechnicalCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Onboards one institute in ONE transaction: company, head-office branch, owner user (role owner, all branches),
 * default settings (PKR, Asia/Karachi, Sunday off, July fiscal year) and the form lists (LookupSeeder). Accounting books are provisioned later by the
 * accounting module (listens for nothing here: it reads companies.accounting_company_id IS NULL).
 *
 * @param array{name:string, short_name?:?string, slug?:?string, phone?:?string, email?:?string, address?:?string, city?:?string,
 *   branch_name?:?string, branch_code?:?string, owner_name:string, owner_email:string, owner_password:string,
 *   owner_password_is_temporary?:bool, with_catalog?:bool} $data
 *   with_catalog: also load the DEMO technical course catalogue (Database\Seeders\TechnicalCatalogSeeder), off by default
 * @return array{company: Company, branch: Branch, owner: User}
 */
class CreateCompanyWithDefaults
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    public function __invoke(array $data): array
    {
        $email = strtolower(trim($data['owner_email']));

        if (User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['owner_email' => 'A user with this e-mail already exists.']);
        }

        $slug = Str::slug($data['slug'] ?? $data['short_name'] ?? $data['name']) ?: 'institute';
        if (Company::withTrashed()->whereRaw('lower(slug) = ?', [$slug])->exists()) {
            throw ValidationException::withMessages(['slug' => 'An institute with this short name already exists.']);
        }

        DefaultRoles::sync();
        $defaults = config('ims.defaults');

        $created = DB::transaction(fn () => $this->tenant->withoutTenancy(function () use ($data, $email, $slug, $defaults) {
            $company = new Company;
            $company->forceFill([
                'name' => $data['name'],
                'short_name' => $data['short_name'] ?? null,
                'slug' => $slug,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'country' => $defaults['country'],
                'currency' => $defaults['currency'],
                'timezone' => $defaults['timezone'],
                'locale' => $defaults['locale'],
            ])->save();

            $branch = new Branch;
            $branch->forceFill([
                'company_id' => $company->id,
                'code' => strtoupper($data['branch_code'] ?? 'HO'),
                'name' => $data['branch_name'] ?? 'Head Office',
                'city' => $data['city'] ?? null,
                'is_main' => true,
                'is_active' => true,
            ])->save();

            $owner = new User;
            $owner->forceFill([
                'name' => $data['owner_name'],
                'email' => $email,
                'password' => Hash::make($data['owner_password']),
                'company_id' => $company->id,
                'default_branch_id' => $branch->id,
                'is_active' => true,
                'account_type' => 'staff',
                'locale' => $defaults['locale'],
                'password_changed_at' => ($data['owner_password_is_temporary'] ?? false) ? null : now(),
                'email_verified_at' => now(),
            ])->save();

            $owner->grantBranches([$branch->id]);
            $owner->assignRole('owner');

            foreach ($defaults['settings'] as $key => $value) {
                Setting::put($key, $value, companyId: $company->id);
            }

            LookupSeeder::seedFor($company->id); // form lists: districts, qualifications, networks, statuses ...

            app(AuditLogger::class)->log('company.created', $company, ['owner' => $email], companyId: $company->id);

            return ['company' => $company, 'branch' => $branch, 'owner' => $owner];
        }));

        if ($data['with_catalog'] ?? false) {
            TechnicalCatalogSeeder::seedFor($created['company']->id);
        }

        return $created;
    }
}
