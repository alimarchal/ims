# Browser QA report (end-to-end, real Chromium)

Date: 2026-12-19 · Branch `claude/vibrant-ride-kak41w` · Server `php artisan serve` on a freshly migrated and seeded DB
(`ims:demo --students=60`, ledger provisioned and backfilled), `IMS_CSP_MODE=enforce`, `QUEUE_CONNECTION=sync`.
Browser: headless Chromium (Playwright), offline: any request to a host other than the app counts as a **high** defect.

## How to run

```bash
php artisan migrate:fresh --seed && php artisan ims:demo --force --students=60
php artisan serve --port=8742 &
BASE_URL=http://127.0.0.1:8742 node tests/e2e/journeys.mjs            # all journeys (or: reception owner teacher ...)
KINDS=desktop,phone BASE_URL=http://127.0.0.1:8742 node tests/e2e/crawl.mjs   # every menu entry of every role
```

| File | Purpose |
|---|---|
| `tests/e2e/lib.mjs` | Launch, viewports, issue recorder (console errors, CSP violations, failed/external requests, HTTP 5xx), quick a11y/layout audit |
| `tests/e2e/journeys.mjs` | Scripted role journeys (steps pass/fail + screenshots) -> `storage/app/qa-journeys.json` |
| `tests/e2e/crawl.mjs` | Opens every nav entry of 7 roles -> `storage/app/qa-crawl.json` |

Demo log-ins use the password `password`. The QA run also needs these users:

- `manager.gd@demo.test` (GD branch manager): `php artisan ims:accounting:backfill --demo-users` creates it.
- `cert@demo.test` (certificate officer, MAIN) and `hoadmin@demo.test` (head office admin): add them in *Users*.

## Results

**Journeys: 54/54 steps pass, and the console gate is clean**: zero console errors and warnings, zero failed or external requests (final run, after the fixes below).
The Pest suite passes in full: **645 tests, 7,747 assertions**.

| Journey | Steps | What is proven |
|---|---|---|
| Reception (desktop) | 10/10 | Admission wizard. The camera is unavailable in headless mode, so the photo comes from the **Upload instead** fallback (it opens the file picker). Then *Save & enrol*, a programme pick, the seat map (70 bookable seats, `aria-pressed`), the payment step, enrolment confirmed, the Collect fee screen, and the receipt PDF (200, `application/pdf`). |
| Accountant | 5/5 | Money out -> Rent 12,500 (posted voucher `CPV-MAIN-…`). Trial balance, income statement (Rent Expense row) and cash book all open. Trial balance CSV export works. |
| Branch manager (GD) | 7/7 | The branch switcher offers only GD. MAIN student profile, edit, admission-form PDF, MAIN receipt and receipt PDF by URL all return **404**. |
| Owner | 6/6 | Fee revision wizard: "all fees currently at 2,500 -> 3,000", then *Also invoices not yet issued*, preview (3,000 shown), apply with a reason, then **undo** (state "undone"). The roles matrix (Receptionist) shows 104 permission toggles. |
| Teacher | 3/3 | Marks list (16 own rows). Marks sheet: 42/40 is refused because Save is disabled (validation works), 35/40 saves ("Marks saved"). Attendance: room/slot pickers. The demo teacher has no class in the chosen slot today. |
| Certificate officer | 5/5 | Eligible list, then the issue wizard (template, language, preview), then Issue ("1 certificate(s) issued"). The register shows the code. The **public verify page** `/c/{code}` works for a guest on a phone: VALID, masked surname, no external request. An unknown code gives 404. |
| Tablet 768x1024 (touch) | 6/6 | Dashboard, students, admission, collect and invoices have no horizontal overflow. The drawer menu opens by tap and groups expand by tap. |
| Laptop 1024x768 (touch) | 6/6 | Same screens. The sidebar stays visible at this width. |
| Phone 360x740 | 6/6 | Same screens. The menu drawer works. |

**Crawl: 416 page loads** (7 roles x their menus, desktop + phone; owner 54 pages, head office 53, branch manager 40, receptionist 24, accountant 19, certificate officer 10, teacher 8):

- no external requests
- no CSP violations
- no horizontal overflow
- every menu entry returns 200

The one console error seen came from a 404 of a CSS file while another agent was rebuilding assets, not from the app.

## Defects found

