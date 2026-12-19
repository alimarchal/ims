# Messaging guide

Messages (WhatsApp, e-mail, SMS) are queued in an outbox and sent by a scheduler. Everything works offline except the final call to a provider.

## Daily use (receptionist)
- **Messages** (`/messages`): the outbox. Filter by status, resend, cancel. WhatsApp rows in *click-to-chat* mode stay "queued" until you press **Open WhatsApp**, send the chat, then **Mark sent**.
- **New message** (`/messages/compose`): 1) choose students (program, branch, status, fees due), 2) write or pick a template, 3) check recipient and consent counts, send. People who did not agree to a channel are skipped and logged as `skipped: no consent`.
- Screens: `docs/screenshots/messaging/`.

## Templates and rules
- **Templates**: 8 defaults in English and Urdu (Urdu is shown right-to-left). Placeholders: `{student_name} {amount} {due_date} {balance} {institute} {branch} {receipt_no} {course}`. The editor has a live preview; "Reset" restores the default.
- **Reminder rules**: N days before due, on due date, N days overdue, class start, birthday. Choose channels, send time and branch. Reminders are created once per student, invoice, offset and channel (no duplicates).

## Automation
Run the Laravel scheduler (`php artisan schedule:work`, or cron `* * * * * php artisan schedule:run`).
- `ims:messages:schedule-reminders` (hourly), `ims:messages:dispatch` (every minute, retries with backoff 2m/10m/1h/6h, max 5 attempts), `ims:messages:weekly-summary` (weekly fee-schedule e-mail to the recipients set under Providers), `ims:messages:prune` (daily).
- Quiet hours (default 21:00-08:00) and the daily cap defer sending, never drop it.
- Events: payment posted sends a receipt, student admitted sends a welcome, certificate issued sends "certificate ready".

## Providers (`/messages/settings`, needs `messages.settings`)
Secrets live only in `.env`; the page shows configured / not configured, never the value, and has a test-send button.
- WhatsApp `link` (default, offline): `WHATSAPP_MODE=link`.
- WhatsApp `cloud` (Meta Cloud API): `WHATSAPP_MODE=cloud`, access token, phone number id, app secret and verify token in `.env` (see `config/messaging.php`). Templates must be approved in Meta as `ims_<key>`. Webhook URL: `/api/v1/webhooks/whatsapp` (signature verified). A reply of STOP turns off WhatsApp consent; START turns it on.
- SMS: `log` (default) or a generic HTTP gateway with `{to}` and `{message}` placeholders. Pakistan numbers become +92.
- E-mail: standard Laravel mail settings.
- AI (optional): `DEEPSEEK_API_KEY` in `.env` plus the company switch. Only for drafting/translating a message (a person approves it) and a dashboard insights paragraph. Personal data is scrubbed from prompts; a daily call budget applies. Without a key the AI buttons are hidden.

## Permissions
`messages.view`, `messages.send`, `messages.settings`, `messages.templates`, `messages.rules`, `ai.use`. Receptionist: view + send. Accountant: view. Branch manager and owner: all.
