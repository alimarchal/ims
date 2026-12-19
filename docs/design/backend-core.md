# Backend core: contracts for module authors

Owner: backend core. Binding together with `IMS_SPEC.md`. Everything below exists and is covered by `tests/Feature/Core`.

## 1. Registering a module (checklist)
1. `config/modules/<module>.php` (Laravel loads it as `config('modules.<module>')`):
   ```php
   return [
       'label' => ['en' => 'Fees', 'ur' => 'فیس'],
       'permissions' => [ 'fees.view' => ['en' => 'View fees', 'ur' => '...'], 'fees.revise' => [...] ],
       'roles' => [ 'accountant' => ['fees.*'], 'receptionist' => ['fees.view'] ],   // '*' and 'prefix.*' allowed
       'nav' => [ ['group' => 'fees', 'key' => 'fee-rates', 'label' => ['en' => 'Fee rates', 'ur' => '...'],
                   'href' => '/fees/rates', 'icon' => 'banknote', 'permission' => 'fees.view', 'order' => 10, 'badge' => null] ],
       'numbering' => [ 'fee_revision' => ['prefix' => 'FR-{yy}-', 'padding' => 4, 'scope' => 'company', 'yearly' => true] ], // optional
   ];
   ```
   Nav groups (max 7, fixed order): `overview, students, academics, fees, accounts, messages, settings`. Unknown group -> `settings`.
   `owner` and `super_admin` get every permission automatically (`'*'` in `core.php`).
2. Run `php artisan db:seed --class=RolesAndPermissionsSeeder` (or `ims:install`, idempotent) after adding permissions.
   `App\Support\Rbac\DefaultRoles::sync()` sets every untouched default role's grants to the manifests. Roles edited in the UI
   (Admin > Roles & permissions, `roles.is_customized`) only RECEIVE manifest grants they were never offered before (tracked in
   `role_default_grants`); an admin's removals are never undone. Institutes can also create custom roles (`roles.company_id`).
   Every permission needs an English AND Urdu label: it is shown in the role matrix.
3. `routes/<module>.php` is auto-loaded inside `web + auth + password.current` (tenant resolved). EVERY route declares
   `->middleware('permission:x.y')` and binds models by uuid (`->whereUuid('student')`). Public pages: `routes/public/<module>.php`
   (web group, `throttle:public`). JSON API: `routes/api/<module>.php` (prefix `/api`, `api` group; add `auth:sanctum` yourself).
   Scheduled tasks: `routes/console/<module>.php` (`Schedule::command(...)`).
4. Policies (optional): tenant isolation is done by the global scopes (foreign id = 404), so policies only map abilities to permissions.

## 2. Tenancy
* Models: `use BelongsToCompany` (company tables) + `BelongsToBranch` (operational tables). Scopes fail closed (no tenant = no rows).
* `App\Support\Tenancy\CurrentTenant`: `companyId()`, `branchId()` (null = all branches, only with `branches.view_all`),
  `accessibleBranchIds($user)`, `runAs($company, $branch, fn)` for jobs/seeders, `withoutTenancy(fn)` for system tasks.
* Raw queries: `DB::table('invoices as i')->forCompany()->forBranch()` (macros, fail closed).
* Current branch lives in session `current_branch_id`, validated each request by `ResolveTenant`; switch with
  `POST /branch/switch {branch_id: uuid|null}`.
* `users` is NOT scoped (login needs it): use `User::query()->forCompany($id)`. `users.id` bigint, `users.uuid` in URLs.
* Schema helpers: every tenant parent has `UNIQUE (company_id, id)`; children use composite FKs `(company_id, x_id)`.
  `companies.accounting_company_id`, `branches.accounting_branch_id` (bigint, nullable) map to the COA package.

## 3. Permissions
* `$user->can('x.y')`, `permission:` middleware and Gate all pass through `User::hasPermissionTo`, which applies
  `user_permission_overrides` (effect `grant|deny`, deny wins). Effective list: `app(EffectivePermissions::class)->names($user)`.
* Granting is never an escalation: an actor can only assign roles / grant permissions it already holds.

## 4. Shared services
| Need | API |
|---|---|
| Business rule refusal | `throw new RuleViolation('reason_code', __('Message'))` -> JSON 422 `{message, reason}`; Inertia: back + `flash.rule` (modal) |
| Document numbers | inside `DB::transaction`: `app(NumberSequenceService::class)->next('invoice')` (gapless, row lock, per company+branch+type+year). Types in `config/numbering.php` or manifest `numbering` |
| Settings | `Setting::lookup('calendar.weekly_off_days', [0])` (branch overrides company), `Setting::put($key, $value, branchId: $id)` |
| Audit | `app(AuditLogger::class)->log('fee_rate.changed', $model, ['old' => .., 'new' => ..])` (secrets masked, company/branch/IP stored) |
| Onboarding | `app(CreateCompanyWithDefaults::class)([...])`, `php artisan ims:company:create` |

Default settings keys: `calendar.weekly_off_days` ([0] = Sunday, PHP `w`), `locale.currency` (PKR), `locale.timezone` (Asia/Karachi),
`locale.date_format`, `locale.default_language`, `finance.fiscal_year_start_month` (7), `security.password_max_age_days`, `security.two_factor_required`.

## 5. Inertia shared props (exact shape)
```
auth: {user: {uuid, name, email, locale, is_platform} | null, permissions: string[], roles: string[]}
company: {name, short_name, logo_url | null} | null
branch: {current: {id, name, code} | null, accessible: [{id, name, code}], can_view_all: boolean}
nav: [{key, label: {en, ur}, items: [{key, label: {en, ur}, href, icon, permission | null, badge | null}]}]
flash: {success, error, rule: {reason, message} | null}
locale: 'en' | 'ur'      csp_nonce: string      app: {name, version, offline: true}
```
Errors on Inertia visits (403/404/429/503) render `Errors/Error` with `{status, message}`.

## 6. Core pages (Inertia components)
`Auth/Login`, `Auth/TwoFactorChallenge`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/ChangePassword {forced}`,
`Auth/TwoFactorSetup`, `Admin/Home` (fallback `dashboard` route until a dashboard module defines one), `Admin/Users/Index|Form`,
`Admin/Roles/Index|Show`, `Admin/Branches/Index|Form`, `Admin/Company/Edit`, `Admin/Settings/Edit`, `Admin/Audit/Index`.

## 7. Install / operations
`bin/install.sh` -> `php artisan ims:install` (requirements, `.env` DB + APP_KEY, migrate, roles, first institute, `storage/app/installed.json`).
Idempotent; flags `--db-*`, `--company --short-name --owner-name --owner-email --owner-password`, `--skip-company`, `--check`.
Until installed every page answers 503 with the instructions (`IMS_INSTALLED=true` forces installed, e.g. containers).
Queue, cache and session use the `database` driver (set `QUEUE_CONNECTION/CACHE_STORE/SESSION_DRIVER=database` in `.env`).

## 8. Tests
Pest on PostgreSQL. Each module folder under `tests/Feature` is bound to its base case in `tests/Pest.php` (`Tests\Feature\Core\CoreTestCase` for the Core ones), which gives you the `institute()`, `branch()`, `staff()` helpers via `$this` inside `test()` closures.
Run against your own database: `DB_CONNECTION=pgsql DB_DATABASE=<yours> vendor/bin/pest`.
Migrations must be re-runnable on `migrate:fresh`: use `CREATE OR REPLACE FUNCTION` (fresh drops tables, not functions).