| # | Severity | Defect | Status |
|---|---|---|---|
| 1 | High | Every 403/404/419/429/500 page (for example a branch manager opening another branch's student) was **unstyled**: the framework error page uses inline `<style>` without the CSP nonce, so the enforced CSP blocked it. | **Fixed**: `resources/views/errors/minimal.blade.php` (nonce, Apple-style card, *Back to dashboard*). Regression in `HardeningTest`. |
| 2 | High (CI) | The full PHPUnit run died part-way ("Premature end of PHP process") after the notifications tests. The SSE stream called `set_time_limit()` inside the test process. | **Fixed**: only called outside tests. Full suite runs to the end. |
| 3 | Medium | The catalog rule "course category X only in room kinds …" was stored but never enforced at booking. | **Fixed**: `ScheduleGenerator` calls `RoomRules::assertAllowed()` in the plan, so preview and commit both refuse (`room_kind_not_allowed`). Regression in `CapacityTest`. |
| 4 | Medium | Earlier crawl: 6,066 px horizontal overflow on two owner pages, and 21 unnamed `x-cloak` buttons. | Not reproduced in the final crawl (fixed with the module pages). |
| 5 | Low | Touch screens: table/list checkboxes were 18 px (WCAG 2.5.8 asks for 24 px). | **Fixed**: 24 px minimum under `pointer: coarse`. |
| 6 | Low | Hidden file inputs behind the drop zone and camera were reported as unlabelled fields. | **Fixed**: `aria-hidden` (the visible button is the control). |
| 7 | Low | Phone: inline links (names and phone numbers inside lists) and sortable column headers are under 24 px tall. | Open (inline links are exempt in WCAG; sort headers are acceptable). |
| 8 | Info | Under this shared dev server (`php artisan serve`, 6 workers, other agents building), the slowest pages were 8–9.5 s to network-idle: `/messages/compose`, `/admin/branches`, `/promotions`. | Re-measure on PHP-FPM + OPcache before go-live. |
| 9 | Info | A transient 500 on `/marks/items/{id}` was traced to a pending migration (`enrollment_attempts`) on the QA DB. | Fixed by `php artisan migrate`. `ims:doctor` reports pending migrations. |

| 10 | High | A **branch transfer was not atomic**. The student's move committed first, and the enrolment move ran afterwards in separate transactions (`StudentTransferred` was dispatched after commit). If the new branch refused the enrolment (no fee rate, seat rule…), the student ended up at the new branch while the old enrolment was already closed and its scheduled invoices deleted. | **Fixed**: the event is dispatched inside the transfer transaction and `EnrollmentTransfer::handle` wraps both sides, so it is all or nothing. Regression in `Billing/TransactionIntegrityTest`. |
| 11 | High | **Double submit**: a double click or a retried request on *Collect* / *Enrol* created a second receipt or enrolment. | **Fixed**: `PreventDuplicateSubmissions` middleware (web). It applies when the same user sends the same method, URL and body within `IMS_DUPLICATE_WINDOW` (15 s). Concurrent duplicates are serialized by a cache lock, and the second request gets the first one's redirect or JSON replayed (`X-Idempotent-Replay: 1`). An optional `X-Idempotency-Key` header extends this to 1 h. Validation errors and refused rules are never remembered. |

Refusals by design are recorded as console 404s in the manager journey. These are the expected outcome, not defects.

## Transactions (ACID) and double submit

Every multi-step write runs in one PostgreSQL transaction. Pest tests inject a failure at the **last** step and assert that
nothing changed: row counts of every touched table, the gapless numbering counters and the audit trail.

| Operation | Single transaction | Failure-injection test | Double submit |
|---|---|---|---|
| Enrolment + course runs + discounts + fee schedule + first invoices | yes (`ScheduleGenerator::create`, room row locked) | `Billing/TransactionIntegrityTest` | HTTP replay (test) |
| Receipt + allocations + receipt number | yes (invoices locked `FOR UPDATE`) | same file: no receipt and no consumed number. The next receipt is `…000001`. | HTTP replay (test) |
| Branch transfer (student + transfer record + enrolments + invoices) | yes (fixed, #10) | same file | status lock (`transfer_conflict`) |
| Payroll approve: run + security ledger + journal voucher | yes (advisory lock per branch + run row lock) | `Payroll/PayrollIntegrityTest` | second approve refused (`payroll_not_draft`) and books nothing |
| Payroll pay: line + payment voucher | yes | same file | second pay refused (`payroll_line_paid`) |
| Coupon redemption inside the enrolment | yes (scheme rows locked) | `Promotions/RedemptionIntegrityTest`: a failed enrolment does not use up a capped coupon | cap enforced under lock |

**Billing -> ledger** is deliberately *not* in the cashier's transaction. The events dispatch after commit, and a queued,
idempotent listener (`acc_postings` idempotency keys, 5 retries) posts the journal. This keeps a ledger outage from blocking
the cash counter. Two things cover the gap:

- `ims:accounting:verify` runs daily and reports any missing posting.
- `ims:accounting:backfill` is idempotent and repairs it.

If the owner wants strict same-transaction posting instead, switch the billing events to in-transaction dispatch. That only works on the
`database` queue, which makes it a transactional outbox.

## Browser console gate

`tests/e2e/lib.mjs` records every console **error and warning**, hydration messages (high), CSP violations (high), failed or
external requests and HTTP 5xx. `journeys.mjs` and `crawl.mjs` end with a gate that lists them and exits with code 1 when any
remain, so a CI job fails on a single console warning. Refusals the manager journey asserts (403/404 by URL) are the only
console lines filtered out.

## Screenshots (`docs/screenshots/qa/`, 38 images)

| Group | Files |
|---|---|
| Reception | `01`–`09` (dashboard, admission steps, photo upload fallback, enrolment seat map, payment, done, collect) |
| Accountant | `10`–`12` |
| Branch isolation | `13`–`14` (styled 404) |
| Owner | `15`–`21` (fee revision what, who, preview, applied, undo confirm, undone, roles matrix) |
| Teacher | `22`–`24` |
| Certificate officer | `25`–`28` (wizard, preview, issued, public verify on a phone) |
| Viewports | `30-tablet-*`, `31-laptop-*`, `32-phone-*`, `39-phone-menu` |
