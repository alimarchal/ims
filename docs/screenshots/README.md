# Screenshots

All pictures were captured from the running application (real Chromium) on the synthetic **DEMO** institute.
Names, phone numbers and amounts are invented. Widths: `1440` / `-d` = desktop, `390` / `-m` = phone, `-ur` = Urdu.

- **`guide/`** — 84 annotated screenshots (red frames and numbered arrows) used by the
  [Urdu user guide](../guides/urdu/user-guide.md) and the [presentation](../pitch/presentation.html).
  Regenerate with `node scripts/guide/shoot.mjs` against a running demo (`BASE_URL=…`, `ONLY=60,61`).
- The other folders belong to the module guides in [docs/guides](../guides) and were taken while each module was built.

## A–Z

| Topic | Annotated (guide) | More |
|---|---|---|
| **Accounting** (money in/out, vouchers, books) | [a1-accounting](guide/a1-accounting.png), [a2-money-out](guide/a2-money-out.png), [a3-fin-reports](guide/a3-fin-reports.png) | [accounting/](accounting) |
| **Admission** (5 steps, camera photo) | [31-admission-person](guide/31-admission-person.png), [32-admission-contacts](guide/32-admission-contacts.png), [33-admission-photo](guide/33-admission-photo.png) | [students/](students) |
| **Appointments and inquiries (CRM)** | [89-crm-leads](guide/89-crm-leads.png), [8a-crm-appointments](guide/8a-crm-appointments.png) | [crm/](crm) |
| **Attendance and marks** | [90-attendance](guide/90-attendance.png), [91-marks](guide/91-marks.png) | [certificates/](certificates) |
| **Audit log** | [17-audit](guide/17-audit.png) | |
| **Branches** | [10-branches](guide/10-branches.png) | |
| **Calendar and holidays** | [23-calendar](guide/23-calendar.png) | [catalog/](catalog) |
| **Certificates** (design, language, issue, verify, 300 dpi samples) | [92](guide/92-cert-eligible.png), [93](guide/93-cert-design.png), [94](guide/94-cert-language.png), [95](guide/95-cert-issued.png), [96](guide/96-certificates.png), [97](guide/97-cert-verify.png) | [certificates2/](certificates2) (e.g. [classic gold](certificates2/classic_gold-300dpi.png)) |
| **Collections: Today desk, collect fee, reminders** | [50-collect](guide/50-collect.png), [51-today-desk](guide/51-today-desk.png), [58-remind-dialog](guide/58-remind-dialog.png), [59-remind-sent](guide/59-remind-sent.png) | [collections/](collections), [collection sheet A4](collections/05-collection-sheet-a4.png) |
| **Courses, programmes, pace plans, rooms** | [20-courses](guide/20-courses.png), [21-program](guide/21-program.png), [22-rooms](guide/22-rooms.png), [27-pace-plans](guide/27-pace-plans.png) | [catalog/](catalog), [catalog2/](catalog2) (Excel import) |
| **Dashboards** (owner, reception, teacher, Urdu, phone) | [02](guide/02-dashboard-owner.png), [03](guide/03-dashboard-reception.png), [04](guide/04-dashboard-teacher.png), [05](guide/05-dashboard-urdu.png), [06](guide/06-phone-dashboard.png) | [dashboard/](dashboard) |
| **Daily fee print** (hour by hour, A4 / thermal) | [52-fee-day](guide/52-fee-day.png) | [A4](reports/pdf/feeday-all-a4-01.png), [thermal](reports/pdf/feeday-thermal-1.png), [list](reports/pdf/feeday-list-1.png) |
| **Defaulters** | [56-defaulters](guide/56-defaulters.png) | |
| **Discounts and coupons** | [26-discounts](guide/26-discounts.png) | |
| **Enrolment** (programme, seat, discounts, schedule, payment) | [40](guide/40-enrol-program.png), [41](guide/41-enrol-seat.png), [42](guide/42-enrol-discounts.png), [43](guide/43-enrol-schedule.png), [44](guide/44-enrol-payment.png), [45](guide/45-enrol-done.png), [46](guide/46-enrolment-show.png) | [billing/](billing) |
| **Fee rates and fee revision** | [24-fee-rates](guide/24-fee-rates.png), [25-fee-revision](guide/25-fee-revision.png) | [qa/](qa) (revision preview, apply, undo) |
| **ID cards** | [35-id-cards](guide/35-id-cards.png) | [A4 sheet](students/23-id-cards-a4-sheet.png), [front and back](students/21-id-card-front-back.png) |
| **Invoices, receipts, day book** | [53-invoices](guide/53-invoices.png), [54-receipt](guide/54-receipt.png), [55-daybook](guide/55-daybook.png) | [billing/](billing) |
| **Layout, login, dark mode, Urdu** | [01-login](guide/01-login.png), [b0-appearance](guide/b0-appearance.png) | [layout/](layout), [ui/](ui) |
| **Messages** (outbox, compose, templates, rules, providers) | [70](guide/70-messages.png), [71](guide/71-compose.png), [72](guide/72-templates.png), [73](guide/73-rules.png), [74](guide/74-providers.png) | [messaging/](messaging) |
| **Notifications and sounds** | [b1-notification-sounds](guide/b1-notification-sounds.png), [b2-notifications](guide/b2-notifications.png) | [notifications/](notifications) |
| **Offers and coupon cards** | [57-promotions](guide/57-promotions.png) | [promotions/](promotions) (printed cards) |
| **Online registration, booking, campaign links** | [80](guide/80-online-settings.png), [81](guide/81-online-links.png), [82](guide/82-public-register.png), [83](guide/83-public-register-filled.png), [84](guide/84-public-register-sent.png), [85](guide/85-public-book.png), [86](guide/86-public-book-done.png), [87](guide/87-online-inbox.png), [88](guide/88-online-review.png) | [public/](public), [QR poster](public/poster-sample.png) |
| **Payroll and payslips** | [a0-payroll](guide/a0-payroll.png) | [payroll/](payroll), [payslip EN](payroll/pdf-slip-en.png), [payslip UR](payroll/pdf-slip-ur.png) |
| **Reports** (list, business, report builder, reminder plan) | [63](guide/63-reports.png), [64](guide/64-business.png), [65](guide/65-builder.png), [66](guide/66-reminders.png) | [reports/](reports), [PDF previews](reports/pdf) |
| **Roles and permissions** | [12-roles](guide/12-roles.png), [13-role-matrix](guide/13-role-matrix.png) | |
| **Settings, institute, setup checklist** | [14-settings](guide/14-settings.png), [15-setup-checklist](guide/15-setup-checklist.png), [16-company](guide/16-company.png) | |
| **Students** (list, profile, profile PDF) | [30-students](guide/30-students.png), [34-student-profile](guide/34-student-profile.png) | [students/](students), [profile PDF](students/16-profile-pdf.png) |
| **Teacher reports** | [67-teacher-reports](guide/67-teacher-reports.png) | [teachers/](teachers) |
| **Timetable and capacity** (teachers × hours, free seats) | [60](guide/60-matrix-teachers.png), [61](guide/61-matrix-capacity.png), [62](guide/62-matrix-rooms.png) | [printed matrix](reports/pdf/matrix-teachers-1.png) |
| **Users** | [11-users-new](guide/11-users-new.png) | |
