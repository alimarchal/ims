# Payroll and teacher pay (accounts)

Open **Accounts > Payroll**. One payroll per branch per month: it works out everyone's pay (fixed salary, share of student fees,
per-class rates, allowances), takes off cuts (absences, fines, advance instalments) and holds a security deposit. You check it, approve it
(it is booked to accounts), pay it (cash or bank), and print payslips. Teachers see their own payslips under **Accounts > My payslips**.
English and Urdu, phone and desktop.

![Payrolls](../screenshots/payroll/01-payrolls-1440.png)

## 1. People and how they are paid (`Payroll > People`)
**Add person**: pick a teacher or staff login, or type a name (lab assistant, peon: no login needed). Joined on / left on decide
pro-rating (someone who joins on the 16th of a 30-day month gets 15/30 of the fixed salary).

Open a person, tab **How paid**: the whole pay setup is one page with one **Save**.

1. **How this person is paid**: tap one or more cards (Share of fees, Fixed salary, Per class, Per hour, Per student); they are added together.
   Rates can differ for a course, a program or a branch (course beats program beats the general rate).
2. **Working hours**: agreed hours a day and times, e.g. 8 h 09:00-17:00. Shown on the payslip, no effect on the amount.
3. **Every month**: allowances and cuts with your own names (**Names** adds, renames or switches them off), cut for absence, security held
   (% of the fee share only or of all pay, optional "stop at" amount).
4. **This month only**: an incentive (also for one student), penalty or anything else for a single month.
5. **Starts on**: the changes hold from this date; the earlier rates end the day before, approved payrolls never change. **History of pay** keeps all.

The **Example** beside the form is worked out by the server with the payroll's own rules while you type:
"If a student pays Rs 6,000: Fee share 3,000 - Security deposit 300 = pays Rs 2,700".

![Pay rules](../screenshots/payroll/11-person-pay-rules-1440.png)

### Particular students
In the share, **All my students** is the normal rule. **Only selected students** counts just the students you list; each may have an own percent
(also possible beside "All my students"). A student's percent beats course, program and branch rates; with several enrolments you can pick one.
For somebody who does not teach that student, the percent is of the whole fee. All people paid from one fee can get 100 % together at most:
the form warns, Save refuses, and approval checks again.

### The fee share
*Settings* on the Payroll page (permission `payroll.rules.manage`) chooses, for the whole institute:
* **Fees actually received** (default): a teacher earns the share when the student pays. Part payments count month by month; a refund,
  a cancelled receipt or a cancelled invoice is taken back in the next payroll (line "Share taken back"). The percent is the one in force on the payment date.
* **When the course is finished**: the fee counts on the later of the day it was received and the last day of that course. Marks are not needed;
  a frozen course waits; for a student who left, the day of leaving counts.
* **Fees billed**: the share is earned when the invoice is issued.

Changing this setting later never pays a fee twice and loses none: fees that were still waiting are picked up, a line counted under the other
setting is only topped up (after *Fees billed*: once the money received goes beyond what was counted as billed), and after a change to *Fees billed* the bills older than the branch's first payroll keep counting when they are paid.
* Which fee kinds give a share (default tuition only).

Each fee line belongs to the class (course run) the student is enrolled in; its teacher(s) get the share. When a class has several teachers
the money is split by weights (equal by default); change the split from the payroll drill-down (**Change split**).

**Shared once.** A fee that was shared in an approved payroll stays with the person who got it. A new teacher, another split or another setting only
shares what nobody was paid for yet. If the fee itself shrinks (cancelled receipt, reduced bill), the people who were paid for it give back their part.
Fees that give nobody a share (teacher without a pay record or switched off, class without a teacher, a share that does not cover the course or date)
are listed with their amount on the draft payroll.

**Somebody who leaves.** Enter *Left on*: fixed pay stops after that day, and the share of the last month is paid. Fees of their classes received later
still earn their share, until the class gets another teacher or the share is ended. "Switched off" without a last day means not paid at all.

**A month approved early.** Fees received after the approval are counted by the next payroll; the approval box says so. The first payroll of a branch
starts clean from its own month.

### Example (the 10 % security)
Fee share 5,000 on 10,000 collected (50 %), security 10 % of the share: 500 is held, the teacher gets **4,500**.
Accounts: Dr Teacher share expense 5,000 / Cr Salary payable 4,500 / Cr Staff security deposits payable 500.

