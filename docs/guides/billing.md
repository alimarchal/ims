# Enrolment, fees and cash: guide for reception and accounts

This guide covers enrolling a student in a program, the fee schedule that is built for them, taking fees at the counter,
and closing the cash at the end of the day. The screenshots are from the demo institute (1440 px desktop and 390 px phone).

## Who can do what

| Role | Can do |
|---|---|
| Receptionist | Enrol students, see schedules and invoices, collect fees, print receipts, see the day book. Cannot void or refund. |
| Accountant | See everything. Void invoices, receipts and refunds, waive late fees, change due dates, make refunds, close the day. Cannot enrol or open a closed day again (`cashbook.reopen`: manager, head office, owner). |
| Branch manager / head office admin | Everything in their branch(es), including shifting schedules and approving discounts that need approval. |
| Teacher | Only the course schedules of the students they teach. No money screens. |

Everything is per branch: staff see only their own branch's students, invoices and receipts. Opening another branch's
record by its link shows "Not found".

## 1. Enrol a student (Students > Enrolments > New enrolment)

The enrolment is a five-step wizard. You can also start it from a student's page, which fills in the student.

1. **Program**: choose the student and the program.
   ![Program step](../screenshots/billing/02-wizard-program-1440.png)
2. **Time & seat**: choose the pace (Regular 1 hour a day, Fast Track 2 hours, Crash 4 hours), the joining date and
   the room and time. Each box shows how many seats are free in that room and time **for the whole course period**:
   green is free, amber is almost full, grey is full. A Fast Track or Crash pace books 2 or 4 time slots in a row.
   Turn on *Assign seat later* if the timing is not decided yet.
   ![Seat map](../screenshots/billing/03-wizard-seat-1440.png)
3. **Discounts**: tick any concessions and/or type a coupon code. Discounts do not add up: on each fee only the single
   best discount is used. Discounts marked *needs approval* can only be given by a manager. **Price lock** charges
   today's rates for the whole program, even if fees go up later. Without it, each invoice uses the rate in force on
   its own invoice date.
4. **Schedule**: a full preview, like a bank instalment table. It lists every course with its dates (Sundays and holidays
   are skipped automatically) and every fee with its due date, discount and the amount left afterwards. Nothing is saved
   yet. If the room is full for part of the period, *Why full?* explains why and offers the nearest free slot, room or date.
   ![Schedule preview](../screenshots/billing/04-wizard-preview-1440.png)
5. **Payment** (only if you may collect fees): pay the first fee, all fees, another amount (part payment or advance),
   or nothing now. *Confirm enrolment* saves everything at once and offers to print the receipt (80 mm thermal or A4)
   and the schedule.
   ![Payment step on a phone](../screenshots/billing/05-wizard-payment-390.png)

### How the fees are built

* **Admission/registration fee**: invoiced on the enrolment day. It is due a few days later (setting
  `billing.opening_due_days`, default 5), and at the latest on the first class day.
* **Tuition**: one invoice per course, due on the day the course starts. It is invoiced a few days before
  (`billing.invoice_lead_days`, default 5). Until then it shows as *Scheduled* and does not count as due.
* **Certificate/diploma fee** (and any exam or board fee you ticked): due at the end of the program.
* Rates come from the fee rate table with effective dates. When management changes a fee from a date, new invoices from
  that date use the new rate automatically, while students with a price lock keep their old rate.

## 2. The enrolment page

It shows the course runs (room, time, teacher, status) and the fee schedule with what is paid, what is left and what is
overdue. From here you can collect a fee, print the schedule, open the student's statement, and (managers only)
**Shift schedule**: courses that have not started move to a new start date, unpaid fees move with them, and a reason is
required. When a day is closed or opened in the calendar later, the schedules follow by themselves (see below).

![Enrolment page](../screenshots/billing/06-enrollment-show-1440.png)

### Closed days and the fee schedule

Add a holiday, or press **Closed today** on the calendar page, and the schedule moves later. Delete it, switch it off, move it to
another date or press **Open again**, and the schedule comes back. Before saving, one line says how many students are concerned.

Dates are never moved "by one day": they are worked out again from what was planned, so any order of adding and removing ends the same.

1. **Amounts never change.** Paid and void invoices never move. Issued and part-paid ones: only the due date, never before the issue date.
2. **A course that has begun** keeps its first day, its end moves. It never ends before its last attendance. Finished courses stay.
3. **Later courses** move with the one before them. Nothing comes back to a day before today.
4. **A person's decision wins**: a joining date, *Shift schedule*, re-join, transfer or a due date typed by hand is the new plan.
5. **Coming back never makes a student late.** If the old due date has gone by meanwhile, the fee is due today at the latest. Only a fee
   that was already late before the day was closed returns to its old date.
6. **Late fines already charged stay as they are.** The message says how many; waive them by hand if you want to.
7. **Seat taken meanwhile**: that course keeps the later dates (newest enrolment first) and the office gets a notification.
   Moving later is never refused; rooms that become too full are named in the message.
