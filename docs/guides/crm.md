# Inquiries, appointments, contacts and campaigns (CRM)

Module key `crm`. Everything works offline; messages go through the Messaging module (see `messaging.md`). Screens: `docs/screenshots/crm/` (`-1440` desktop, `-390` phone, `-urdu` right-to-left).

## Who can do what
| Permission | Meaning | Receptionist | Branch manager / head office | Owner |
|---|---|---|---|---|
| `crm.view` | see inquiries, contacts, Today | yes | yes | yes |
| `crm.manage` | add / edit / assign / convert inquiries, add contacts | yes | yes | yes |
| `appointments.view` / `appointments.manage` | calendar, book appointments | yes | yes | yes |
| `crm.import` | import / export contacts | no | yes | yes |
| `crm.campaigns` | create and see campaigns | no | yes | yes |

Everything is scoped to the signed-in branch(es); another branch's or company's record is a 404.

## Inquiries (Students > Inquiries, `/crm/leads`)
- **New inquiry**: name plus one phone (or e-mail) is enough; optional courses, source, assignee, best time to call, follow-up date. While typing, existing students, inquiries and contacts with the same number or e-mail are shown (it never blocks you).
- **Pipeline**: new, contacted, appointment, visited, admitted, lost. Lost needs a reason. The tiles on top filter the list. Booking an appointment moves the inquiry to *appointment*.
- **History**: log calls, WhatsApp chats and notes; setting a follow-up date puts the person on the receptionist's **Today** page.
- **Start admission** opens the admission wizard. The wizard does not read the prefill yet (see `docs/design/requests/crm-to-students.md`); when the student is saved the inquiry is marked *admitted* automatically (matched by the remembered id or the phone / e-mail).
- **Permission to message** is off by default; tick it only when the person said yes. **Stop messages** opts the person out of every campaign.

## Appointments (`/crm/appointments`)
Counselling, visit, demo class and fee follow-up with date, time, duration, staff, room and an optional reminder (1 hour, 3 hours, 1 day before). A warning (not a block) shows when the staff member or room is already booked. Day / week calendar (a list on phones). Statuses: scheduled, done, no-show, cancelled.
Reminders: `ims:crm:appointment-reminders` (every 5 minutes, scheduler) queues a message to the person **only if they agreed** and sends the assigned staff an in-app "Appointment soon" notification. Each is sent once.
**Today** (`/crm/today`): today's appointments, inquiries to call, new unassigned inquiries and fee follow-ups.

## Contacts and import (Messages > Contacts)
A contact is someone who is not (yet) a student, e.g. an old student list. Phones are stored as +92 numbers; the same phone or e-mail cannot exist twice, and numbers already belonging to students are not imported.
Import (`crm.import`): **File** (CSV or Excel .xlsx, up to 20,000 rows / 8 MB; sample template downloadable) -> **Columns** (auto-detected, fix if needed) -> **Check** (dry run of the whole file: new / already exists / problem, with the skipped rows downloadable as CSV) -> **Permission**.
On the last step choose which channels these people agreed to and tick *I confirm these contacts agreed to receive messages*; the confirmation, your name and the time are stored on the import log. Without it contacts are saved but can never be messaged. Optional tags and source; the import runs as a queued job in chunks with a progress bar. Excel needs the PHP `zip` extension; otherwise save as CSV. Export (CSV) is on the Contacts page.
Run a queue worker (`php artisan queue:work`) for imports and campaigns.

## Campaigns (Messages > Campaigns, `crm.campaigns`)
1. **Who**: students (course, fee status, student status), inquiries (status, course), imported contacts (tags, source).
2. **Message**: channels (WhatsApp, SMS, e-mail), language (English / Urdu, right-to-left), a messaging template or your own text with `{name}`.
3. **Review**: how many match, how many will receive it, how many are left out (no consent, opted out, no number) per group.
4. **Send**: now or later. Sending honours quiet hours and the daily cap of the Messaging settings; WhatsApp in link mode waits for staff to press Open WhatsApp.
The report shows waiting / sent / failed / skipped per channel with the reason. Every campaign message ends with "Reply STOP to unsubscribe." (Urdu: بند کرنے کے لیے STOP لکھیں۔). A STOP reply opts the number out everywhere once the messaging module forwards it (`docs/design/requests/crm-to-messaging.md`); until then use **Stop messages** on the person. Limit: 5,000 people per campaign.

## Known gaps
- Admission prefill and automatic STOP forwarding need small changes in the students / messaging modules (request files above).
- Dedicated menu icons need `lib/icons.ts` keys (`crm-to-ui.md`); existing icons are used.
- Imported text is not translated; server messages are English.
