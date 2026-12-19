# Reports, printing and reminders

This guide covers the timetable and capacity matrix, the daily fee print, fee reminders, business (accounts) reports
and custom reports. Screenshots are in `docs/screenshots/reports/` (1440 px desktop, 390 px phone, `-ur` = Urdu) and the
PDF previews in `docs/screenshots/reports/pdf/`.

## Where to find them

| Menu | Screen | Permission |
|---|---|---|
| Overview > Timetable & capacity | `/reporting/matrix` | `reports.matrix` (capacity tabs need `reports.capacity`) |
| Overview > Business reports | `/reporting/business` | `reports.finance` |
| Overview > Custom reports | `/reporting/builder` | `reports.builder` to run, `reports.builder_manage` to design |
| Fees & billing > Daily fee print | `/reporting/fee-day` | `reports.fee_day`, sending needs `reports.fee_day_send` |
| Messages > Fee reminders | `/reporting/reminders` | `reminders.plan`, changing settings needs `reminders.manage` |
| Overview > Reports (existing list) | `/reports/{key}` + PDF button | `reports.view` / `reports.export` |

Default roles: head office admin and branch manager get everything; accountant everything except designing custom
reports and changing reminder settings; receptionist matrix, capacity, fee print and the reminder plan; teacher only the
matrix (own row); viewer matrix, capacity and running saved reports. Everything is per branch; head office sees one
branch or "All branches (combined)" from the branch switcher.

## 1. Timetable & capacity (matrix)

Teachers down the side, hours across the top, the number of students in each cell. Tabs:

- **Teachers**: student count per teacher per hour. Click a cell to see the names, room and course.
- **Teacher capacity**: free seats per teacher per hour (`used / total`, free number shown in bold, full slots hatched and
  marked "Full" so they read on a black-and-white printer).
- **Classes & labs**: seats free per room per hour (room capacity minus booked seats).
- **Courses**: students per course per hour.

Filters (branch, date, day of week, room type, course) are behind the *Filters* button and stay hidden until needed.
A teacher logging in sees only their own row. A free cell links to the enrolment wizard with the date, room and time
already chosen (`/enrollments/create?joining=...&room=...&slot=...`).

**Print / PDF** picks portrait or landscape by itself from the number of hours, shrinks to one page width, repeats the
header row on every page and uses grey shades plus numbers (no colour needed). **CSV** downloads the same grid. The
teacher capacity per slot is a branch setting (Settings on the same page, `settings.manage`).

![Matrix](../screenshots/reports/01-matrix-teachers-1440.png)
![Matrix PDF](../screenshots/reports/pdf/matrix-teachers-1.png)

## 2. Programmes and courses: one course at a time

A programme (for example the 3-month Computer Certificate) contains courses (Word, Excel, PowerPoint, InPage ...);
optional courses let the student choose N of M. The programme's **How the courses run** setting (Academics > Programmes >
Edit) is:

- **One course at a time (default)**: the student keeps the same room and time; course 2 starts the next class day after
  course 1 ends. Regular pace (1 h/day) runs each course for its full number of days, Fast Track (2 h/day) in about half
  the days (~15 days), Crash (4 h/day) in about a quarter (~7 days). Sundays and holidays are skipped. Each course's fee
  is due on the day that course starts; the student can still pay all courses in advance, part, or one by one.
- **All courses together (parallel)**: every course starts on the joining date and shares the daily hours.

Covered by `tests/Feature/Reporting/CourseModeTest.php`.

## 3. Daily fee print

Choose a day (and optionally hour, teacher, room, programme, or invoices/receipts only). The list is grouped by hour.
**Print all** makes one PDF with every invoice and receipt of that day, ordered by hour: A4 (one per page) or 80 mm
thermal; *Print list* gives a one-page summary. **Send to students** sends each document as a secure download link
through the existing messaging (WhatsApp, SMS or e-mail). The confirmation shows how many will be sent and how many are
skipped for lack of consent; a document is never sent twice on the same channel.

![Fee day](../screenshots/reports/07-fee-day-1440.png)

## 4. Fee reminders

Tabs:

- **Planned**: what the scheduler will send in the next days (date, time, student, fee, channel), exactly as the hourly
  scheduler will decide it, including consent and muted students.
- **Sent**: reminder messages already queued or sent.
- **Rules**: turn reminders on/off and set when they go: e.g. 5 days before, 3 days before, on the due date, 3 days
  overdue; channel(s) and time of day. A rule can apply to all branches, one branch, and optionally one programme
  (a programme rule replaces the general rule for that programme).
- **Students**: mute one student (until a date, or always) or limit their channels, with a note.

The hourly scheduled command `ims:messages:schedule-reminders` (routes/console/messaging.php) reads these rules and queues each reminder for its rule's time of day; there is no hard-coded timing.

## 5. Business reports

Profit, money and fees for a period (this month, last month, quarter, financial year, custom), one branch or all
branches combined (with a branch comparison). Figures come only from the accounting package through
`AccountingBridge` (income statement, cash and bank books, receivables): income, expenses by category, net profit,
cash + bank, 6-month income vs expense trend, fee ageing and collection rate. Links open the full statements
(income statement, balance sheet, trial balance, cash book, day book). *Print* gives an A4 PDF.

Analysis reports in the report list (each with CSV and PDF): collection efficiency (by branch, programme, course or
teacher), enrolment trend, course profitability (fees vs teacher pay from payroll), plus the existing reports
(discounts, capacity utilisation, outstanding, etc.).

## 6. Custom reports

Pick a data source (students, enrolments, invoices, payments, classes, attendance, teachers), then either a **list of
rows** (choose columns, filters, sort) or a **summary** (group by up to 3 fields, date by day/month/year, count / sum /
average / min / max). The preview updates as you change it. Save with a name; *Share with everyone* makes it visible to
other users who have `reports.builder`. Run it any time; export CSV or PDF (A4, auto orientation).

Safety: only whitelisted fields per source can be chosen, filter values are bound parameters (no SQL from users), results
are always limited to the branches of the person **running** the report (a shared report never shows another branch's
data), and results are paginated. Tests: `tests/Feature/Reporting/BuilderTest.php`.

## Known gaps

- No "expenses" source in the custom builder; expenses are reported from the ledger via Business reports and statements.
- Course profitability needs payroll runs for teacher pay; without them teacher pay shows 0.
- Teacher capacity per slot is one number per branch, not per teacher.
- The builder uses Laravel's query builder with its own whitelist, not Spatie QueryBuilder.
