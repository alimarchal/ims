# Offers and coupons (module `promotions`)

Marketing offers built on the existing discount schemes, printable coupon cards, live "send offer" and redemption at enrolment.
Menu: Fees & Billing, Offers & coupons. Report: Reports, Offers performance.

## Permissions

| Permission | Allows | Default roles |
|---|---|---|
| `promotions.view` | See offers, coupons, cards, sends, report | owner, head office admin, branch manager, receptionist |
| `promotions.manage` | Create, edit, pause, delete offers; make and cancel coupons | owner, head office admin, branch manager |
| `promotions.send` | Send an offer to people | owner, head office admin, branch manager, receptionist |

Entering a coupon at enrolment only needs `enrollments.create`.

## How it works

* An **offer** wraps exactly one `discount_schemes` row (percent, flat Rs, or 100 % on registration for "free registration fee"). Billing still enforces money, dates and approval; the offer adds the marketing side: headline and terms in English and Urdu, card design, one-per-student, stackable, branch/program/course scope, pause.
* A **coupon** is a code on an offer: shared (one code for a poster, optional use cap), personal (one person, one use), or a batch of single-use codes for printing. Codes are unique across the system.
* **Redemption** happens when the enrolment is created, in the same transaction, through the billing wizard's coupon field. The saving shows in the wizard total and on the invoice line. A failed enrolment records nothing.

Checks at redemption (each gives a plain message): coupon cancelled or offer paused, coupon expired, offer not started or ended, branch/program/course scope, personal coupon used by someone else, coupon cap reached, scheme cap reached, student already used this offer (one per student), offer not stackable with another chosen discount.

## Coupon cards

On an offer page choose design (classic, bold, ticket, minimal), language (English + Urdu, English, Urdu) and black and white, then print an A4 sheet (10 cards per page) or download a sample as PDF or PNG for WhatsApp. Each card has the institute logo, offer text, code, expiry, terms and a QR to the public page `/o/{code}`. The public page shows only the offer and whether it is valid; it never shows a name, phone or any student data, and unknown codes look the same as invalid ones. PNG needs `pdftoppm` on the server; without it only PDF is offered.

## Send an offer

From the Offers page, an offer page, or a student profile (More, Send offer): choose the offer and coupon (a personal code per person, or one shared code), search people (students, leads, contacts), tick WhatsApp / SMS / email, edit the message, look at the preview and the card, then press Send now after a confirmation showing how many messages will go and how many are skipped. Nothing is sent before that button. People without consent for a channel are skipped and logged. Messages go through the message outbox; the same coupon is not sent twice to the same person on the same day. Sent, redeemed and expired are tracked per coupon and per recipient.

## Screenshots

Offers list `docs/screenshots/promotions/01-offers-*.png`, new offer `02-*`, offer page `03-*`, send page `04-*`, report `05-*`, enrolment coupon box `06-*`, printed sheets at 150 dpi `07-print-*`.

## Limits (honest)

* "Stackable" only controls whether the offer can be chosen together with another discount; billing still applies the single best discount per fee line.
* WhatsApp click-to-chat carries the `/o/CODE` link, not the card image. Email attaches the card as PDF.
* Leads and contacts skipped for lack of consent are logged in the send history, not in the outbox.
* The camera QR scan in the wizard needs a browser with `BarcodeDetector` (recent Chrome/Android); otherwise type the code or paste the link.
* Cancelling an enrolment removes its redemption record, which frees the use.
* A parallel double-spend is guarded by a row lock on the coupon, but there is no multi-process test.
