# Dashboard, reports and search

## Dashboard (`/dashboard`)
The page depends on your role (owner and head office, branch manager, accountant, receptionist, teacher). Tiles are links: tap one to open
the matching report or list. Numbers are cached for 60 seconds. "All branches" (head office) shows the branch comparison table.
![Owner](../screenshots/dashboard/01-owner-1440.png)
![Receptionist on a phone](../screenshots/dashboard/04-reception-390.png)

* Receptionist: today's admissions and collections (yours and the branch total), overdue invoices to phone (tap the number), classes starting today.
* Accountant: receivables, ageing, collections by method (today / month), receipts by method for the fiscal year, refunds and discounts.
* Teacher: today's classes with room, time and students.
* Charts work offline, follow dark mode and Urdu (right to left); hover or tap a point for the value.

## Reports (`/reports`)
Fee collection (group by day, branch, method or collector), defaulters with ageing, admissions, student strength by program and slot,
teacher and slot occupancy, discounts given, fee revision impact, branch comparison (head office only).
Every report: quick search, hidden **Filters** (dates, branch, method ...), column chooser, **Views** (save your favourite filters),
totals for ALL matching rows, **Print** (A4 or black and white; print after choosing "Rows 100" for long lists) and **Export CSV**
(streamed, opens in Excel with Urdu text). Print and CSV need the `reports.export` permission.
![Report](../screenshots/dashboard/06-report-collection-grouped-1440.png)

## Search
The box on the dashboard (and the Ctrl+K palette once it calls the endpoint, see `docs/design/requests/dashboard-to-ui.md`) finds students
by name, admission number, CNIC or phone, and invoices, receipts and certificates by number. You only get what your role may open in your branch.

## Permissions
`dashboard.view`, `reports.view`, `reports.export`, `reports.branch_comparison`, `search.use`. Defaults: head office all; branch manager and accountant
dashboard + reports + export; viewer reports (no export); receptionist, teacher, certificate officer dashboard + search.

## Demo install
`php artisan ims:demo [--students=300] [--force]` drops every table, migrates, seeds roles and the demo institute
(owner@demo.test / password; reception.main@demo.test, teacher1@demo.test). It refuses to run in production without `--force`.

## Optional AI insights
The card appears only if `App\Services\Messaging\Ai\InsightWriter` exists with `enabled()` and `insights(array $summary, string $locale): array`
(configurable in `config/modules/dashboard.php`). It receives totals only, never student data.
