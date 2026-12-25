# Installation

This guide installs IMS on a fresh Linux server (Ubuntu 24.04 is used in the examples) or on a single office PC
that serves the institute's local network. Every command below was run on a clean clone and an empty database
before release; the output you should see is noted where it matters.

- Day-to-day operation (deploys, workers, backups, health checks): [operations.md](operations.md)
- Database design and roles: [database.md](database.md)
- Urdu user guide for staff: [guides/urdu/user-guide.md](guides/urdu/user-guide.md)

## 1. Requirements

| Component | Version | Notes |
|---|---|---|
| PHP | 8.3 or newer | CLI and FPM |
| PHP extensions | `pdo_pgsql` or `pdo_mysql`, `mbstring`, `intl`, `openssl`, `fileinfo`, `ctype`, `json`, `xml`, `dom`, `curl`, `zip`, `tokenizer`, `gd` | `ims:install --check` lists anything missing |
| Composer | 2.x | |
| PostgreSQL | 16 to 19 | extensions `btree_gist` and `pg_trgm` (both *trusted*: the database owner can create them, no superuser needed) |
| or MariaDB / MySQL | 10.11+ / 8.0.23+ | an empty `utf8mb4` database, see [MariaDB and MySQL](#mariadb-and-mysql) |
| Node.js | 20 or newer (22 LTS recommended) | only to build the front end; not needed at run time |
| Web server | nginx or Apache with PHP-FPM | |
| `pg_dump`, or `mariadb-dump` / `mysqldump` | same major version as the server or newer | used by `ims:backup` (`IMS_PG_DUMP`, `IMS_MYSQL_DUMP` set another path) |
| Disk / RAM | 2 GB RAM, 10 GB disk for a single institute | photos and PDFs live in `storage/` |

The application has **no CDN or remote dependency at run time**: fonts, icons and scripts are bundled by the
build. Internet is needed only to send WhatsApp/SMS/e-mail, to serve the public online forms, and for remote access.

Ubuntu packages:

```bash
sudo apt install -y php8.3-cli php8.3-fpm php8.3-pgsql php8.3-mbstring php8.3-intl php8.3-xml php8.3-curl \
  php8.3-zip php8.3-gd unzip git nginx postgresql postgresql-contrib
# Composer: https://getcomposer.org/download/   Node.js: https://nodejs.org/ (or your distribution's nodejs 22)
```

## 2. Database

Create a role and an empty UTF-8 database owned by it:

```bash
sudo -u postgres psql -c "CREATE ROLE ims LOGIN PASSWORD 'change-me';"
sudo -u postgres createdb -O ims -E UTF8 -T template0 ims
```

### MariaDB and MySQL

Set `DB_CONNECTION=mariadb` (or `mysql`), `DB_PORT=3306` and the other `DB_*` values in `.env`, or give `--db-connection=mariadb` to `ims:install`. Everything else is
the same: the same screens, rules and figures. The database must be empty and use `utf8mb4`. Where the binary log is on (the default of MySQL 8), an administrator
runs `SET GLOBAL log_bin_trust_function_creators = 1;` first and adds `log_bin_trust_function_creators = 1` under `[mysqld]` in `my.cnf`; otherwise the server refuses
to create the triggers. `php artisan ims:doctor` checks this. With XAMPP use host `127.0.0.1`, port `3306`.

A split owner/app role setup for stricter installs is described in [database.md](database.md) (section 8).

## 3. Get the code and install

```bash
git clone https://github.com/alimarchal/ims.git /var/www/ims
cd /var/www/ims
cp .env.example .env
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
```

Composer also downloads the chart-of-accounts package (`alimarchal/laravel-chart-of-accounts`) from GitHub, so the
server needs access to `github.com` during this step.

Run the installer. It checks the requirements, writes the database settings and `APP_KEY` into `.env`, migrates,
creates the roles and permissions, the first institute, its first branch, the owner account and the accounting books:

```bash
php artisan ims:install \
  --db-host=127.0.0.1 --db-database=ims --db-username=ims --db-password='change-me' \
  --company="Moon Creations Institute" --short-name=MCSIT --city=Muzaffarabad \
  --branch-name="Head Office" --branch-code=HO \
  --owner-name="Owner" --owner-email=owner@example.com --owner-password='a-strong-password' \
  --with-catalog
```

- Leave out any option to be asked interactively.
- `--with-catalog` loads a starter catalogue of computer/IT courses, programmes, typed rooms and **sample fees**;
  edit or replace the fees before charging students.
- `--check` only prints the requirement table.
- Before the database settings are written, the table shows `PostgreSQL >= 16 | WARN | not reachable yet`; this is
  expected and the install continues. `built assets | WARN` disappears after the next step.
- The installer is safe to run again (`php artisan ims:install --skip-company -n` after an update).

Build the front end (offline bundle):

```bash
npm ci --no-audit --no-fund
npm run build
php artisan optimize
```

Shortcut: `bin/install.sh` runs `composer install`, the asset build, `ims:install` and `optimize` in one go
(database settings through `IMS_DB_HOST`, `IMS_DB_DATABASE`, `IMS_DB_USERNAME`, `IMS_DB_PASSWORD`; `IMS_SKIP_NPM=1` skips the build).

Set the public address in `.env` (used in printed QR codes, campaign links and public forms), then `php artisan optimize` again:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ims.example.com
```

## 4. Background work: scheduler and queue worker

Both are required. Without them invoices are not issued on their due date, late fees and reminders do not run,
messages are not sent and the nightly backup does not happen.

Scheduler (crontab of the web user):

```cron
* * * * * cd /var/www/ims && php artisan schedule:run >> /dev/null 2>&1
```

Queue worker (systemd unit; a supervisor example is in [operations.md](operations.md)):

```ini
# /etc/systemd/system/ims-queue.service
[Unit]
Description=IMS queue worker
After=network.target postgresql.service

[Service]
User=www-data
WorkingDirectory=/var/www/ims
ExecStart=/usr/bin/php artisan queue:work --sleep=2 --tries=3 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl enable --now ims-queue
```

`php artisan schedule:list` shows every scheduled job (invoice issue at 00:30, late fees 01:10, backup 02:10,
reminders hourly, message dispatch every minute, and others).

## 5. Web server

nginx:

```nginx
server {
    listen 80;
    server_name ims.example.com;
    root /var/www/ims/public;
    index index.php;
    client_max_body_size 20m;
    server_tokens off;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

Permissions:

```bash
sudo chown -R www-data:www-data /var/www/ims/storage /var/www/ims/bootstrap/cache
```

Use HTTPS in production (for example `certbot --nginx`), then set `SESSION_SECURE_COOKIE=true`.
For an office-only install, the PC's LAN address (for example `http://192.168.1.10`) works without a domain.

## 6. Check the installation

```bash
php artisan ims:doctor
```

Expected on a new server: `0 failed`. The three warnings `scheduler heartbeat`, `queue worker heartbeat` and
`last backup` clear on their own once the cron, the worker and the first nightly backup have run (or run
`php artisan ims:backup` now).

Open the site and sign in with the owner e-mail and password given to the installer. The **Setup checklist**
(Academics) walks through branches, courses, programmes, rooms, time slots, fee types, fee rates and the calendar.

## 7. Empty setup or demo data

### Empty setup (real use)

```bash
php artisan migrate:fresh --seed --empty
```

This **wipes the database** and sets up one institute that is ready for its first student:

* **Loaded:** roles and permissions, institute, head office and owner login, districts, qualifications, phone networks, blood groups, student
  statuses and the other form lists, holidays, courses, programmes, fee types and rates, pace plans, rooms, time slots, discount schemes, message
  templates and reminder rules, certificate designs, chart of accounts and accounting periods.
* **Not loaded:** students, guardians, contacts, enrolments, invoices, receipts, attendance, marks, leads, payroll, vouchers, demo staff.

The courses, programmes and fee rates are a starting catalogue: check and change the prices before the first admission. `--empty` does not depend
on `APP_ENV` or `IMS_SEED_DEMO`. Laravel asks for confirmation in production (`--force` skips it). Without `--empty`, `migrate:fresh --seed`
behaves as before.

Name the institute and the owner in `.env` (all optional), or use the options of `ims:fresh`, which does the same:

```bash
# .env: IMS_SETUP_COMPANY, IMS_SETUP_SHORT_NAME, IMS_SETUP_CITY, IMS_SETUP_BRANCH_NAME, IMS_SETUP_BRANCH_CODE,
#       IMS_SETUP_OWNER_NAME, IMS_SETUP_OWNER_EMAIL, IMS_SETUP_OWNER_PASSWORD
php artisan ims:fresh --empty --company="My Institute" --short-name=MI --city=Mirpur --owner-email=me@example.pk
```

Without values the institute is called "My Institute" and the owner is `owner@ims.test`. Without a password a random temporary one is **printed
once** and must be changed at the first sign-in. After changing `.env`, run `php artisan config:clear` if the configuration is cached.

### Demo data (evaluation only)

```bash
php artisan ims:demo --students=300            # WIPES the database, then loads a demo institute
php artisan ims:accounting:backfill --demo-users   # posts the demo vouchers and adds accountant/manager logins
```

`ims:demo` refuses to run in production unless `--force` is given. Demo logins (password `password`):
`owner@demo.test`, `reception.main@demo.test`, `reception.gd@demo.test`, `teacher1@demo.test` … `teacher4@demo.test`,
`accountant.main@demo.test`, `manager.main@demo.test`. **Never use these on a live system.**

## 8. More institutes on one server

```bash
php artisan ims:company:create --name="Second Institute" --short-name=SI --city=Mirpur \
  --owner-name="Owner" --owner-email=owner@second.example --with-catalog
```

Each institute has its own users, branches, numbering and books; data never crosses between them.

## 9. Backups and restore

- Nightly at 02:10: `ims:backup --keep=14` writes `storage/app/backups/<db>-<date>.dump`.
- Manual: `php artisan ims:backup`; encrypted: `php artisan ims:backup --encrypt` (key `IMS_BACKUP_KEY`, else `APP_KEY`; keep the key outside the server).
- Decrypt: `php artisan ims:backup --decrypt=storage/app/backups/ims-20270101-021000.dump.enc`
- Restore into an empty database:

```bash
pg_restore --clean --if-exists --no-owner -d ims storage/app/backups/ims-20270101-021000.dump
gunzip -c storage/app/backups/ims-20270101-021000.sql.gz | mariadb -u ims -p ims   # MariaDB / MySQL: into an empty database
```

Copy backups off the server regularly (USB disk, another PC or cloud storage) and also keep `storage/app/public`
(photos, documents).

## 10. Upgrading

```bash
cd /var/www/ims
php artisan ims:backup
php artisan down
git pull
composer install --no-dev -o
npm ci && npm run build
php artisan migrate --force
php artisan ims:install --skip-company -n     # accounting triggers, new permissions and accounting books, idempotent
php artisan optimize
php artisan queue:restart
php artisan up
php artisan ims:doctor
```

An update that brings accounting package 3.10 has extra checks and a way back: `docs/operations.md` section 7.

## 11. Running the tests (developers)

```bash
composer install            # with dev dependencies
createdb -U ims -E UTF8 -T template0 ims_test
composer test               # Pest; uses DB_DATABASE=ims_test from phpunit.xml
```

## 12. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `composer install` fails on `alimarchal/laravel-chart-of-accounts` | The package is downloaded from GitHub. Allow `github.com` (and ideally `codeload.github.com`); when the zip download is blocked Composer falls back to `git clone`, which needs `git` installed. |
| `could not find driver` | `php8.3-pgsql` (pdo_pgsql) or `php8.3-mysql` (pdo_mysql) is missing for the PHP that runs the command or FPM. |
| `permission denied to create extension "btree_gist"` | The database is not owned by the application role, or the provider does not allow these extensions. Make the role the owner (`ALTER DATABASE ims OWNER TO ims`) or ask the provider to enable `btree_gist` and `pg_trgm`. |
| `ims:install` shows `PostgreSQL not reachable yet` | Normal before the `--db-*` options are written to `.env`. If migration then fails, check host, port, password and `pg_hba.conf`. |
| Blank page or `Vite manifest not found` | Run `npm ci && npm run build`. |
| Public form "Send" fails, or QR codes / campaign links point to `localhost` | `APP_URL` in `.env` must be the address people use; then `php artisan optimize`. |
| Invoices not issued, reminders not sent, `ims:doctor` warns about heartbeats | The cron or the queue worker is not running (section 4). |
| WhatsApp/SMS show "Not connected (safe mode)" | Expected until keys are set in `.env`. WhatsApp works in click-to-chat mode without keys. |
| `ims:backup` fails with a `pg_dump` version error | Install a `pg_dump` of the server's major version or newer and set `IMS_PG_DUMP=/usr/lib/postgresql/19/bin/pg_dump`. |
| "Page expired" (419) after login | Session cookie not stored: check `APP_URL`, HTTPS with `SESSION_SECURE_COOKIE=true`, and that `storage/` is writable. |
| Camera does not start in New admission | Browsers allow the camera only on HTTPS or `localhost`; use HTTPS or the "Upload instead" button. |
| Too many forms from one IP on the public page | Built-in anti-spam: after 3 forms the page asks a small sum; the limits are in Public pages → Daily limits. |
