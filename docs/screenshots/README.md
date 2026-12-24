# Screenshots

All pictures were captured from the running application (real Chromium) on the synthetic **DEMO** institute.
Names, phone numbers and amounts are invented. Widths: `1440` / `-d` = desktop, `390` / `-m` = phone, `-ur` = Urdu.

- **`guide-en/`** and **`guide-ur/`**: annotated screenshots (numbered arrows, English and Urdu screens) used by the
  [English user guide](../guides/user-guide-en.md), the [Urdu user guide](../guides/urdu/user-guide.md), the help inside IMS
  and the [presentation](../pitch/presentation.html). The table below links the English ones; the Urdu ones have the same names.
  Regenerate with `node scripts/guide/shoot.mjs` against a running demo (`BASE_URL=…`, `ONLY=60,61`).
- The other folders belong to the module guides in [docs/guides](../guides) and were taken while each module was built.

## A–Z

| Topic | Annotated (guide) | More |
|---|---|---|
| **Accounting** (money in/out, vouchers, books) | [a1-accounting](guide-en/a1-accounting.png), [a2-money-out](guide-en/a2-money-out.png), [a3-fin-reports](guide-en/a3-fin-reports.png) | [accounting/](accounting) |
| **Admission** (5 steps, camera photo) | [31-admission-person](guide-en/31-admission-person.png), [32-admission-contacts](guide-en/32-admission-contacts.png), [33-admission-photo](guide-en/33-admission-photo.png) | [students/](students) |
| **Appointments and inquiries (CRM)** | [89-crm-leads](guide-en/89-crm-leads.png), [8a-crm-appointments](guide-en/8a-crm-appointments.png) | [crm/](crm) |
| **Attendance and marks** | [90-attendance](guide-en/90-attendance.png), [91-marks](guide-en/91-marks.png) | [certificates/](certificates) |
| **Audit log** | [17-audit](guide-en/17-audit.png) | |
| **Branches** | [10-branches](guide-en/10-branches.png) | |
| **Calendar and holidays** | [23-calendar](guide-en/23-calendar.png) | [catalog/](catalog) |
| **Certificates** (design, language, issue, verify, 300 dpi samples) | [92](guide-en/92-cert-eligible.png), [93](guide-en/93-cert-design.png), [94](guide-en/94-cert-language.png), [95](guide-en/95-cert-issued.png), [96](guide-en/96-certificates.png), [97](guide-en/97-cert-verify.png) | [certificates2/](certificates2) (e.g. [classic gold](certificates2/classic_gold-300dpi.png)) |
| **Collections: Today desk, collect fee, reminders** | [50-collect](guide-en/50-collect.png), [51-today-desk](guide-en/51-today-desk.png), [58-remind-dialog](guide-en/58-remind-dialog.png), [59-remind-sent](guide-en/59-remind-sent.png) | [collections/](collections), [collection sheet A4](collections/05-collection-sheet-a4.png) |
| **Courses, programmes, pace plans, rooms** | [20-courses](guide-en/20-courses.png), [21-program](guide-en/21-program.png), [22-rooms](guide-en/22-rooms.png), [27-pace-plans](guide-en/27-pace-plans.png) | [catalog/](catalog), [catalog2/](catalog2) (Excel import) |
| **Dashboards** (owner, reception, teacher, Urdu, phone) | [02](guide-en/02-dashboard-owner.png), [03](guide-en/03-dashboard-reception.png), [04](guide-en/04-dashboard-teacher.png), [05](guide-en/05-dashboard-urdu.png), [06](guide-en/06-phone-dashboard.png) | [dashboard/](dashboard) |
| **Daily fee print** (hour by hour, A4 / thermal) | [52-fee-day](guide-en/52-fee-day.png) | [A4](reports/pdf/feeday-all-a4-01.png), [thermal](reports/pdf/feeday-thermal-1.png), [list](reports/pdf/feeday-list-1.png) |
| **Defaulters** | [56-defaulters](guide-en/56-defaulters.png) | |
| **Discounts and coupons** | [26-discounts](guide-en/26-discounts.png) | |
| **Enrolment** (programme, seat, discounts, schedule, payment) | [40](guide-en/40-enrol-program.png), [41](guide-en/41-enrol-seat.png), [42](guide-en/42-enrol-discounts.png), [43](guide-en/43-enrol-schedule.png), [44](guide-en/44-enrol-payment.png), [45](guide-en/45-enrol-done.png), [46](guide-en/46-enrolment-show.png) | [billing/](billing) |
| **Fee rates and fee revision** | [24-fee-rates](guide-en/24-fee-rates.png), [25-fee-revision](guide-en/25-fee-revision.png) | [qa/](qa) (revision preview, apply, undo) |
| **ID cards** | [35-id-cards](guide-en/35-id-cards.png) | [A4 sheet](students/23-id-cards-a4-sheet.png), [front and back](students/21-id-card-front-back.png) |
| **Invoices, receipts, day book** | [53-invoices](guide-en/53-invoices.png), [54-receipt](guide-en/54-receipt.png), [55-daybook](guide-en/55-daybook.png) | [billing/](billing) |
| **Layout, login, dark mode, Urdu** | [01-login](guide-en/01-login.png), [b0-appearance](guide-en/b0-appearance.png) | [layout/](layout), [ui/](ui) |
| **Messages** (outbox, compose, templates, rules, providers) | [70](guide-en/70-messages.png), [71](guide-en/71-compose.png), [72](guide-en/72-templates.png), [73](guide-en/73-rules.png), [74](guide-en/74-providers.png) | [messaging/](messaging) |
| **Notifications and sounds** | [b1-notification-sounds](guide-en/b1-notification-sounds.png), [b2-notifications](guide-en/b2-notifications.png) | [notifications/](notifications) |
| **Offers and coupon cards** | [57-promotions](guide-en/57-promotions.png) | [promotions/](promotions) (printed cards) |
| **Online registration, booking, campaign links** | [80](guide-en/80-online-settings.png), [81](guide-en/81-online-links.png), [82](guide-en/82-public-register.png), [83](guide-en/83-public-register-filled.png), [84](guide-en/84-public-register-sent.png), [85](guide-en/85-public-book.png), [86](guide-en/86-public-book-done.png), [87](guide-en/87-online-inbox.png), [88](guide-en/88-online-review.png) | [public/](public), [QR poster](public/poster-sample.png) |
| **Payroll and payslips** | [a0-payroll](guide-en/a0-payroll.png) | [payroll/](payroll), [payslip EN](payroll/pdf-slip-en.png), [payslip UR](payroll/pdf-slip-ur.png) |
| **Reports** (list, business, report builder, reminder plan) | [63](guide-en/63-reports.png), [64](guide-en/64-business.png), [65](guide-en/65-builder.png), [66](guide-en/66-reminders.png) | [reports/](reports), [PDF previews](reports/pdf) |
| **Roles and permissions** | [12-roles](guide-en/12-roles.png), [13-role-matrix](guide-en/13-role-matrix.png) | |
| **Settings, institute, setup checklist** | [14-settings](guide-en/14-settings.png), [15-setup-checklist](guide-en/15-setup-checklist.png), [16-company](guide-en/16-company.png) | |
| **Students** (list, profile, profile PDF) | [30-students](guide-en/30-students.png), [34-student-profile](guide-en/34-student-profile.png) | [students/](students), [profile PDF](students/16-profile-pdf.png) |
| **Teacher reports** | [67-teacher-reports](guide-en/67-teacher-reports.png) | [teachers/](teachers) |
| **Timetable and capacity** (teachers × hours, free seats) | [60](guide-en/60-matrix-teachers.png), [61](guide-en/61-matrix-capacity.png), [62](guide-en/62-matrix-rooms.png) | [printed matrix](reports/pdf/matrix-teachers-1.png) |
| **Users** | [11-users-new](guide-en/11-users-new.png) | |
