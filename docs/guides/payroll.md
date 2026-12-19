# Payroll and teacher pay (accounts)

Open **Accounts > Payroll**. One payroll per branch per month: it works out everyone's pay (fixed salary, share of student fees,
per-class rates, allowances), takes off cuts (absences, fines, advance instalments) and holds a security deposit. You check it, approve it
(it is booked to accounts), pay it (cash or bank), and print payslips. Teachers see their own payslips under **Accounts > My payslips**.
English and Urdu, phone and desktop.

![Payrolls](../screenshots/payroll/01-payrolls-1440.png)

## 1. People and how they are paid (`Payroll > People`)
**Add person**: pick a teacher or staff login, or type a name (lab assistant, peon: no login needed). Joined on / left on decide
pro-rating (someone who joins on the 16th of a 30-day month gets 15/30 of the fixed salary).

Open a person, tab **How paid**, **Add or change pay**. Each rule has a start date. A new rule of the same kind ends the old one
the day before, so a raise from 1 November never changes October. Kinds:

| Kind | Example |
|---|---|
| Fixed monthly salary | Rs 20,000 |
| Share of student fees (%) | 30 %; optionally only for one course, one program or one branch (a course rule beats a program rule beats a general one) |
| Rate per class / hour / student | Rs 300 per class taught, Rs 500 per student per month |
| Monthly allowance | Transport Rs 2,000 |
| Cut for absence | Rs 500 per absent day, or per missed class |
| Fixed monthly cut | Rs 300 "late register" |
| Security deposit held (%) | 10 % of the fee share only, or of total pay; optional "stop at" amount |

Combine freely: salary + share, share only, salary + per class, and so on.

![Pay rules](../screenshots/payroll/11-person-pay-rules-1440.png)
![Add a rule](../screenshots/payroll/12-add-rule-1440.png)

### The fee share
*Settings* on the Payroll page (permission `payroll.rules.manage`) chooses, for the whole institute:
* **Fees actually received** (default): a teacher earns the share when the student pays. Part payments count month by month; a refund,
  a cancelled receipt or a cancelled invoice is taken back in the next payroll (line "Share taken back"). The percent is the one in force on the payment date.
* **Fees billed**: the share is earned when the invoice is issued.
* Which fee kinds give a share (default tuition only).

Each fee line belongs to the class (course run) the student is enrolled in; its teacher(s) get the share. When a class has several teachers
the money is split by weights (equal by default); change the split from the payroll drill-down (**Change split**).

### Example (the 10 % security)
Fee share 5,000 on 10,000 collected (50 %), security 10 % of the share: 500 is held, the teacher gets **4,500**.
Accounts: Dr Teacher share expense 5,000 / Cr Salary payable 4,500 / Cr Staff security deposits payable 500.

