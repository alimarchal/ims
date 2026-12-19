# Public pages: online registration and visit booking (module `online`)

Pages anyone can open without signing in, for Facebook / WhatsApp / SMS posts and printed QR posters. Every form is only a
**request**: nothing becomes a student or an enrolment until staff approve it.

Menus: Students, **Online registrations** (`/online`); Messages, **Campaign links** (`/online/links`); Settings & Admin, **Public pages** (`/online/settings`).

## Permissions

| Permission | Allows | Default roles |
|---|---|---|
| `online.view` | See the inbox, a registration, its photo, booked visits | owner, head office admin, branch manager, receptionist |
| `online.review` | Edit, approve, reject a registration | owner, head office admin, branch manager, receptionist |
| `online.settings` | Turn pages on/off, fields, hours, limits, replies; campaign links, QR, posters | owner, head office admin, branch manager |

Approving also needs `students.create` (a student is admitted). Staff see only their own branches; another branch's record is a 404.

## Public addresses (short links)

| Address | Page |
|---|---|
| `/j/{code}` | The link's page: registration, booking or course list (7-character code, case-sensitive) |
| `/j/{code}/register`, `/book`, `/courses` | Another page of the same branch, if switched on |
| `/r/{token}` | Registration status for the applicant (reference, under review / approved / not accepted) |
| `/a/{token}` | The booked visit: change time (3 times at most) or cancel |
| `/o/{code}` | Coupon / offer page (from the promotions module, reused) |

The institute and the branch come **only from the link code**. A branch link fixes the branch; a company-wide link lets the visitor pick
one of the branches that have the page switched on. Unknown, paused, expired and switched-off links all show the same
"page not available" (HTTP 404). Tokens are 32-character HMACs (stored as a hash); no name, mobile or id appears in any URL.

## Registration flow

1. Visitor fills: name, father/guardian (optional), gender, mobile (Pakistani mask, network shown), WhatsApp/SMS opt-in, e-mail, city, CNIC/B-Form (mask), programme, preferred class time, coupon (live check), photo (JPG/PNG/WEBP, 3 MB, 120-6000 px). Each optional field can be switched off per branch.
2. Saved as **pending** with a reference (`R` + 7), the link, channel, UTM tags, coupon, language and a hashed IP. An inquiry (CRM lead) is created, or the open inquiry with the same mobile in that branch is reused; its source follows the link channel.
3. The applicant is sent to `/r/{token}`. If they ticked WhatsApp/SMS (or gave an e-mail) and auto-reply is on, the "received" template goes out through the message outbox. Branch staff with `online.view` get a notification.
4. Staff open the inbox (filters hidden behind the Filters button), see duplicates by mobile/CNIC, can edit with the same masks, then:
   * **Approve & admit**: the student is admitted in one transaction (photo copied, guardian, consent), the inquiry becomes admitted and the enrolment wizard opens with the student, the programme and the coupon filled in. The coupon is redeemed only when the enrolment is saved. A known mobile asks for confirmation first.
   * **Reject** with a reason (kept in history; a new inquiry is closed as lost). The applicant sees "not accepted" with the institute phone, never the reason.

## Booking flow

Visitor picks branch, purpose (counselling, demo class, admission, test), day and a free time. Free times come from the branch
opening hours per weekday, visit length, visitors per slot, days ahead and minimum notice; holidays and closed days of the working
calendar are closed. The visit is a normal CRM **appointment** (admission and test become "visit"), so it shows in Appointments and
the existing reminder job sends the reminder (default 1 day before, consent respected). Each mobile may hold 2 upcoming visits.

## Settings (per branch)

Pages on/off, show fees on the course list, form fields, visit types, opening hours, visit length, capacity, days ahead, notice,
reminder, daily limits (registrations, bookings), auto-reply on/off, notify staff, and the six reply templates in English and Urdu
(placeholders `{name} {reference} {institute} {branch} {phone} {link} {date} {time}`). Switching a page on creates its default link.

**Campaign links**: name, page, branch or all branches, channel, UTM tags, coupon, expiry. Each card shows visits and forms, copy
WhatsApp text, QR PNG, A4 poster PDF/PNG (black and white, English + Urdu), pause/resume.

## Security

* Rate limits: page views 60/min, slot lists 60/min, coupon checks 20/min, form posts 10/min (each its own counter), plus 10 forms per IP per hour and 3 per mobile per day per institute; after 3 forms from one connection a small sum must be answered.
* Anti-spam without captcha: hidden honeypot field, time trap (at least 3 s, at most 2 h), encrypted single-use form token bound to the link and page.
* Double submit: the form token is the idempotency key (unique per institute, advisory lock); a repeat goes to the first result.
* Every write is one DB transaction; bookings lock the branch row and re-check capacity; approve locks the registration.
* Strict validation with the shared masks (`PakistaniMobile`, `Cnic`); DB check constraints on mobile/CNIC/status.
* No leakage: a known student's mobile gets exactly the same answer; another institute's coupon looks unknown; public pages send `no-store`, `noindex` and `no-referrer`.
* Audit log: received, edited, approved, rejected, booked, rescheduled, cancelled.

## Tests

`tests/Feature/Online/*` (Pest, 21 tests): submit, masks, duplicates, idempotency, photo checks, coupon isolation, approve/reject,
booking capacity, holidays, reschedule/cancel, spam, limits, branch and institute isolation, public route list.
Browser: `BASE_URL=… LINKS='{"MAIN.register":"…","MAIN.book":"…","MAIN.courses":"…","campaign":"…"}' node tests/e2e/online.mjs`
(real Chromium; fails on any console error/warning, failed request or overflow).

## Screenshots

`docs/screenshots/public/`: `phone-*` (register, Urdu, coupon, status, booking, courses, unavailable), `tablet-*`, `staff-laptop-*`,
`staff-phone-*` (inbox, bookings, review, settings, links), `poster-sample.pdf/png`.

## Limits (honest)

* Approving admits the student directly with the reviewed data; it does not open the admission wizard step by step.
* Messages are queued in the outbox; real WhatsApp/SMS delivery depends on the configured provider.
* Poster PNG needs `pdftoppm`; without it only the PDF is offered.
* No multi-process load test of the booking lock; covered by row lock + advisory lock and single-process tests.
* All public pages also share the app-wide `public` limit of 30 requests per minute per IP (a busy campus Wi-Fi behind one IP may hit it).
