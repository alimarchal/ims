# IMS — Institute Management System

**Admissions, class seats, fee schedules, collections, reminders, certificates, online registration and double-entry books for computer, language and vocational training institutes, in English and Urdu, on one small server.**

![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![React 19](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)
![Inertia 3](https://img.shields.io/badge/Inertia-3-9553E9)
![PostgreSQL 16–19](https://img.shields.io/badge/PostgreSQL-16%E2%80%9319-4169E1?logo=postgresql&logoColor=white) ![MariaDB 10.11+](https://img.shields.io/badge/MariaDB-10.11%2B-003545?logo=mariadb&logoColor=white) ![MySQL 8](https://img.shields.io/badge/MySQL-8.0.23%2B-4479A1?logo=mysql&logoColor=white)
![Tests: Pest](https://img.shields.io/badge/tests-Pest%204-F28D1A)

Multi-institute and multi-branch, with separate books per branch and a consolidated head-office view. Works fully offline on the office network (no CDN); the internet is only needed for WhatsApp/SMS/e-mail, public online forms and remote access.

> Status: pre-release, built for client demonstrations. Read [Status and known limitations](#status-and-known-limitations) before going live.

## Screenshots

Captured from the running application on the synthetic DEMO institute. Red numbers mark where to click. Full A–Z index: [docs/screenshots/README.md](docs/screenshots/README.md).

| | |
|---|---|
| ![Owner dashboard](docs/screenshots/guide-en/02-dashboard-owner.png)<br>**Dashboard**: students, collections, overdue and trends for one branch or all | ![Today desk](docs/screenshots/guide-en/51-today-desk.png)<br>**Today desk**: who owes what today, call / WhatsApp / remind / promise / collect |
| ![Enrolment seat](docs/screenshots/guide-en/41-enrol-seat.png)<br>**Enrolment**: pace, start date and a free seat counted over the whole course | ![Schedule](docs/screenshots/guide-en/43-enrol-schedule.png)<br>**One course at a time**: course and fee schedules generated automatically |
| ![Timetable matrix](docs/screenshots/guide-en/60-matrix-teachers.png)<br>**Timetable & capacity**: teachers × hours, printable on A4 | ![Daily fee print](docs/screenshots/guide-en/52-fee-day.png)<br>**Daily fee print**: every invoice and receipt of the day by class hour |
| ![Public registration](docs/screenshots/guide-en/83-public-register-filled.png)<br>**Online registration** from Facebook/WhatsApp campaign links, pending until approved | ![Certificates](docs/screenshots/guide-en/93-cert-design.png)<br>**Certificates**: 12 designs, English/Urdu/bilingual, QR verification |
| ![Accounting](docs/screenshots/guide-en/a1-accounting.png)<br>**Accounting**: money in/out, cash ⇄ bank, books updated automatically | ![Report builder](docs/screenshots/guide-en/65-builder.png)<br>**Report builder**: any data, conditions, grouping and totals |
| ![Urdu](docs/screenshots/guide-en/05-dashboard-urdu.png)<br>**Urdu, right-to-left**, everywhere | ![Phone](docs/screenshots/guide-en/06-phone-dashboard.png)<br>**Phone and tablet** layouts |

## What it does

**Front desk**
- Five-step admission with masked CNIC (`00000-0000000-0`) and mobile (`0300-1234567`) fields, network detection, duplicate checks, guardians, documents and a live camera photo.
- Kinds of student documents (domicile, result card ...) are added in Settings > Form lists and show at once in admission, edit and the Documents tab.
- Student profile with fees, enrolments, documents, notes and history; profile PDF, ID cards (CR80, A4 sheets with crop marks), transfer between branches.
- Change status (freeze, inactive, re-join, drop, complete) for one student or many selected ones, with a preview; a frozen or inactive student's hours are free at once, and re-joining offers another hour or room when the old one is full.
- Global search for students, invoices, receipts and certificates; command palette (`Ctrl K`).

**Courses, seats and schedules**
- Courses, programmes (certificates/diplomas made of courses), pace plans (1, 2, 3, 4 hours a day), rooms and labs with seat counts, daily time slots, Pakistan holiday calendar.
- Default rule **one course at a time**: a 3-course certificate runs Word → Excel → PowerPoint in the same slot; regular ~1 month per course, fast track ~15 days, crash ~7 days. Other modes can be selected per programme.
- Enrolment asks for exactly as many hours as the pace has (2 hours a day = 2 hours booked), together or apart, and books a seat in each.
- Seats are reserved for the whole course period, so a lab can never be overbooked.

**Fees and collections**
- Fee schedule generated at enrolment; invoices issued on their due date; late fees by rule; price history with branch overrides and price lock.
- Bulk fee revision with preview and undo; discounts, scholarships, approval-required concessions, coupon codes, offers and printable coupon cards.
- Manual discount at enrolment (an amount or a percentage of the whole fee), switched on or off in Settings; a picture or PDF can be attached to bank transfers and cheques.
- Collect fee (oldest first or chosen lines, advance credit), thermal 80 mm and A4 receipts, void with reason, day book and day closing by cashier.
- Today desk grouped by teacher, class, hour or programme; promise-to-pay; collection sheet PDF; defaulters with ageing.
- Daily fee print: all of a day's invoices/receipts by class hour, printed at once or sent to every student.

**Messages and marketing**
- WhatsApp (click-to-chat without any provider, or Business API), SMS gateway and e-mail; English/Urdu templates; consent per channel; one reminder per student per day; quiet hours.
- Reminder rules (e.g. 5 and 3 days before, on the day, 3/7 days overdue), each on/off; reminder plan report.
- Public pages per branch: online registration (pending until approved), appointment / demo-class booking with self-service reschedule, course list; campaign links with QR posters and visit/form counts; captcha-free anti-spam.
- Inquiries pipeline and appointment calendar with automatic reminders.

**Teaching and certificates**
- Attendance in one tap, marks and grades, teacher reports.
- Certificate eligibility, 12 print designs (300 dpi), English/Urdu/bilingual, unique serials, QR and public verification, special certificates.

**Accounts and payroll**
- Double-entry books per branch through [alimarchal/laravel-chart-of-accounts](https://github.com/alimarchal/laravel-chart-of-accounts): every fee, receipt and expense posts itself.
- Money in/out, cash ⇄ bank, journal vouchers, trial balance, income statement, balance sheet, cash and bank books, general ledger, receivables ageing, month closing.
- Payroll: fixed, per-class, per-hour, per-student or fee-share pay (all students or chosen ones), security deposit, advances, absences over a range of days, own pay period (e.g. 5th to 4th), payslips by hand, approval of one person or all; English/Urdu payslips, "My payslips" for staff.

**Reports**
- Timetable & capacity matrices (teachers × hours, teacher free capacity, classes/labs, courses) printable on A4 portrait or landscape.
- Business report, branch comparison, course profitability, collection efficiency, enrolment trend, fee revision impact, offer performance and more; every report filters, totals, prints and exports CSV.
- Report builder: choose a dataset, columns, conditions, grouping and totals; save and share.

**Administration**
- Multi-institute, multi-branch tenancy; 9 default roles and 108 permissions with per-role editing; audit log with filters; searchable settings page and form lists (districts, qualifications, admission types, documents ...); notifications with sounds; light/dark; English/Urdu with optional Urdu digits.

## Tech stack

| Layer | |
|---|---|
| Back end | Laravel 13, PHP 8.3+, PostgreSQL 16–19, MariaDB 10.11+ or MySQL 8.0.23+ (UUID v7 keys; the money and overlap rules are also enforced inside the database) |
| Front end | Inertia 3, React 19, TypeScript, Tailwind CSS 4, Vite 8; fonts and icons bundled (offline) |
| PDFs | mPDF (Urdu Nastaliq), dompdf |
| Auth and access | Laravel session auth, optional two-step verification, spatie/laravel-permission |
| Accounting | alimarchal/laravel-chart-of-accounts |
| Tests | Pest 4 (800+ tests) |

## Requirements

- PHP 8.3+ with `pdo_pgsql` (PostgreSQL) or `pdo_mysql` (MariaDB, MySQL), `mbstring`, `intl`, `openssl`, `fileinfo`, `ctype`, `json`, `xml`, `dom`, `curl`, `zip`, `tokenizer`, `gd`
- One database: PostgreSQL 16 to 19, MariaDB 10.11+ (XAMPP works) or MySQL 8.0.23+; its dump program (`pg_dump`, `mariadb-dump` or `mysqldump`) for backups
- Composer 2, Node.js 20+ (build only)
- nginx or Apache with PHP-FPM; cron and a queue worker

## First-time installation

Short version below; full steps, web-server and systemd examples and troubleshooting are in [docs/installation.md](docs/installation.md).

```bash
# 1. database: PostgreSQL ...
sudo -u postgres psql -c "CREATE ROLE ims LOGIN PASSWORD 'change-me';"
sudo -u postgres createdb -O ims -E UTF8 -T template0 ims
#    ... or MariaDB / MySQL
sudo mariadb -e "CREATE DATABASE ims CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'ims'@'localhost' IDENTIFIED BY 'change-me'; GRANT ALL ON ims.* TO 'ims'@'localhost';"

# 2. code and dependencies
git clone https://github.com/alimarchal/ims.git && cd ims
cp .env.example .env
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

# 3. install: checks requirements, writes .env, migrates, roles, first institute, branch, owner, books
php artisan ims:install --db-database=ims --db-username=ims --db-password='change-me' \
  --company="Your Institute" --short-name=YI --city=Muzaffarabad \
  --owner-name="Owner" --owner-email=owner@example.com --owner-password='a-strong-password'

# 4. front end (offline bundle) and caches
npm ci --no-audit --no-fund && npm run build
php artisan optimize

# 5. health check
php artisan ims:doctor
```

Or run `bin/install.sh` (same steps, database settings via `IMS_DB_*` variables).

Then set up the background work (required for due-date invoices, late fees, reminders, messages and backups):

```cron
* * * * * cd /path/to/ims && php artisan schedule:run >> /dev/null 2>&1
```

```bash
php artisan queue:work --sleep=2 --tries=3 --max-time=3600   # run under systemd or supervisor
```

Point the web server's document root at `public/`, set `APP_URL` to the address users open (it is printed in QR codes and campaign links), and use HTTPS in production.

## Start with an empty institute (real use)

```bash
php artisan migrate:fresh --seed --empty     # WIPES the database, then sets up a real, empty institute
php artisan ims:fresh --empty --company="My Institute" --owner-email=me@example.pk   # the same, with options
```

`--empty` loads all master data (roles, form lists, holidays, courses, programmes, fee types and rates, rooms, slots, discount schemes, message
templates, accounting books) and one owner login, but no students, staff, documents or money. The owner's password is printed once unless you
set one. Details: [docs/installation.md](docs/installation.md#7-empty-setup-or-demo-data).

## Demo data

```bash
php artisan ims:demo --students=300                # wipes the database and loads the DEMO institute
php artisan ims:accounting:backfill --demo-users   # posts demo vouchers, adds accountant/manager logins
```

| Role | Login (password `password`) |
|---|---|
| Owner | `owner@demo.test` |
| Receptionist | `reception.main@demo.test`, `reception.gd@demo.test` |
| Teacher | `teacher1@demo.test` … `teacher4@demo.test` |
| Accountant | `accountant.main@demo.test`, `accountant.gd@demo.test` |
| Branch manager | `manager.main@demo.test`, `manager.gd@demo.test` |

**Demo only.** These accounts are created by the demo commands; never load demo data on a live system.

## Documentation

- [Installation and troubleshooting](docs/installation.md) · [Operations: deploy, workers, backups, health](docs/operations.md) · [Database](docs/database.md)
- Module guides (English): [docs/guides](docs/guides) — students, billing, today desk, catalog, CRM, messaging, promotions, public pages, accounting, payroll, certificates, reports
- **English user guide** (illustrated, print-ready A4): [Markdown](docs/guides/user-guide-en.md) · [HTML](docs/guides/user-guide-en.html) · [PDF](docs/guides/user-guide-en.pdf)
- **Urdu user guide** with annotated screenshots: [Markdown](docs/guides/urdu/user-guide.md) · [HTML](docs/guides/urdu/user-guide.html) · [PDF](docs/guides/urdu/user-guide.pdf)
- **Client manuals** (using the software only, no installation): [English](docs/guides/client/IMS-User-Manual-English.pdf) · [Urdu](docs/guides/client/IMS-User-Manual-Urdu.pdf). The same text is the help inside the app (`?` on any page).
- Pitch material (Urdu): [short proposal](docs/pitch/proposal-short.md) · [detailed proposal](docs/pitch/proposal-long.md) · [presentation (HTML)](docs/pitch/presentation.html) · [presentation (PowerPoint)](docs/pitch/presentation.pptx)
- Marketplace listing material: [docs/envato](docs/envato)

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan ims:install [--check] [--skip-company]` | First install, or idempotent re-run after an update |
| `php artisan ims:doctor` | Health check: extensions, database, migrations, storage, scheduler/queue heartbeats, last backup |
| `php artisan ims:company:create --name=… --short-name=… --owner-email=…` | Add another institute (separate data and books) |
| `php artisan ims:backup [--encrypt] [--keep=14] [--path=…]` | database backup (`pg_dump`, `mariadb-dump` or `mysqldump`) with retention; `--decrypt=file.enc` to open an encrypted one |
| `php artisan ims:demo [--students=300] [--force]` | Wipe and load the demo institute |
| `php artisan ims:invoices:issue-due` / `ims:invoices:apply-late-fees` | Run the daily billing jobs by hand |
| `php artisan schedule:list` | All scheduled jobs |

## Backups and upgrades

A backup runs once a day at 02:10, or as soon after that as the computer is on (14 kept in `storage/app/backups`). Copy them off the server and keep `storage/app/public` (photos, documents). Restore with `pg_restore --clean --if-exists --no-owner -d ims <file>.dump` (PostgreSQL) or, into an empty database, `gunzip -c <file>.sql.gz | mariadb -u ims -p ims` (MariaDB, MySQL).

Upgrade:

```bash
php artisan ims:backup && php artisan down
git pull && composer install --no-dev -o && npm ci && npm run build
php artisan migrate --force && php artisan ims:install --skip-company -n
php artisan optimize && php artisan queue:restart && php artisan up && php artisan ims:doctor
```

## Testing

```bash
composer install
createdb -U ims -E UTF8 -T template0 ims_test
composer test          # Pest
vendor/bin/pint --test # code style
npx tsc --noEmit       # types
```

## Security

- Tenant isolation: every query is scoped to the institute and the user's branches; cross-tenant tests per module.
- UUID record links (no guessable sequential IDs), role and permission checks on every route, rate limits on public forms and reminders.
- Money is written in single ACID transactions (enrolment + invoices + receipt + ledger entries together) with row locks on the invoices being paid; ledger postings, public forms and messages carry idempotency keys; receipts are voided with a reversing entry, never deleted; closed months are locked.
- Audit log of logins, payments, enrolments and price changes.
- Optional two-step verification and password expiry; provider keys only in `.env`, never shown in the UI; encrypted backups on request.
- These are the project's own reviews and tests, not an independent penetration test.

## Status and known limitations

- **Pre-release.** Verified on PostgreSQL 16 and PHP 8.3; PostgreSQL 17–19 have not been run by the maintainers.
- **Messaging** is tested against faked providers. WhatsApp click-to-chat needs no provider; automatic WhatsApp sending needs a Meta Business API account; SMS needs a gateway. Without keys these channels stay in safe mode (logged, not sent).
- **No online payment gateway** (JazzCash/Easypaisa APIs): payments are recorded at the counter with their method and reference.
- **No native mobile app**: the web app is responsive and works in mobile browsers.
- **No super-admin web console**: platform tasks (new institute, backups, health) are artisan commands.
- **Accounting** follows double-entry rules and is covered by tests but has not been reviewed by a chartered accountant.
- **Sample fees and catalogue** (`--with-catalog`, demo data) are placeholders to replace before charging students.
- **Screenshots** come from the development build on demo data and may differ slightly from later versions.
- **License**: proprietary, all rights reserved by the author unless a separate licence (e.g. a marketplace licence) says otherwise. Open-source dependencies keep their own licences.

## Contributing

Run `vendor/bin/pint --dirty`, `composer test` and `npx tsc --noEmit` before sending changes. New permissions go into `app/Support/Rbac/DefaultRoles.php`; existing institutes receive them when `php artisan ims:install --skip-company -n` is re-run.
