# Accounting -> core: provision the books when an institute or branch is created

**From:** accounting module · **To:** core (owner of `app/Actions/CreateCompanyWithDefaults.php`, `app/Models/{Company,Branch}.php`, providers)

## Need
Every IMS company must have an accounting company (`companies.accounting_company_id`) and every branch an accounting branch
(`branches.accounting_branch_id`) with its voucher series (CRV/BRV/CPV/BPV/JV-<code>). Accounting cannot register Eloquent
model events without editing a shared provider or model.

## Today (works without any change)
- Lazy: every `AccountingBridge` call provisions a missing company / branch first (idempotent, row-locked).
- Scheduled: `ims:accounting:provision --only-missing` every 10 minutes (`routes/console/accounting.php`).
- Manual: `php artisan ims:accounting:provision [--company=<uuid>]`.

## Request (small, optional but preferred)
After the company / branch is committed, call the bridge, e.g. in a core-owned observer or in `CreateCompanyWithDefaults`:

```php
// Company::created / Branch::created (after commit)
DB::afterCommit(fn () => app(\App\Services\Accounting\AccountingBridge::class)->provision($company->id));
```

Failures must not block onboarding: wrap in `report()` (the scheduled command heals it within 10 minutes).
