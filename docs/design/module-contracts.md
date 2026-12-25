# Cross-module contracts (binding; created by the lead, Phase 2)

Module owners and their DBs (own DB per agent: run artisan/tests with DB_CONNECTION=pgsql DB_DATABASE=<db>):
students=ims_stu, catalog_fees=ims_cat, billing=ims_bill, accounting=ims_acc, certificates=ims_cert, messaging=ims_msg, dashboard=ims_dash.
Migration timestamp ranges (only create migrations inside your own range): students 2026_12_31_*, catalog 2027_01_01_*, billing 2027_01_02_*,
accounting 2027_01_03_*, certificates 2027_01_04_*, messaging 2027_01_05_*, dashboard 2027_01_06_*. The core tables/models already exist
(see docs/database.md; models App\Models\{Lookup,Student,Academic,Calendar,Fee,Billing,Certificate,Messaging}\*).
Changing a table of another module: write the request in `docs/design/requests/<from>-to-<owner>.md` and carry on; never edit their files.

## Domain events (plain classes, `readonly` public string ids + `companyId` + `branchId`; fired AFTER commit with `DB::afterCommit` / `ShouldDispatchAfterCommit`)
* `App\Events\Students\{StudentAdmitted(studentId), StudentTransferred(studentId, fromBranchId, toBranchId)}` (owner: students)
* `App\Events\Calendar\CalendarChanged(fromDate)` (owner: catalog)
* `App\Events\Billing\{InvoiceIssued(invoiceId), InvoiceVoided(invoiceId, reason), InvoiceRepriced(invoiceId, oldTotal, newTotal), PaymentPosted(paymentId), PaymentVoided(paymentId, reason), RefundIssued(refundId)}` (owner: billing; billing must create ALL these event classes in its first minutes; accounting/messaging listen)
* `App\Events\Certificates\CertificateIssued(issueId)` (owner: certificates)
Listeners that need a tenant must run inside `CurrentTenant::runAs($companyId,$branchId,...)`; queued listeners use the database queue.

## Services other modules call
* Messaging (owner messaging; create the class signatures FIRST): `App\Services\Messaging\Messenger::queue(string $templateKey, Model $recipientOwner /*Student|Guardian*/, array $vars = [], ?array $channels = null /* null = per opt-in + rule */, ?string $attachmentPath = null, ?\Carbon\CarbonInterface $at = null): array /* MessageOutbox[] */` and `Messenger::whatsappLink(string $phone, string $text): string` (wa.me link, no network). Consent: a channel is used only if the contact point has the matching opt-in flag.
* Capacity/scheduling (owner billing): `App\Services\Enrollment\CapacityService::freeSeats(roomId,slotId,from,to): int`, `::assertAvailable(...)`, `ScheduleGenerator::preview(array $input): SchedulePlan` / `::create(Student,array): Enrollment` (writes items + invoices in one DB transaction, status scheduled), `ScheduleRebuilder::shiftFrom(Enrollment,Carbon,string $reason)` (a person's decision), `CalendarReschedule::apply(company,branch,from,reason)` (called on CalendarChanged).
* Fee lookup (exists): `App\Services\Fees\FeeRateResolver`; calendar (exists): `App\Services\Calendar\WorkingCalendar`.
* Accounting (owner accounting): only `App\Services\Accounting\AccountingBridge` talks to the COA package; it listens to billing events. Other modules never call package classes.
* PDF/print: mPDF through `App\Services\Pdf\PdfFactory` (owner billing creates it first; Urdu capable, bundled fonts, 80mm receipt + A4 + B/W flag); certificates have their own renderer.

## Routes/names
Each module prefixes route names with its module (`students.*`, `catalog.*`, `fees.*`, `enrollments.*`, `invoices.*`, `payments.*`, `accounting.*`, `certificates.*`, `messages.*`, `reports.*`). `dashboard` route is defined by the dashboard module. Student admission wizard (students) ends by redirecting to `enrollments.create` (billing) with `?student=<uuid>`.
Public (unauthenticated) routes only: certificate verification `/c/{code}` and `/api/v1/certificates/verify/{code}` (certificates), WhatsApp webhook (messaging, signature verified).