## 2. Absences, advances, security
* **Absences** (`Payroll > Absences` or the person's tab): date, absent / leave / missed class, classes missed, paid leave (no cut) or a fixed cut amount;
  empty amount = by the person's rule. Absences of an approved month are locked (undo the approval first).
* **Advances / loans** (person > Advances, permission `payroll.pay`): paid out at once from branch cash or bank (Dr Staff advances / Cr Cash),
  recovered by the monthly instalment from the next payrolls (never more than the net pay that month).
* **Security deposit** (person > Security deposit): what was held each month, released in pay or refunded. **Refund deposit** pays it back at exit
  (Dr Staff security deposits payable / Cr Cash or Bank). A payroll can also *release* security as an adjustment.

![Advances](../screenshots/payroll/14-person-advances-1440.png)

## 3. Monthly payroll
1. **Make payroll**: choose month (and branch for head office). Months go in order per branch; a month cannot be made twice.
2. **Check**: every person with earnings, cuts, security, advance and net. Click a person for the full working: basic, each course's share
   (students, percent), absences, fines, advance instalment, security; **Where the fee share comes from** lists every student payment counted.
   **Add bonus or cut** (bonus, allowance, other cut, security release) needs a reason that prints on the payslip.
   **Work out again** after changing rules or absences (manual lines stay).
3. **Approve** (permission `payroll.approve`): booked in one journal voucher of the branch (JV-<branch>): Dr Salary expense / Dr Teacher share expense /
   Cr Salary payable / Cr Staff security deposits payable / Cr Staff advances / Cr Fines income. Approving twice books nothing twice.
   If the money changed after you looked (a new payment came in), approval stops, the payroll is worked out again and you check and approve once more.
4. **Pay** one person or **Pay everyone** (permission `payroll.pay`): cash or bank, date, cheque no. Each payment is a CPV / BPV voucher
   (Dr Salary payable / Cr Cash or Bank of the branch). The teacher gets a notification.
5. **Undo approval** (reason required) is possible while nobody is paid, on the latest payroll of the branch: the voucher is reversed and the payroll is editable again.

![Draft payroll](../screenshots/payroll/04-draft-payroll-1440.png)
![Drill-down](../screenshots/payroll/05-payslip-drilldown-1440.png)
![Pay everyone](../screenshots/payroll/08-pay-all-1440.png)

## 4. Printing and export
* **Print > Payslips** (one A4 page per person, black and white) in English or Urdu; **Branch summary sheet** with signature columns;
  **CSV** of the payroll. A person's **Statement** (payslips, advances, security ledger) from their page.
* Payslips: ![payslip](../screenshots/payroll/pdf-slip-en.png) ![Urdu payslip](../screenshots/payroll/pdf-slip-ur.png)
* Summary and statement: ![summary](../screenshots/payroll/pdf-summary.png) ![statement](../screenshots/payroll/pdf-statement.png)

## 5. Reports (`Payroll > Reports`, approved payrolls only, CSV + print)
By person, by month, **Fee share vs fees** (per teacher and course: students, fees counted, percent, share, taken back), **Cuts summary**
(absences, fines, other cuts, share taken back, advances, security) and **Advances & deposits** balances.

![Share report](../screenshots/payroll/16-reports-share-1440.png)

## Permissions (Settings > Roles)
| Permission | Owner / head office | Accountant | Branch manager | Teacher |
|---|---|---|---|---|
| payroll.view | yes | yes | yes (own branch) | - |
| payroll.manage (make, adjust, absences) | yes | - | - | - |
| payroll.approve (approve / undo) | yes | - | yes | - |
| payroll.pay (pay, advances, refunds) | yes | yes | - | - |
| payroll.rules.manage (people, rules, settings, split) | yes | - | - | - |
| payroll.own (My payslips) | yes | - | - | yes |

Everything is per branch: a payroll, person, absence or advance of another branch is "not found"; vouchers carry the payroll's branch.
A teacher who teaches classes in two branches earns that branch's share on that branch's payroll.

## For developers
* Code: `app/Services/Payroll/*` (ShareCalculator = fee share engine, PayrollCalculator, PayrollRunService, PayrollStaffService, PayrollDocuments,
  PayrollReports, Paisa = integer paisa maths), controllers `app/Http/Controllers/Payroll`, routes `routes/payroll.php`, pages `resources/js/pages/Payroll`.
* Tables (migration `2027_01_10_000001`): payroll_profiles, payroll_rules (EXCLUDE constraint: no overlapping rules of the same kind and scope),
  payroll_item_weights, teacher_absences, payroll_advances, payroll_runs, payroll_run_lines, payroll_run_items, payroll_share_basis
  (every piece of fee money a share was computed from; rows of approved payrolls are "counted" and later payrolls pay only the difference),
  payroll_security_entries.
* Tests: `tests/Feature/Payroll` (share on partial payments / refunds / voids, multi-teacher split, mid-month rate change, the 10,000 -> 5,000 -> 4,500
  retention, deductions and advances, idempotent posting, branch isolation, permission matrix, list query counts).

## Package workarounds
The owner's package (`alimarchal/laravel-chart-of-accounts`) has an employee payroll (`PayrollService`, `PayrollRun`, pay components, tax, bank file).
It was checked and not used for the run itself, because:
1. its `PayrollRun` is one per **company** and month (`createRun(month)`), while the institute pays per **branch** with branch vouchers;
2. it has no share of student fees, no fee clawback, no security retention ledger and no per-class / per-student rates;
3. its employees are a separate register, not the institute's teacher logins.

So IMS computes the payroll and books it **only through `AccountingBridge`** (new trait `app/Services/Accounting/Concerns/PostsPayroll.php`,
documented in `docs/design/requests/payroll-to-accounting.md`), using the package's own pieces where they fit:
* origin module `payroll` (`PayrollService::ORIGIN`), so the package's control account 2103 Salary payable accepts the entries;
* package account roles `salary_expense` (5101), `net_salary_payable` (2103), `employee_advances` (1105); IMS roles teacher share expense (5120)
  and fines income (4202);
* account **2109 Staff Security Deposits Payable** does not exist in the package chart: it is created on first use (role `ims.payroll.security`);
* `JournalEntryService` idempotency keys (`payroll:run:<id>:<n>`, `payroll:pay:<line>` ...) make every posting safe to retry; undo uses the package reversal.
* The package `Money` helper falls back to floats without bcmath (not installed here), so payroll maths uses integer paisa (`Paisa`).
