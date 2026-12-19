# Live demo: credentials sheet

These logins exist only in the demo data created by `php artisan ims:demo`. They must never exist on a real
installation. All demo accounts use the password **`password`**.

| Role | Email | What the buyer can try |
|---|---|---|
| Owner (all branches) | `owner@demo.test` | Head-office dashboard, branches, roles, settings, reports, accounting |
| Branch manager, Main | `manager.main@demo.test` | One-branch dashboard, fee revision, matrix reports |
| Branch manager, GD | `manager.gd@demo.test` | Separate branch books and data |
| Receptionist, Main | `reception.main@demo.test` | Admission with camera photo, enrolment wizard, collections, receipts |
| Receptionist, GD | `reception.gd@demo.test` | Same, second branch |
| Accountant, Main | `accountant.main@demo.test` | Money in/out, vouchers, statements |
| Accountant, GD | `accountant.gd@demo.test` | Same, second branch |
| Teacher | `teacher1@demo.test` … `teacher4@demo.test` | Today's classes, attendance, marks |

Super admin (creating new institutes) is a server command (`php artisan ims:company:create`); it has no web login
and is not part of the demo.

## Public pages (no login)

Open **Online → Links** as the owner to copy the current public links: course list, online registration form and
appointment booking. Submissions arrive in **Online → Inbox** as *pending* until staff approve them.

## Keeping the demo clean

Reset the data every night so visitors always see the same state:

```cron
30 3 * * * cd /var/www/ims && php artisan ims:demo --force && php artisan ims:accounting:backfill --demo-users >> /dev/null 2>&1
```

`ims:demo` drops all tables first, so use this only on the dedicated demo database. The accountant and manager
logins come from `--demo-users`, which works only when `APP_ENV=local`; on a demo server with `APP_ENV=production`,
create those two roles' users from **Users → New** once after each reset, or list only the owner, receptionist and
teacher logins.

Recommended demo-site settings:

- Messaging providers left on the **log** driver, so no real WhatsApp, SMS or email is sent.
- Backups to a local folder only; delete old files with `ims:backup --keep=3`.
- Show a banner or login-page note: "Demo data resets nightly. Do not enter real personal information."
