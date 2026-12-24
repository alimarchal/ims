# Item description (draft)

**Title (max ~100 chars):**
IMS – Institute Management System: Admissions, Fees, Seats, Certificates & Accounts (Laravel + React)

**Category suggestion:** PHP Scripts → Project Management Tools / Education (CodeCanyon)

**Tags:** institute management, training institute, computer institute, school management, fee management, student
management, admission, certificates, attendance, accounting, payroll, laravel, react, inertia, postgresql, urdu, rtl,
multi-branch, whatsapp reminders, online registration

---

## Short pitch

Run a computer, language or vocational training institute from one screen: admissions with camera photo, seat-aware
enrolment, automatic fee schedules and invoices, a "Today desk" for collections, WhatsApp/SMS/e-mail reminders,
online registration and booking pages, certificates with QR verification, double-entry books per branch, payroll and
printable capacity reports. English and Urdu (right-to-left), works offline on the office network.

## Why institutes buy it

- **More fees collected, on time.** Due-date invoices, late fees by rule, reminder rules (5/3 days before, on the day,
  overdue) and a daily desk that shows who owes what, with call/WhatsApp/remind buttons.
- **No overbooked labs.** Seats are counted per room and hour over the whole course; teacher × hour matrices show free
  capacity at a glance and print on A4.
- **Courses that run in sequence.** A certificate made of Word, Excel and PowerPoint runs one course at a time in the
  same slot: regular 1 h/day (~1 month per course), fast track 2 h (~15 days), crash 4 h (~7 days).
- **Grows with branches.** Separate numbering and books per branch, a consolidated head-office view, transfers between
  branches, several institutes on one server.
- **Marketing built in.** Campaign links and QR posters for Facebook/WhatsApp, online registration that stays pending
  until approved, appointment booking with self-service reschedule, coupons and offers.
- **Trustworthy records.** ACID transactions, voids instead of deletes, locked months, audit log, nightly backups.

## Highlights

- Laravel 13, PHP 8.3+, PostgreSQL 16–19, Inertia 3, React 19, TypeScript, Tailwind 4
- 9 default roles, 108 permissions, editable per role
- English + Urdu (RTL) interface, Urdu certificates and payslips, optional Urdu digits
- Responsive: desktop, tablet, phone
- Offline-first: no CDN; fonts and icons bundled
- 12 certificate designs (300 dpi), ID cards (CR80, A4 sheets)
- Thermal 80 mm and A4 receipts, daily fee print by class hour
- Report builder plus 15+ ready reports, CSV export, print layouts
- One-command installer (`php artisan ims:install`) and health check (`ims:doctor`)
- 500+ automated Pest tests

## What you get

- Full source code (PHP, TypeScript/React)
- Installation guide and troubleshooting (English)
- Module guides (English) and a complete illustrated user guide in Urdu (Markdown, HTML, PDF)
- Demo data command (`ims:demo`) to explore every screen

## Requirements (summary)

PHP 8.3+ (pdo_pgsql, mbstring, intl, gd, zip, xml, curl), PostgreSQL 16–19, Composer 2, Node.js 20+ for the build,
cron and a queue worker. Shared hosting without SSH, cron or PostgreSQL is **not** supported. Details: requirements.md.

## Honest notes

- WhatsApp works without any provider in click-to-chat mode; fully automatic WhatsApp needs a Meta Business API
  account, SMS needs your gateway. Message costs are paid to those providers.
- No online payment gateway is included; payments are recorded at the counter (cash, bank, cheque, JazzCash, Easypaisa
  references).
- No native mobile app; the web app is responsive.
- Platform tasks (adding an institute, backups) are command-line tools, not a web console.
