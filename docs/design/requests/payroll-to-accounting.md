# payroll -> accounting

Payroll books its vouchers through `AccountingBridge` as the owner asked ("all accounting through the bridge only"). To do that it added
ONE trait to the bridge, kept in its own file so it does not touch the accounting module's code:

* `app/Services/Accounting/Concerns/PostsPayroll.php` (new): `payrollEntry()` (balanced entry by payroll role, branch voucher series JV / CPV / BPV,
  origin_module `payroll` = the package's payroll origin, idempotency key `payroll:<...>`), `reversePayrollEntry()`, `payrollAccounts()`.
  Accounts: package roles `salary_expense` (5101), `net_salary_payable` (2103, control payroll), `employee_advances` (1105); IMS roles
  `ims.expense.teacher_share` (5120), `ims.income.fine` (4202); new account **2109 Staff Security Deposits Payable** created on first use
  (role `ims.payroll.security`).
* `app/Services/Accounting/AccountingBridge.php`: `use ... PostsPayroll ...` (one word added to the trait list).

Requests (optional, for the accounting owner):
1. Add 2109 Staff Security Deposits Payable to the `institute` chart template (config/accounting.php) and `ChartMap::ROLES` so it exists from day one.
2. `ims:accounting:verify` could also check that every posted payroll run has its journal entry (payroll_runs.journal_entry_id) in the same branch.
3. Vouchers list: entries with origin_module `payroll` could get a "Payroll" origin badge (today they show as manual JV / CPV).
