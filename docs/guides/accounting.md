# Accounting guide

The books are kept by the owner's package **alimarchal/laravel-chart-of-accounts** (v3.9, stable). IMS never calls the package
directly: `App\Services\Accounting\AccountingBridge` is the only caller, and every call runs inside the institute's accounting
company and the IMS branch's accounting branch.

## For the accountant (screens)

Menu: one **Accounts** group with five entries, each shown only with its permission: Accounting (home), Money in / out
(tabs: money in, money out, cash ⇄ bank, journal voucher), Vouchers, Financial reports, Chart & months (periods are a button on
the chart page).

| Screen | Where | Who |
|---|---|---|
| Accounting home: cash, bank, fees receivable, this month's income / expenses / net, 6-month trend, recent vouchers, branch comparison (head office) | Accounts › Accounting | `accounting.view` |
| **Money in** (tuition, admission, exam, other) / **Money out** (rent, electricity, internet, teacher share, salaries, stationery, maintenance, marketing, other): amount, date, cash or bank, description; reference and a bill photo / PDF optional | Accounts › Money in / Money out | `accounting.entries.create` |
| Cash ⇄ bank (bank deposit or cash withdrawal) | Accounting home › Cash ⇄ bank | `accounting.entries.create` |
| Journal voucher (any balanced debit / credit, posting accounts only, never control accounts) | Accounting home › Journal voucher | `accounting.vouchers.create` |
| Vouchers: search, Filters (branch, dates, type, source), voucher detail, A4 print / PDF, attachments, **Reverse** (manual vouchers only, with a reason) | Accounts › Vouchers | `accounting.view`, reverse = `accounting.vouchers.reverse` |
| Reports: trial balance, income statement, balance sheet, cash book, bank book, general ledger, receivables ageing. Filters (branch, dates, account) behind the Filters button; CSV, PDF and print | Accounts › Financial reports | `accounting.reports.view` |
| Chart of accounts with balances; add an account under a group (code optional = next free code) | Accounts › Chart of accounts | view = `accounting.view`, add = `accounting.chart.manage` |
| Accounting months: close (no more postings, fees included) / reopen with a reason | Accounts › Accounting months | `accounting.periods.manage` |

Fee invoices and receipts are posted **automatically** from Billing; they cannot be reversed here. Correct them in Billing
(void the invoice / receipt, or refund) and the ledger follows.

Every form carries a one-time key: pressing Save twice (or a slow network retry) never creates a second voucher.

## Roles (defaults, `config/modules/accounting.php`)

| Role | Permissions |
|---|---|
| head_office_admin, owner | all, including `accounting.consolidated.view` (all branches + comparison) and `accounting.periods.manage` |
| accountant | view, entries, journal vouchers, reverse, reports, chart (own branch) |
| branch_manager | view + reports (own branch) |
| receptionist, teacher, certificate_officer, viewer | none |

## Branch isolation

`App\Services\Accounting\AccountingScope` decides which branches a request may read or post to:
consolidated users (`accounting.consolidated.view` **and** `branches.view_all`) see every branch and "All branches";
everyone else sees only the branch selected in the top bar (or their assigned branch). Anything outside the scope answers
**404** (vouchers by number, attachments, `?branch=` / `filter[branch]=`, posting with another `branch_id`, reversing).
Every journal entry, fee document and receipt carries its accounting branch; reports run with the package's branch filter
(`CurrentBranch`) and the voucher list / receivables ageing add an explicit branch filter.
A user without any branch gets 404 on every accounting screen. The package's own switch for this, `accounting.branches.require_assignment`,
stays **off**: it reads the package table `accounting_branch_user`, which IMS does not use, so it would hide the books from everyone.
Proof: `tests/Feature/Accounting/BranchIsolationTest.php`.

## How billing reaches the ledger

`App\Listeners\Accounting\PostBillingToLedger` (queued, after commit, 5 tries) handles `InvoiceIssued`, `InvoiceRepriced`,
`InvoiceVoided`, `PaymentPosted`, `PaymentVoided`, `CreditApplied`, `RefundIssued`. Each handler *converges* the ledger to the
IMS document under a per-document advisory lock, so duplicates, retries and out-of-order events are harmless
(`acc_postings.idempotency_key`).

| IMS | Ledger |
|---|---|
| Student | Party `STU-<admission no>` (primary mobile / email), receivable 1104 (`acc_student_parties`) |
| Invoice issued | Party invoice: Dr 1104 / Cr income by fee type (tuition 4101, admission 4102, exam 4103, diploma 4110, material 4111, fine 4202, other 4205) |
| Advance moves with a student to another branch | Old branch: Dr 1104 / Cr 2108, Dr 2108 / Cr 1190. New branch: receipt Dr 1190 / Cr 1104 |
| Late fee waived | Credit note: Dr 4202 / Cr 1104 |
| Refund cancelled | Both refund entries are reversed |
| Discount / concession on a line | Credit note: Dr 5207 Scholarships and Concessions / Cr 1104 |
| Invoice repriced (fee revision, fine added) | Only the difference: extra invoice (up) or credit note (down) |
| Invoice voided | Allocations removed, documents voided (reversing entries) |
| Receipt | Party receipt to cash (method cash) or bank (the payment's bank account, else the bank role 1108), allocated exactly like IMS `payment_allocations` |
| Receipt voided | Receipt voided (reversed) |
| Refund | Refund document on 2108 Student Refunds Clearing settled from the receipt, then Dr 2108 / Cr cash or bank (CPV / BPV voucher) |

Messaging owns WhatsApp: the package's WhatsApp receipt feature is **off** (`config/accounting.php`).

## Setup and commands

Config: `config/accounting.php` (published once; API driver, no package pages / menu, multi company + branches on, school chart
+ IMS extras as template `institute`, PKR, fiscal year July from setting `finance.fiscal_year_start_month`).
Package migrations load from the vendor package; IMS links are in `2027_01_03_000001_create_accounting_bridge_tables.php`
(re-runnable, `IF NOT EXISTS` / guarded FKs).

```bash
php artisan ims:accounting:provision [--company=<uuid>] [--only-missing]  # books for every institute / branch (also lazy + every 10 min)
php artisan ims:accounting:backfill  [--company=<uuid>] [--demo-users]    # post existing invoices / receipts / refunds (idempotent)
php artisan ims:accounting:verify    [--company=<uuid>]                   # exit 1 on problems (daily 03:30)
```

Provisioning fixes the package defaults (coa_api.md section 7): control accounts (1103/1104 receivables, 2101 payables,
1151-1153 inventory, 2103 payroll, 1107/2104 tax), bank role = 1108, IMS account roles (`ims.*`), monthly periods for every
fiscal year from the oldest IMS document to next year, one voucher series per branch.

`verify` checks: unbalanced entries, entries without a branch, posting branch = IMS document branch, missing or stale postings,
per-student IMS balance = sub-ledger balance, per branch receivable control account = sub-ledger, and the package's hash chain (no entry
posted since package 3.10 was changed, removed or added behind the application).

