# IMS operations guide (server, queue, scheduler, backups, health)

Everything runs on one Linux server: PHP 8.3+ (FPM or Apache), PostgreSQL 16..19 (or MariaDB 10.11+ / MySQL 8.0.23+), a queue worker and cron. No Redis, no Node at
runtime (assets are built once with `npm ci && npm run build`), no internet needed (offline first).

## 1. PHP extensions

Required (the installer and `ims:doctor` check them): `pdo_pgsql` or `pdo_mysql`, `mbstring`, `intl`, `openssl`, `fileinfo`, `ctype`, `json`, `xml`,
`dom`, `curl`, `zip`, `tokenizer`, `gd`. **Not needed:** `bcmath` (money is integer paisa), `redis`, `imagick`, `sodium`.
Recommended `php.ini`: `expose_php = Off`, `memory_limit = 256M`, `upload_max_filesize = 12M`, `post_max_size = 16M`, opcache on.

## 2. Cron (the scheduler)

One line in the crontab of the web user (e.g. `sudo crontab -u www-data -e`):

```
* * * * * cd /var/www/ims && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks (`php artisan schedule:list` shows the live list; files `routes/console.php` and `routes/console/*.php`):

| Task | When | What |
|---|---|---|
| `ims:heartbeat:scheduler` | every minute | stamps `storage/app/heartbeat-scheduler` (read by `ims:doctor`) |
| `ims:heartbeat:queue` | every 5 minutes | queues a job that stamps `storage/app/heartbeat-queue` (proves the worker runs) |
| `ims:messages:dispatch` | every minute | sends queued SMS / WhatsApp / e-mail from the outbox |
| `ims:crm:run-campaigns` | every minute | starts scheduled marketing campaigns (consent respected) |
| `ims:crm:appointment-reminders` | every 5 minutes | appointment reminders |
| `ims:accounting:provision --only-missing` | every 10 minutes | books for any new institute / branch (normally done at creation) |
| `ims:messages:schedule-reminders` | hourly | fee due / overdue / class start / birthday reminders per rules |
| `ims:messages:weekly-summary` | hourly (sends at the configured hour) | weekly summary e-mail per branch |
| `ims:notifications:scan` | hourly | in-app alerts (overdue fees, full slots, ...) |
| `ims:teachers:remind` | weekdays 15:40 Asia/Karachi | reminds teachers of pending attendance / marks and upcoming due dates (teacher portal) |
| `ims:teachers:class-soon` | every 5 minutes | notifies a teacher shortly before a class starts |
| `ims:enrollments:progress` | daily 00:20 | starts / completes course runs by date |
| `ims:invoices:issue-due` | daily 00:30 | scheduled instalments become issued invoices |
| `ims:invoices:apply-late-fees` | daily 01:10 | late fines per the late-fee rules |
| `ims:backup` | daily from 02:10 (`IMS_BACKUP_AT`) | database dump, keep 14 (`IMS_BACKUP_KEEP`), encrypted if `IMS_BACKUP_ENCRYPT=true` |
| `ims:notifications:prune` | daily 03:20 | removes old read notifications |
| `ims:accounting:verify` | daily 03:30 | proves the books balance, branches never mix and no posted entry was changed behind the application |
| `ims:messages:prune` | daily 03:30 | trims old outbox rows |
| `ims:certificates:daily-digest` | daily 17:30 Asia/Karachi | "certificates issued today" e-mail |
| `queue:prune-failed --hours=720` | daily | forgets failed jobs older than 30 days |
| `activitylog:clean --force` | weekly | trims the audit log per `activitylog.delete_records_older_than_days` |
| `accounting:run-recurring` | daily 02:00 | the accounting package's recurring vouchers (if any are defined) |
| `accounting:run-auto-reversals` | daily 02:00 | the accounting package's self-reversing accruals (IMS makes none: nothing to do) |

The daily work of the night (enrolments, invoices, late fees, backup, books check, clean-up) needs no computer that runs at night: what was missed is done once,
within five minutes after the scheduler is running again that day. All tasks are idempotent and use `withoutOverlapping()`/`onOneServer()`, so a missed or doubled run is harmless.

## 3. Queue worker

Queue, cache and sessions use the `database` driver (`QUEUE_CONNECTION=database`). Ledger postings, notifications, messages and
accounting provisioning run on the queue, so a worker must always run.

systemd (`/etc/systemd/system/ims-queue.service`):

```ini
[Unit]
Description=IMS queue worker
After=network.target postgresql.service

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/ims
ExecStart=/usr/bin/php artisan queue:work --sleep=2 --tries=3 --max-time=3600 --memory=256
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

`sudo systemctl enable --now ims-queue`. After every deploy: `php artisan queue:restart` (the worker exits gracefully and systemd
starts the new code).

supervisor alternative (`/etc/supervisor/conf.d/ims-queue.conf`):

```ini
[program:ims-queue]
command=/usr/bin/php /var/www/ims/artisan queue:work --sleep=2 --tries=3 --max-time=3600 --memory=256
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=60
stdout_logfile=/var/www/ims/storage/logs/queue.log
```

Live notifications use Server-Sent Events (`/notifications/stream`): with PHP-FPM keep `pm.max_children` >= 2 x concurrent users
(each open tab holds one request for up to 25 s), or set `notifications.sse_seconds` to 0 to fall back to 25-second polling.

## 4. Backups

```
php artisan ims:backup                    # storage/app/backups/<db>-YYYYmmdd-HHMMSS.dump (pg_dump custom format; MariaDB / MySQL: .sql.gz)
php artisan ims:backup --encrypt          # .dump.enc, AES-256-GCM, key IMS_BACKUP_KEY (else APP_KEY)
php artisan ims:backup --keep=30 --path=/mnt/usb/ims
php artisan ims:backup --decrypt=storage/app/backups/ims-20270101-021000.dump.enc
pg_restore --clean --if-exists --no-owner -d ims storage/app/backups/ims-20270101-021000.dump   # PostgreSQL
gunzip -c storage/app/backups/ims-20270101-021000.sql.gz | mariadb -u ims -p ims   # MariaDB / MySQL: into an empty database
```

`pg_dump` must be the same major version as the server or newer (`IMS_PG_DUMP=/usr/lib/postgresql/19/bin/pg_dump`). For MariaDB / MySQL set `IMS_MYSQL_DUMP` when
the dump program is not found; after loading a large backup run `mariadb-check --analyze ims` once, so that the lists stay quick.
If you encrypt with APP_KEY, keep a copy of APP_KEY somewhere safe: without it an encrypted backup cannot be opened.
Copy the backup folder off the machine (USB disk, another server); a backup on the same disk does not survive a disk failure.
Also back up `storage/app/private` (student photos and documents) and `.env`.

## 5. Health check

```
php artisan ims:doctor          # table; exit code 1 if anything FAILS (use it in monitoring)
php artisan ims:doctor --json
```

Checks: PHP version and extensions, APP_KEY / APP_DEBUG, installed marker, queue driver, database version, `btree_gist` and
`pg_trgm` (PostgreSQL) or the triggers (MariaDB, MySQL), pending migrations, failed jobs (24 h), queue backlog, writable storage, free disk, scheduler and queue heartbeats, age
of the last backup.

## 6. Web server and security settings

* HTTPS in production, then `SESSION_SECURE_COOKIE=true` and `IMS_HSTS=true` (default). Sessions are `HttpOnly`, `SameSite=Lax`.
* Content-Security-Policy with a per-request nonce is enforced in production (`IMS_CSP_MODE=enforce|report-only|off`);
  no remote origin is ever allowed (offline first).
* Hide versions: nginx `server_tokens off;`, Apache `ServerTokens Prod` + `ServerSignature Off`, PHP `expose_php = Off`
  (the app also strips `X-Powered-By`).
* Only `public/` is the document root. Student documents live on the private disk (`storage/app/private`), are never served by
  a `/storage/...` URL and are streamed only through authorising controllers.
* Database: see `docs/database.md` section 8 (versions, extensions, least-privilege roles with `REVOKE TRUNCATE`).
* Double-submit guard: the same user repeating the same write (same URL and body) within `IMS_DUPLICATE_WINDOW` seconds (default 15, `0` = off)
  gets the first answer replayed, so a double click or a retried request never makes a second receipt or enrolment. The guard
  stores its keys and locks in the cache, so use a shared cache store (`database` or `redis`) when you run more than one web
  server.

## 7. Deploy / update checklist

```
php artisan down --render="errors::503"
git pull && composer install --no-dev -o && npm ci && npm run build
php artisan migrate --force && php artisan ims:install --skip-company -n   # accounting triggers + roles/permissions + books repair, idempotent
php artisan optimize && php artisan queue:restart
php artisan up && php artisan ims:doctor
```

### Accounting package 3.9 -> 3.10 (once per server)

Nine migrations add columns and indexes to the `accounting_*` tables; no entry, amount or voucher number is changed. A tenth
(`2027_04_10_000001_refresh_accounting_rules`) runs `accounting:sync-db-objects`, which brings the new database rules (`ims:install` runs it too). Do it when nobody is working, with the queue worker stopped, and keep this order.

1. Look at the books as they are now and keep the output (it must be the same in step 6):

   ```
   php artisan ims:accounting:verify
   psql -d ims -c "SELECT e.company_id, e.branch_id, COUNT(DISTINCT e.id) AS entries, SUM(l.base_debit) AS debit, SUM(l.base_credit) AS credit
     FROM accounting_journal_entries e JOIN accounting_journal_entry_lines l ON l.journal_entry_id = e.id
     WHERE e.status = 'posted' GROUP BY 1, 2 ORDER BY 1, 2"
   ```

   (MariaDB / MySQL: the same query with `mariadb ims -e`.) Both amounts of a row must be equal. If `verify` reports problems, stop and solve them first.
2. `php artisan down --render="errors::503"`, then `sudo systemctl stop ims-queue` (supervisor: `supervisorctl stop ims-queue`).
3. `php artisan ims:backup`, copy the file off the server, and write down the running version: `git rev-parse HEAD`.
4. `git pull && composer install --no-dev -o && npm ci && npm run build`
5. `php artisan migrate --force`, then `php artisan ims:install --skip-company -n`.
6. Checks: `php artisan migrate:status --pending` lists nothing; the query of step 1 gives the same rows; `php artisan ims:accounting:verify`
   says OK; `php artisan accounting:verify-ledger` says the hash chain is intact (entries posted before the update are counted as "posted
   before the chain started": that is normal).
7. `php artisan optimize`, `sudo systemctl start ims-queue`, `php artisan up`, `php artisan ims:doctor`. Collect one small fee, open its voucher,
   and run `php artisan ims:accounting:verify` again: it now counts sealed entries.

Going back:

* **Nobody has worked since the update** (site still down): `git checkout <version of step 3> && composer install --no-dev -o && npm ci && npm run build`,
  restore the backup of step 3 into a **new, empty** database (over the updated one `pg_restore --clean` fails, because the new table refers to
  old ones), then `php artisan optimize`, start the worker, `php artisan up`:

  ```
  sudo -u postgres psql -c 'ALTER DATABASE ims RENAME TO ims_after_310'     # kept until everything is checked
  sudo -u postgres createdb -O ims -E UTF8 -T template0 ims
  pg_restore --no-owner -d ims storage/app/backups/<file of step 3>.dump
  php artisan ims:accounting:verify                                         # and the query of step 1
  ```

  MariaDB / MySQL: create an empty database, load the backup into it (section 4) and set `DB_DATABASE` in `.env` to its name.
* **There is new work to keep**: do not restore the backup. With the new code still in place run `php artisan down`, stop the worker, make a new
  backup, check that `php artisan migrate:rollback --pretend --force` names only the nine migrations `2026_11_28_000069` to `2026_12_25_000077` and `2027_04_10_000001`, run
  `php artisan migrate:rollback --force`, and only then check out and build the old version as above. Run
  `php artisan accounting:sync-db-objects` and `php artisan ims:accounting:verify`. Entries keep their amounts and numbers; only the seals are lost.

`ACCOUNTING_BRANCHES_REQUIRE_ASSIGNMENT` (new in the package) has no effect in IMS and must stay off: IMS decides who sees which branch itself
(`docs/guides/accounting.md`, Branch isolation).