## 2. Absences, advances, security
* **Absences** (`Payroll > Absences` or the person's tab): date, absent / leave / missed class, classes missed, paid leave (no cut) or a fixed cut amount;
  empty amount = by the person's rule. Absences of an approved month are locked (undo the approval first).
  **From - to** (e.g. 1st to 15th): not paid, half paid, paid, or your own amount for the whole time. **Not paid**: no fixed salary, class, hour or
  per-student pay for these days, by calendar days (31,000 in a 31-day month, 15 days: 31,000 - 15,000 = 16,000). **Half paid**: half of it. **Paid**: nothing is cut.
  **Own amount**: only the amount you type is cut. Allowances are never cut and the fee share only with the switch
  **Cut the fee share for these days too**. A single day inside a from-to absence is not cut again.
* **Pay per student** is a monthly rate for each student taught in a course during the month, however short. When a month is paid in parts, each payroll
  pays its days and the parts add up to the whole month.
* **This month only** items are paid once, by the first payroll that ends on or after the last day of their month, also when the person has left
  meanwhile. Until then the pay setup shows them as "Not paid yet".
* **Advances / loans** (person > Advances, permission `payroll.pay`): paid out at once from branch cash or bank (Dr Staff advances / Cr Cash),
  recovered by the monthly instalment from the next payrolls (never more than the net pay that month).
* **Security deposit** (person > Security deposit): what was held each month, released in pay or refunded. **Refund deposit** pays it back at exit
  (Dr Staff security deposits payable / Cr Cash or Bank). A payroll can also *release* security as an adjustment.

![Advances](../screenshots/payroll/14-person-advances-1440.png)

## 3. Monthly payroll
1. **Make payroll**: the next pay period of the branch is proposed. Payrolls follow each other: no day is paid twice, and days that are in no
   payroll must be confirmed ("Nothing is due for those days").
   **Pay period** (Settings on the Payroll page): calendar month, or from a day to the day before it in the next month (5th to 4th). Salary, fees,
   classes and absences all use exactly these days. After a change a short payroll first pays the days in between (1 to 4 April = 4/30 of the salary).
   **Other dates for this payroll** sets own dates once (62 days at most).
2. **Check**: every person with earnings, cuts, security, advance and net. Click a person for the full working: basic, each course's share
   (students, percent), absences, fines, advance instalment, security; **Where the fee share comes from** lists every student payment counted.
   **Add bonus or cut** (bonus, allowance, other cut, security release) needs a reason that prints on the payslip.
   **Leave out this month** (beside a student, with a reason) takes that student's share out of a draft; **Put back** undoes it. The next payroll
   offers a fee that was left out again, until it is paid.
   **Work out again** after changing rules or absences (manual lines stay).
   **By hand** (open a person, switch Automatic / By hand): starts from the calculated lines; change, remove or add lines with one reason. The calculated
   amount stays beside each changed line, working out again never changes the payslip, and a notice appears if the calculated net has moved since.
   **Back to automatic** drops what was typed. All fees behind a share made by hand count as settled; to pay a student later, leave the student out.
   **Payslip by hand** also adds somebody who has no payslip yet.
   **Approve only this one** (permission `payroll.approve`) approves one payslip before the rest, with its own voucher. The payroll of the branch does not pay those days
   or fees again; only money that came in afterwards.
3. **Approve** (permission `payroll.approve`): booked in one journal voucher of the branch (JV-<branch>): Dr Salary expense / Dr Teacher share expense /
   Cr Salary payable / Cr Staff security deposits payable / Cr Staff advances / Cr Fines income. Approving twice books nothing twice.
   If the money changed after you looked (a new payment came in), approval stops, the payroll is worked out again and you check and approve once more.
4. **Pay** one person or **Pay everyone** (permission `payroll.pay`): cash or bank, date, cheque no. Each payment is a CPV / BPV voucher
   (Dr Salary payable / Cr Cash or Bank of the branch). The teacher gets a notification.
5. **Below zero.** When cancelled fees take back more than a person earned, the payroll can still be approved: nothing is paid and the amount is taken off
   the next payrolls (line "Brought forward from earlier payrolls"; shown on the payslip and the person's page). For somebody who left, the draft offers
   **Settle from security**. Any other cut above the pay stops the approval and must be
   confirmed for that person. In the books the amount waits as a debit on Salary payable.
   A payroll with nothing to book (all students left out) is approved without a voucher.
6. **Undo approval** (reason required) is possible while nobody is paid, on the latest payroll of the branch: the voucher is reversed and the payroll is editable again.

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
  payroll_security_entries. Migrations `2027_04_03_*`: payroll_item_types, payroll_extras, payroll_share_holds, share rules per student; `2027_04_06_000001`: approval without a voucher.
* Migration `2027_04_07_000001`: payroll_runs.starts_on / ends_on / only_profile_id, by-hand columns, payroll_leaves. PayPeriod = the days of a payroll.
* CarryForward = payslips below zero and what was taken off since (item kind `deduction`, meta.carried).
* Pay setup: PaySetupService (saves the differences), PayExample (live example), PayExplain ("how" lines), ShareTotals (100 % check).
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