Demo (local): `accountant.main@demo.test`, `accountant.gd@demo.test`, `manager.main@demo.test`, `manager.gd@demo.test`,
password `password` (created by `backfill --demo-users`). Backfill of the demo data takes about 3 minutes.

## Package workarounds (all on the IMS side, `vendor/` untouched; candidates to upstream)

Everything in the ledger (chart, entries, party documents, receipts, periods, trial balance, income statement, balance sheet,
cash / bank book, general ledger) is the package's. Where the package had a gap, IMS adds a thin layer in `app/Services/Accounting`:

| # | Package gap / bug (checked against v3.10.0) | IMS workaround | Where |
|---|---|---|---|
| 1 | Default `ui_driver=inertia` registers `accounting.*` routes and React pages that clash with the IMS screens | `ui_driver=api`, `api_enabled=false`; IMS pages are its own | `config/accounting.php` |
| 2 | `CurrentBranch` is static and request-scoped; queued jobs / CLI have no branch | Every bridge call wraps `CurrentCompany::runAs` + a stacked `CurrentBranch::set` / `flush` | `AccountingBridge::inCompany/inBranch/inScope` |
| 3 | Chart preset `school` lacks diploma / course-material income, refund clearing, electricity, teacher share, marketing, misc. expense | Template `institute` (extends `school`) applied by `ChartTemplateService::apply` | `config/accounting.php`, `ProvisionsBooks::repairBooks` |
| 4 | Control accounts not marked on the seeded chart; `ChartOfAccountService` refuses `control_type` changes without a package permission the IMS user does not hold | `forceFill(['control_type' => ...])` on 1103/1104, 2101, 1151-1153, 2103, 1107/2104 | `ProvisionsBooks::repairBooks`, `ChartMap::CONTROL` |
| 5 | Bank role points to the group 1102 (not postable) | Role `bank` -> 1108 when it is a group | `ChartMap::PACKAGE_ROLES` |
| 6 | Company seeding creates only the current fiscal year's yearly period | Monthly periods for every FY from the oldest IMS document to next year; `ensurePeriodFor(date)` before each posting | `ProvisionsBooks` |
| 7 | `AccountingPeriodService` close / reopen checks package permissions on `Auth::user()` | Calls `CloseAccountingPeriodAction` / `ReopenAccountingPeriodAction` directly; IMS permission `accounting.periods.manage` guards the route | `ReadsLedger::closePeriod/reopenPeriod` |
| 8 | One voucher series per company only | Voucher types per branch (`CRV-<code>`, `BRV-`, `CPV-`, `BPV-`, `JV-`) | `ProvisionsBooks::ensureBranchVouchers` |
| 9 | `PartyPaymentService` / `PartyDocumentService` accept no `voucher_type_id` (fee documents get `JV-<FY>-n`) | UI labels them by `source_document_type` (Fee receipt / invoice / credit note) | `ReadsLedger::voucherRow` |
| 10 | The package's receivables ageing uses the due date of posting (it follows the branch since 3.10); IMS moves due dates afterwards | Ageing computed from the package's party documents / payments / allocations, filtered by branch, with the invoice's due date | `ReadsLedger::receivables` |
| 11 | No refund flow for a receipt's unapplied amount before 3.10 (`is_refund`); kept, because existing refunds are booked this way and `verify` relies on it | Refund document on 2108 settled from the receipt + JE Dr 2108 / Cr cash or bank | `PostsBilling::syncRefund` |
| 12 | `Money::productToCents` falls back to float math when bcmath is missing (this server has none) | Integer-paisa `lineCents()` (qty to 3 decimals) | `PostsBilling::lineCents` |
| 13 | `AccountingRuleViolation` / validation exceptions are not IMS-shaped | Converted to `RuleViolation` (422 + blurred modal) | `AccountingBridge::guard` |
| 14 | WhatsApp receipts would send messages | Forced off (`whatsapp.enabled=false`); messaging module owns messaging | `config/accounting.php` |

## Known limits

- Fee receipts / invoices use the package's own journal numbering (JV-<FY>-n); the package does not accept a voucher type for
  party documents. The UI labels them "Fee receipt" / "Fee invoice".
- Company / branch creation hooks need a core change (see `docs/design/requests/accounting-to-core.md`); until then provisioning is
  lazy + scheduled.
