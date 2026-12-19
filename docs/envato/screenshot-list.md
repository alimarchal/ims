# Marketplace screenshot set

Source images: `docs/screenshots/guide/` (1440 px wide, demo data; the red frames and numbers are guide annotations).
For the marketplace, use clean copies without the annotations: re-shoot without the overlay, or take the
same screens from the live demo. (`scripts/guide/shoot.mjs` always annotates today; a clean run needs a small change
that skips the overlay call.) The full A–Z index is in [../screenshots/README.md](../screenshots/README.md).

## Required images

- [ ] **Preview image, 590×300 JPG**: product name, one-line promise ("Admissions, fees, schedules and accounts for
      training institutes"), a cropped dashboard and the receipt.
- [ ] **Thumbnail / icon, 80×80 PNG**: logo mark only, readable at small size.
- [ ] **Screenshots ZIP**, in the order below, named `01-….png`, `02-….png` so the gallery keeps the order.

## Suggested order (about 24 images)

| # | Source file | Caption |
|---|---|---|
| 1 | 02-dashboard-owner.png | Owner dashboard: all branches at a glance |
| 2 | 05-dashboard-urdu.png | Full Urdu interface (RTL) |
| 3 | 06-phone-dashboard.png | Works on phones |
| 4 | 31-admission-person.png | Admission form with input masks |
| 5 | 33-admission-photo.png | Student photo from the webcam |
| 6 | 41-enrol-seat.png | Pick a free seat by teacher, room and hour |
| 7 | 43-enrol-schedule.png | Automatic fee schedule |
| 8 | 50-collect.png | Collect fees in a few clicks |
| 9 | 54-receipt.png | Printable receipt |
| 10 | 52-fee-day.png | Print the whole day's invoices at once |
| 11 | 56-defaulters.png | Defaulters and balances |
| 12 | 58-remind-dialog.png | Fee reminders by WhatsApp, SMS or email |
| 13 | 60-matrix-teachers.png | Teacher × hour student matrix (A4 print) |
| 14 | 61-matrix-capacity.png | Free capacity by teacher and class |
| 15 | 65-builder.png | Report builder |
| 16 | 64-business.png | Business reports for decisions |
| 17 | a1-accounting.png | Double-entry accounting with chart of accounts |
| 18 | a3-fin-reports.png | Income statement and other financial reports |
| 19 | 82-public-register.png | Public online registration (pending until approved) |
| 20 | 85-public-book.png | Public appointment booking |
| 21 | 93-cert-design.png | Certificate designer |
| 22 | 35-id-cards.png | Student ID cards |
| 23 | 13-role-matrix.png | Roles and permissions |
| 24 | 25-fee-revision.png | Fee revision with preview and undo |

## Checks before upload

- [ ] Demo data only: no real names, mobile numbers or CNICs.
- [ ] No `localhost` or private URLs visible (re-shoot `80-online-settings` and `81-online-links` on the demo domain).
- [ ] Payroll and promotions screens have data (empty in the current demo shots; add a payroll run and an offer first).
- [ ] Same theme and browser zoom across all images.
