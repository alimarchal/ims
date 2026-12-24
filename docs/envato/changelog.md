# Changelog

Format: `version (date)`. Dates are placeholders until the first marketplace release.

## 1.0.0 (YYYY-MM-DD) — first public release

**Added**
- Students and admissions: five-step admission, input masks for CNIC and mobile, camera photo, documents, ID cards, profile PDF, branch transfer.
- Catalogue: courses, programmes, pace plans, rooms and time slots, Excel import/export, holiday calendar.
- Enrolment with seat booking over the whole course and "one course at a time" sequencing.
- Billing: fee rates with history, automatic schedules and invoices, late fees, bulk fee revision with undo, discounts, coupons, offers and coupon cards.
- Collections: collect fee, thermal/A4 receipts, day book, Today desk, promises, defaulters, daily fee print by hour.
- Messaging: WhatsApp (click-to-chat / Business API), SMS, e-mail, templates in English and Urdu, reminder rules, consent, quiet hours.
- Public pages: online registration, appointment booking, course list, campaign links and QR posters, anti-spam.
- CRM: inquiries pipeline and appointment calendar.
- Attendance, marks, certificates (12 designs, QR verification, special certificates).
- Accounting (double-entry per branch), financial statements, month closing; payroll and payslips.
- Reports: timetable & capacity matrices, business report, decision reports, report builder.
- Administration: multi-institute and multi-branch, roles and permissions, audit log, notifications and sounds, English/Urdu, dark mode.
- Operations: `ims:install`, `ims:doctor`, `ims:backup` (encryption, retention), `ims:demo`.
- Documentation: installation guide, module guides, Urdu user guide (HTML/PDF).

**Improved before release**
- Every dropdown can be searched; one filter bar on all lists; pages use the full width and work on phones; student edit uses the same steps as admission.
- Enrolment: exact number of hours per pace, hours together or apart, room choice, manual discount, optional attachment for bank transfers and cheques.
- Change status for one or many students with a preview; re-join with another hour or room.
- Courses, programmes, rooms, pace plans, fee types and discounts are deactivated instead of deleted.
- Settings page with search, form lists, student document types; new audit log screen.
- Payroll: pay setup with a live example, share from chosen students, absence over a range of days, own pay period, payslip by hand, approval of one person.
- Financial statements, invoices, receipts and timetables on one letterhead; fee-day print for many students on A4 or 80 mm.
- `migrate:fresh --seed --empty`: an empty institute with all master data.

**Fixed before release**
- Public forms accepted the right anti-spam answer only on the first try (stale token after a validation error).
- Today-desk reminders left the amount and course empty in the message text.