8. **Frozen enrolments** are left alone; their dates are worked out on re-join.
9. **Settings > General settings > Working days** has two switches (both on): move fee dates when a holiday is added, bring them back when
   it is removed. Off: the courses still follow the calendar, the due dates stay.
10. Holidays of one branch only concern that branch. Every change is in the audit log.
11. **New weekly off days count from the day you save them.** Classes already held on such a day stay counted.

### A student moves to another branch

Issued invoices stay with the old branch. The advance (receipts not yet used, and what had been put on fees not yet issued) first settles
those; the rest moves: per receipt one refund at the old branch and one receipt at the new one, both with the method `transfer`, tied by
`payments.from_refund_id`. It pays the new branch's fees, oldest due first, also those not issued yet.

No cash changes hands, so moved advance is **not** in the day book, in "collected" figures or in collection reports, and no "payment
received" message goes out. Teacher shares at the new branch do count it. The books show it in account 1190 *Student Advances with Other
Branches*: credit at the old branch, debit at the new one, zero for the institute. When the branches settle in cash, enter a journal in each.

Undo: the new branch voids its receipt; the advance goes back to the old branch.

## 3. Collect fee (Fees > Collect fee)

1. Search the student by name, admission number, phone or CNIC.
2. The screen shows what is due now, what is overdue, upcoming fees and any advance (credit) they have.
3. Untick invoices they are not paying for. Turn on *Include upcoming* to take an advance for future fees.
4. *Oldest first*: type the amount, and the money goes to the oldest due fee first. If it is more than the ticked
   fees, the rest is kept as advance credit. *Choose amounts* lets you type an amount for each invoice.
5. Choose the method. Cheque and bank transfer need a reference. Then press *Receive payment* and confirm.
6. Print the receipt on the thermal printer (80 mm) or on A4.

![Collect fee](../screenshots/billing/07-collect-1440.png)
![Payment received](../screenshots/billing/07b-collect-done-1440.png)

If a student has advance credit and also has fees due, *Use credit now* pays the dues from the credit.

Receipt numbers run per branch and year without gaps (for example `RCT-MAIN-26-000682`), even when two counters take
payments at the same time.

## 4. Invoices and receipts

* **Invoices** lists every invoice with filters for status, overdue and due date (behind the *Filters* button).
  Invoices that are not issued yet (*Scheduled*) can be edited or issued early. Issued invoices cannot be edited.
  ![Invoice](../screenshots/billing/09-invoice-show-1440.png)
* **More > Change due date** and **Waive late fee** (`invoices.void`), on an issued invoice that is not fully paid, with a reason. Late
  fees count from the new date. A waived fine line stays with what is left of it, so the nightly run never adds a second one; the fine
  income goes down by a credit note dated today. A fine that is paid already cannot be waived.
* **Cancel a refund** (`payments.void`) on the receipt: the amount is advance again, cash and books are corrected.
* **Void an invoice** (accountant/manager): a reason is required. Money already paid on it stays with the student as
  advance credit.
* **Receipts**: open a receipt to reprint it. *Void* (with a reason) takes the money off the invoices again; use it for
  mistakes only. *Refund* pays back unused advance credit. A receipt that has a refund cannot be voided until the refund is cancelled.
  ![Receipt](../screenshots/billing/10-receipt-show-1440.png)
* Late fines are added automatically every night after the grace days of the late-fee rule (once per invoice).

## 5. Student statement

The statement lists every invoice (debit), payment (credit) and refund, with a running balance, followed by upcoming
fees. You can print it on A4.

![Statement](../screenshots/billing/11-statement-1440.png)

## 6. Day book and closing the cash (Fees > Day book)

The day book shows the day's receipts and refunds by method and by cashier, and how much cash should be in the drawer.
At the end of the day the accountant presses **Close the day**, enters the cash counted and, if it differs, a note.
After closing, nobody can add or void receipts for that day.

![Day book on a phone](../screenshots/billing/12-daybook-390.png)

## 7. Defaulters (Fees > Defaulters)

This lists students with fees past their due date, the oldest due date and how many days late they are. Filter by
*Late at least* (7, 15, 30, 60 or 90 days). *Send reminder* queues an SMS, WhatsApp or e-mail through Messaging, using
the `fee_overdue` template.

![Defaulters](../screenshots/billing/13-defaulters-1440.png)

## Printing

Every invoice, receipt, schedule, statement and day book prints as a black-and-white-friendly PDF. It carries the
institute header, the branch address, a QR code and the amount in words in English and Urdu. *Print > A4 black &
white* removes all colour. The PDFs are made on the server, so printing works without internet.

## Nightly jobs (for the administrator)

| Command | Time | What it does |
|---|---|---|
| `ims:invoices:issue-due` | 00:20 | Scheduled invoices whose invoice date has come are numbered and issued. |
| `ims:invoices:apply-late-fees` | 00:30 | Adds late fines (safe to run twice). |
| `ims:enrollments:progress` | 01:10 | Marks course runs as running or done by date. |
