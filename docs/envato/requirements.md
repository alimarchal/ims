# Requirements

## Server

| | Minimum | Recommended |
|---|---|---|
| OS | Any Linux with PHP-FPM (Ubuntu 22.04/24.04 used in the guide) | Ubuntu 24.04 LTS |
| PHP | 8.3 | 8.3 or 8.4 |
| PHP extensions | pdo_pgsql, mbstring, intl, openssl, fileinfo, ctype, json, xml, dom, curl, zip, tokenizer, gd | + opcache |
| Database | PostgreSQL 16 (extensions `btree_gist`, `pg_trgm`) | PostgreSQL 16–19 |
| Web server | nginx or Apache | nginx |
| Composer | 2.x | |
| Node.js | 20 (build only) | 22 LTS |
| Background | cron every minute + one queue worker (systemd/supervisor) | |
| Access | SSH | |
| RAM / disk | 2 GB / 10 GB | 4 GB / 40 GB for several branches with photos |

**Not supported:** shared hosting without SSH, cron or PostgreSQL; MySQL/MariaDB (the schema uses PostgreSQL features
such as exclusion constraints and trigram search).

Tested by the author: PHP 8.3.6, PostgreSQL 16, Node.js 22, Chromium-based browsers.

## Browsers

Current Chrome, Edge, Firefox and Safari on desktop; Chrome and Safari on Android/iOS. The camera photo needs HTTPS
(or `localhost`).

## Optional services

| Service | Needed for |
|---|---|
| Meta WhatsApp Business API | Fully automatic WhatsApp (click-to-chat works without it) |
| SMS gateway (HTTP) | SMS reminders |
| SMTP | E-mail receipts and reminders |
| Domain + TLS certificate | Public online forms, campaign links and remote access |

## Listing fields

- Software version: Laravel 13, PHP 8.3+, PostgreSQL 16–19
- Compatible browsers: Chrome, Firefox, Safari, Edge
- Files included: PHP, JavaScript (TypeScript/React), CSS, SQL migrations, documentation (Markdown, HTML, PDF)
- High resolution: yes · Layout: responsive · Languages: English, Urdu (RTL)
