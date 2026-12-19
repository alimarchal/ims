# Today desk: daily collection and coming schedule (reception and accounts)

Open **Fees & Billing > Today desk**. Receptionists and accountants land here after sign-in. Everything is per branch; head office can
switch the branch at the top or look at all branches (then a *Branch* grouping appears). Works on phones, English and Urdu.

![Today desk](../screenshots/collections/01-desk-1440.png)
![Today desk on a phone](../screenshots/collections/01-desk-390.png)

## What you see
* **Totals bar**: expected today (collected + still to collect), collected so far (receipts of today, and yours), still to collect (due today + overdue) and a progress ring.
* **Group by** Teacher, Class / lab, Time slot, Program (Branch for head office). The chips show each group's amount and student count; tap one to focus on it.
* **View**: All, Due today, Overdue, *Promised later* (students who promised a later date).
* **Each student card**: amount due, days late, teacher, room, slot, phone, when the last reminder went out. Actions: **Call** (tap to dial), **WhatsApp** (opens a chat with a ready message, sent by you),
  **Remind**, **Will pay on** and **Collect** (opens the Collect fee screen with the student already chosen).
* **New admissions**: students admitted in the last 30 days whose first invoice has no payment yet.
* **Classes today**: per room and time, students expected, free seats, teachers, how many start or finish today.
* **Next 14 days**: a heat strip; darker means more money falls due that day.

## Reminders (permission `collections.remind`)
Tick students (or use *Select all on this page*) and press **Remind selected**, or press **Remind** on one card. Choose WhatsApp, SMS or e-mail.
A message is queued only for students (or their guardian) who agreed to that channel; the others are logged as "no consent" and nothing is sent.
A student gets at most one reminder per day per channel. The result is shown in a message.

![Remind](../screenshots/collections/03-remind-390.png)

## Promise to pay (permission `collections.promise`)
**Will pay on** stores a date and a note. Until that date the student leaves today's list (see them under *Promised later*; the X cancels the promise).
On the promised day they are back; after it, if still unpaid, they return marked "Promise missed". A new promise replaces the old one. Promises never change an invoice.

![Promise](../screenshots/collections/02-promise-1440.png)

## Coming schedule (`/collections/upcoming`)
Next 7, 14 or 30 days of fee due dates (including fees not yet issued), by day, with a breakdown by teacher, room, slot or program, and the students of the chosen day.

![Coming schedule](../screenshots/collections/04-upcoming-1440.png)

## Collection sheet (print)
**Collection sheet** prints an A4 PDF (black and white by default): one page per teacher, room, slot or program (or one list), with tick boxes, an amount column,
remarks and signature lines. From the schedule you can print the sheet for the chosen day. After the money is taken, record it in Collect fee.

![Collection sheet](../screenshots/collections/05-collection-sheet-a4.png)

## Permissions
`collections.view`, `collections.remind`, `collections.promise`. Defaults: receptionist, accountant, branch manager, head office admin (owner has all); viewer: view only.

## Notes for the administrator
* Teacher, room and slot of a fee come from the course run named on the invoice line, else the running / next run of the enrolment, else the enrolment's teacher.
* Table `fee_promises` (migration `2027_01_13_000001`). Landing page: `config/modules/core.php` > `landing`.
