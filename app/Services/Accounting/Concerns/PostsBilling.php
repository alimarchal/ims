<?php

namespace App\Services\Accounting\Concerns;

use Alimarchal\LaravelChartOfAccounts\Exceptions\AccountingException;
use Alimarchal\LaravelChartOfAccounts\Models\BankAccount;
use Alimarchal\LaravelChartOfAccounts\Models\Branch as LedgerBranch;
use Alimarchal\LaravelChartOfAccounts\Models\ChartOfAccount;
use Alimarchal\LaravelChartOfAccounts\Models\JournalEntry;
use Alimarchal\LaravelChartOfAccounts\Models\Party;
use Alimarchal\LaravelChartOfAccounts\Models\PartyAllocation;
use Alimarchal\LaravelChartOfAccounts\Models\PartyDocument;
use Alimarchal\LaravelChartOfAccounts\Models\PartyPayment;
use Alimarchal\LaravelChartOfAccounts\Services\JournalEntryService;
use Alimarchal\LaravelChartOfAccounts\Services\PartyDocumentService;
use Alimarchal\LaravelChartOfAccounts\Services\PartyPaymentService;
use Alimarchal\LaravelChartOfAccounts\Services\PartyService;
use Alimarchal\LaravelChartOfAccounts\Support\Money;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Refund;
use App\Services\Accounting\ChartMap;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Billing -> ledger. Every method is idempotent and convergent: it compares what the IMS document says with what the ledger holds
 * for it (acc_postings) and books only the difference, under a per-source advisory lock, in one transaction. So a listener can be
 * retried, run twice or run late (backfill) and the result is the same.
 *
 *  invoice  : PartyDocument invoice (fee lines -> income accounts by fee head) + credit note to the concession account for discounts,
 *             applied to the invoice; repricing books the difference (adjustment invoice up / credit note down); void undoes all.
 *  payment  : PartyPayment receipt to cash (method cash) or bank, allocations mirror payment_allocations exactly.
 *  refund   : refund document (Dr student receivable / Cr refunds clearing) settled from the receipt's unapplied credit,
 *             + entry Dr refunds clearing / Cr cash|bank.
 *  advance that moves with a student: a refund and a receipt whose money account is ims.branch_clearing instead of cash or bank.
 */
trait PostsBilling
{
    public function syncInvoice(string $companyId, string $invoiceId): string
    {
        return $this->underLock($companyId, 'invoice:'.$invoiceId, function () use ($companyId, $invoiceId): string {
            $invoice = Invoice::query()->with(['lines.feeType', 'student'])->findOrFail($invoiceId);

            if ($invoice->status === InvoiceStatus::Scheduled) {
                return 'skipped';
            }

            return $this->inBranch($companyId, (string) $invoice->branch_id, fn (LedgerBranch $branch) => $this->guard(
                fn () => $invoice->status === InvoiceStatus::Void ? $this->voidInvoiceDocs($invoice) : $this->bookInvoice($invoice, $branch)
            ));
        });
    }

    public function syncPayment(string $companyId, string $paymentId): string
    {
        return $this->underLock($companyId, 'payment:'.$paymentId, function () use ($companyId, $paymentId): string {
            $payment = Payment::query()->with(['allocations.invoice', 'student'])->findOrFail($paymentId);
            $posting = $this->postings('payment', $payment->id)->firstWhere('role', 'receipt');

            if ($payment->status === PaymentStatus::Void) {
                if ($posting === null || $posting->status === 'void') {
                    return 'skipped';
                }

                return $this->inBranch($companyId, (string) $payment->branch_id, fn () => $this->guard(function () use ($posting): string {
                    app(PartyPaymentService::class)->void(PartyPayment::query()->findOrFail($posting->accounting_payment_id));
                    $this->markVoid($posting->id);

                    return 'voided';
                }));
            }

            // Invoices first: an allocation needs the invoice in the ledger.
            foreach ($payment->allocations as $allocation) {
                $this->syncInvoice($companyId, (string) $allocation->invoice_id);
            }

            return $this->inBranch($companyId, (string) $payment->branch_id, fn (LedgerBranch $branch) => $this->guard(function () use ($payment, $posting, $branch): string {
                $result = 'unchanged';

                if ($posting === null) {
                    $this->ensurePeriodFor($payment->received_on->toDateString());
                    $party = $this->ensureParty($payment->student_id, $branch);
                    $service = app(PartyPaymentService::class);
                    $receipt = $service->create($service->validate([
                        'party_id' => $party->id, 'kind' => 'receipt', 'payment_date' => $payment->received_on->toDateString(),
                        'amount' => (string) $payment->amount, 'account_id' => $this->moneyAccount($payment->method->value, $payment->bank_account_id)->id,
                        'method' => $payment->method->value, 'reference' => $payment->number, 'branch_id' => $branch->id,
                        'notes' => 'IMS receipt '.$payment->number,
                    ]));
                    $this->record($payment->company_id, $payment->branch_id, 'payment', $payment->id, 'receipt', 'payment:'.$payment->id.':receipt', payment: $receipt->id);
                    $posting = $this->postings('payment', $payment->id)->firstWhere('role', 'receipt');
                    $result = 'posted';
                }

                return $this->syncAllocations($payment, (int) $posting->accounting_payment_id) ? ($result === 'posted' ? 'posted' : 'allocated') : $result;
            }));
        });
    }

    public function syncRefund(string $companyId, string $refundId): string
    {
        return $this->underLock($companyId, 'refund:'.$refundId, function () use ($companyId, $refundId): string {
            $refund = Refund::query()->with('payment')->findOrFail($refundId);
            $postings = $this->postings('refund', $refund->id);

            if ($refund->status === PaymentStatus::Void) {
                if ($postings->where('status', 'posted')->isEmpty()) {
                    return 'skipped';
                }

                return $this->inBranch($companyId, (string) $refund->branch_id, fn () => $this->guard(function () use ($postings): string {
                    foreach ($postings->where('status', 'posted') as $row) {
                        if ($row->role === 'refund_cash') {
                            app(JournalEntryService::class)->reverse(JournalEntry::query()->findOrFail($row->journal_entry_id), 'Void of refund');
                        } else {
                            $doc = PartyDocument::query()->findOrFail($row->accounting_document_id);
                            PartyAllocation::query()->where('document_id', $doc->id)->get()->each(fn ($a) => app(PartyPaymentService::class)->unallocate($a));
                            app(PartyDocumentService::class)->void($doc);
                        }

                        $this->markVoid($row->id);
                    }

                    return 'voided';
                }));
            }

            if ($postings->isNotEmpty()) {
                return 'unchanged';
            }

            $this->syncPayment($companyId, (string) $refund->payment_id);
            $receipt = $this->postings('payment', $refund->payment_id)->firstWhere('role', 'receipt');

            return $this->inBranch($companyId, (string) $refund->branch_id, fn (LedgerBranch $branch) => $this->guard(function () use ($refund, $receipt, $branch): string {
                $date = $refund->refunded_on->toDateString();
                $this->ensurePeriodFor($date);
                $party = $this->ensureParty($refund->payment->student_id, $branch);
                $clearing = $this->roleAccount('ims.refunds_clearing');
                $documents = app(PartyDocumentService::class);
                $doc = $documents->create($documents->validate([
                    'party_id' => $party->id, 'kind' => 'invoice', 'issue_date' => $date, 'due_date' => $date, 'branch_id' => $branch->id,
                    'reference' => $refund->number, 'notes' => 'IMS refund '.$refund->number.': '.$refund->reason,
                    'lines' => [['chart_of_account_id' => $clearing->id, 'quantity' => 1, 'unit_price' => (string) $refund->amount, 'description' => 'Refund '.$refund->number]],
                ]));
                $doc = $documents->post($doc);
                $this->record($refund->company_id, $refund->branch_id, 'refund', $refund->id, 'refund_doc', 'refund:'.$refund->id.':doc', document: $doc->id);

                if ($receipt !== null) {
                    app(PartyPaymentService::class)->allocate(PartyPayment::query()->findOrFail($receipt->accounting_payment_id), [['document_id' => $doc->id, 'amount' => (string) $refund->amount]]);
                }

                $cash = in_array($refund->method->value, ChartMap::CASH_METHODS, true);
                $moved = $refund->method === PaymentMethod::Transfer;
                $entry = app(JournalEntryService::class)->create([
                    'branch_id' => $branch->id, 'entry_date' => $date, 'voucher_type_id' => $this->voucherTypeId($moved ? 'JV' : ($cash ? 'CPV' : 'BPV'), $branch),
                    'reference' => $refund->number, 'description' => $moved ? $refund->reason.' — '.$party->name : 'Refund '.$refund->number.' paid — '.$party->name,
                    'origin_module' => 'receivables', 'source_document_type' => 'refund', 'source_document_number' => $refund->number, 'source_document_date' => $date,
                    'idempotency_key' => 'refund:'.$refund->id.':cash',
                    'lines' => [
                        ['chart_of_account_id' => $clearing->id, 'debit' => (string) $refund->amount, 'description' => $refund->reason],
                        ['chart_of_account_id' => $this->moneyAccount($refund->method->value, null)->id, 'credit' => (string) $refund->amount, 'description' => $refund->number],
                    ],
                    'auto_post' => true, 'system_generated' => true,
                ]);
                $this->record($refund->company_id, $refund->branch_id, 'refund', $refund->id, 'refund_cash', 'refund:'.$refund->id.':cash', entry: $entry->id);

                return 'posted';
            }));
        });
    }

    /** Desired ledger state of an invoice vs. what is booked; books the difference. Inside inBranch + guard. */
    private function bookInvoice(Invoice $invoice, LedgerBranch $branch): string
    {
        $desired = $this->desiredInvoiceState($invoice);
        $postings = $this->postings('invoice', $invoice->id)->where('status', 'posted');
        $current = $this->bookedInvoiceState($postings);
        $up = [];
        $down = [];

        foreach (array_unique([...array_keys($desired), ...array_keys($current)]) as $accountId) {
            $delta = ($desired[$accountId] ?? 0) - ($current[$accountId] ?? 0);

            if ($delta > 0) {
                $up[$accountId] = $delta;
            } elseif ($delta < 0) {
                $down[$accountId] = -$delta;
            }
        }

        if ($up === [] && $down === []) {
            $this->applyCredits($invoice);
            $this->resyncInvoicePayments($invoice);

            return 'unchanged';
        }

        $party = $this->ensureParty($invoice->student_id, $branch);
        $first = $postings->isEmpty();
        // changes, and an invoice dated in a month that is closed already, are booked today
        $issue = $first && ! $this->monthClosed($invoice->issue_date->toDateString()) ? $invoice->issue_date : CarbonImmutable::parse(max($invoice->issue_date->toDateString(), now()->toDateString()));
        $due = CarbonImmutable::parse(max($invoice->due_date->toDateString(), $issue->toDateString()));
        $names = ChartOfAccount::query()->whereIn('id', array_keys($up + $down))->pluck('account_name', 'id');
        $sequence = $this->postings('invoice', $invoice->id)->count();
        $label = 'IMS invoice '.($invoice->number ?? $invoice->id);

        if ($up !== []) {
            $doc = $this->postDocument('invoice', $party, $branch, $issue, $due, (string) $invoice->number, $label, $up, $names);
            $role = $first ? 'invoice' : 'adjust_up';
            $this->record($invoice->company_id, $invoice->branch_id, 'invoice', $invoice->id, $role, 'invoice:'.$invoice->id.':'.$role.':'.(++$sequence), document: $doc->id);
        }

        if ($down !== []) {
            $doc = $this->postDocument('credit_note', $party, $branch, $issue, $issue, (string) $invoice->number, $label.($first ? ' — concession' : ' — repriced'), $down, $names);
            $this->record($invoice->company_id, $invoice->branch_id, 'invoice', $invoice->id, 'credit', 'invoice:'.$invoice->id.':credit:'.(++$sequence), document: $doc->id);
        }

        $this->applyCredits($invoice);
        $this->resyncInvoicePayments($invoice);

        return $first ? 'posted' : 'adjusted';
    }

    /**
     * account id => signed cents (+ = raises the receivable: income lines; - = lowers it: concession / repricing credits).
     *
     * @return array<int, int>
     */
    private function desiredInvoiceState(Invoice $invoice): array
    {
        $state = [];
        $concession = $this->roleAccount('ims.concession')->id;

        foreach ($invoice->lines as $line) {
            $role = ChartMap::FEE_ROLE[$line->feeType?->income_account_role ?? ''] ?? ChartMap::FEE_ROLE[$line->feeType?->kind?->value ?? $line->feeType?->kind ?? 'other'] ?? 'ims.income.other';
            $account = $this->roleAccount($role)->id;
            $gross = self::lineCents((string) $line->qty, (string) $line->unit_amount);
            $discount = Money::toCents((string) $line->discount_amount);
            $state[$account] = ($state[$account] ?? 0) + $gross;

            if ($discount > 0) {
                $state[$concession] = ($state[$concession] ?? 0) - $discount;
            }
        }

        return array_filter($state, fn (int $cents) => $cents !== 0);
    }

    /**
     * @param  Collection<int, object>  $postings
     * @return array<int, int>
     */
    private function bookedInvoiceState($postings): array
    {
        $state = [];
        $ids = $postings->pluck('accounting_document_id')->filter()->all();

        foreach (PartyDocument::query()->with('lines')->whereIn('id', $ids)->where('status', 'posted')->get() as $doc) {
            $sign = $doc->kind === 'invoice' ? 1 : -1;

            foreach ($doc->lines as $line) {
                $state[(int) $line->chart_of_account_id] = ($state[(int) $line->chart_of_account_id] ?? 0) + $sign * Money::toCents((string) $line->net_amount);
            }
        }

        return array_filter($state, fn (int $cents) => $cents !== 0);
    }

    /**
     * @param  array<int, int>  $amounts  account id => cents
     * @param  Collection<int, string>  $names
     */
    private function postDocument(string $kind, Party $party, LedgerBranch $branch, CarbonImmutable $issue, CarbonImmutable $due, string $reference, string $notes, array $amounts, $names): PartyDocument
    {
        $this->ensurePeriodFor($issue->toDateString());
        $service = app(PartyDocumentService::class);
        $lines = [];

        foreach ($amounts as $accountId => $cents) {
            $lines[] = ['chart_of_account_id' => $accountId, 'quantity' => 1, 'unit_price' => Money::fromCents($cents), 'description' => (string) ($names[$accountId] ?? '')];
        }

        $doc = $service->create($service->validate([
            'party_id' => $party->id, 'kind' => $kind, 'issue_date' => $issue->toDateString(), 'due_date' => $due->toDateString(),
            'branch_id' => $branch->id, 'reference' => $reference !== '' ? $reference : null, 'notes' => $notes, 'lines' => $lines,
        ]));

        return $service->post($doc);
    }

    /** Apply every open credit note of the invoice to its open invoice documents (oldest first). */
    private function applyCredits(Invoice $invoice): void
    {
        $postings = $this->postings('invoice', $invoice->id)->where('status', 'posted');
        $documents = app(PartyDocumentService::class);
        $targets = PartyDocument::query()->whereIn('id', $postings->whereIn('role', ['invoice', 'adjust_up'])->pluck('accounting_document_id'))->where('status', 'posted')->orderBy('id')->get();

        foreach (PartyDocument::query()->whereIn('id', $postings->where('role', 'credit')->pluck('accounting_document_id'))->where('status', 'posted')->orderBy('id')->get() as $credit) {
            $left = Money::toCents($documents->openAmount($credit));
            $plan = [];

            foreach ($targets as $target) {
                if ($left <= 0) {
                    break;
                }

                $open = Money::toCents($documents->openAmount($target)) - (int) collect($plan)->where('document_id', $target->id)->sum('cents');
                $take = min($open, $left);

                if ($take > 0) {
                    $plan[] = ['document_id' => $target->id, 'amount' => Money::fromCents($take), 'cents' => $take];
                    $left -= $take;
                }
            }

            if ($plan !== []) {
                app(PartyPaymentService::class)->applyCredit($credit, array_map(fn ($row) => ['document_id' => $row['document_id'], 'amount' => $row['amount']], $plan));
            }
        }
    }

    /** After an invoice changed: payments already in the ledger that pay it get their allocations re-mirrored. */
    private function resyncInvoicePayments(Invoice $invoice): void
    {
        $paymentIds = DB::table('payment_allocations')->where('company_id', $invoice->company_id)->where('invoice_id', $invoice->id)->pluck('payment_id');

        foreach (Payment::query()->with(['allocations'])->whereIn('id', $paymentIds)->where('status', PaymentStatus::Posted->value)->get() as $payment) {
            $receipt = $this->postings('payment', $payment->id)->where('status', 'posted')->firstWhere('role', 'receipt');

            if ($receipt !== null) {
                $this->syncAllocations($payment, (int) $receipt->accounting_payment_id);
            }
        }
    }

    /** Ledger allocations of a receipt = IMS payment_allocations (per invoice), refund documents untouched. Returns true when changed. */
    private function syncAllocations(Payment $payment, int $receiptId): bool
    {
        $documents = app(PartyDocumentService::class);
        $service = app(PartyPaymentService::class);
        $changed = false;
        $desired = $payment->allocations->groupBy('invoice_id')->map(fn ($rows) => $rows->sum(fn ($a) => Money::toCents((string) $a->amount)));
        $invoiceIds = $desired->keys()->all();
        $existing = PartyAllocation::query()->where('payment_id', $receiptId)->get();
        $docSource = DB::table('acc_postings')->whereIn('accounting_document_id', $existing->pluck('document_id')->all())
            ->where('source_type', 'invoice')->pluck('source_id', 'accounting_document_id');

        // Remove allocations to invoice documents that are no longer (or less) allocated in IMS.
        $byInvoice = $existing->filter(fn ($a) => isset($docSource[$a->document_id]))->groupBy(fn ($a) => (string) $docSource[$a->document_id]);

        foreach ($byInvoice as $invoiceId => $rows) {
            if (($desired[$invoiceId] ?? 0) < $rows->sum(fn ($a) => Money::toCents((string) $a->amount))) {
                $rows->each(fn ($a) => $service->unallocate($a));
                $changed = true;
            }
        }

        $existing = PartyAllocation::query()->where('payment_id', $receiptId)->get();

        foreach ($invoiceIds as $invoiceId) {
            $docs = PartyDocument::query()->whereIn('id', $this->postings('invoice', (string) $invoiceId)->where('status', 'posted')->whereIn('role', ['invoice', 'adjust_up'])->pluck('accounting_document_id'))
                ->where('status', 'posted')->orderBy('id')->get();
            $have = $existing->whereIn('document_id', $docs->pluck('id')->all())->sum(fn ($a) => Money::toCents((string) $a->amount));
            $missing = (int) $desired[$invoiceId] - $have;
            $plan = [];

            foreach ($docs as $doc) {
                if ($missing <= 0) {
                    break;
                }

                $take = min($missing, Money::toCents($documents->openAmount($doc)));

                if ($take > 0) {
                    $plan[] = ['document_id' => $doc->id, 'amount' => Money::fromCents($take)];
                    $missing -= $take;
                }
            }

            if ($plan !== []) {
                $service->allocate(PartyPayment::query()->findOrFail($receiptId), $plan);
                $changed = true;
            }
        }

        return $changed;
    }

    /** Undo everything booked for a voided invoice. Inside inBranch + guard. */
    private function voidInvoiceDocs(Invoice $invoice): string
    {
        $postings = $this->postings('invoice', $invoice->id)->where('status', 'posted');

        if ($postings->isEmpty()) {
            return 'skipped';
        }

        $service = app(PartyPaymentService::class);
        $ids = $postings->pluck('accounting_document_id')->filter()->all();

        PartyAllocation::query()->where(fn ($q) => $q->whereIn('document_id', $ids)->orWhereIn('credit_document_id', $ids))->get()->each(fn ($a) => $service->unallocate($a));

        foreach ($postings->sortByDesc('created_at') as $row) {
            $doc = PartyDocument::query()->find($row->accounting_document_id);

            if ($doc !== null && $doc->status === 'posted') {
                $this->voidDocument($doc);
            }

            $this->markVoid($row->id);
        }

        return 'voided';
    }

    /** Void a party document; its reversal is dated on the document's own date when that is still in the future. */
    private function voidDocument(PartyDocument $doc): void
    {
        if ($doc->issue_date->isFuture()) {
            // The package reverses "today", which may not precede the original entry: reverse on the entry date instead.
            DB::transaction(function () use ($doc): void {
                if ($doc->journal_entry_id !== null) {
                    app(JournalEntryService::class)->reverse(JournalEntry::query()->findOrFail($doc->journal_entry_id), "Void of {$doc->number}", $doc->issue_date->toDateString());
                }

                $doc->forceFill(['status' => 'void', 'voided_on' => $doc->issue_date->toDateString()])->save();
            });

            return;
        }

        app(PartyDocumentService::class)->void($doc);
    }

    /** The student's customer party (created on first use with the student's primary mobile and e-mail). Inside runAs. */
    protected function ensureParty(string $studentId, LedgerBranch $branch): Party
    {
        $companyId = (string) DB::table('students')->where('id', $studentId)->value('company_id');
        $link = DB::table('acc_student_parties')->where('company_id', $companyId)->where('student_id', $studentId)->value('accounting_party_id');

        if ($link !== null && ($party = Party::query()->withoutGlobalScopes()->where('company_id', $this->companies->id())->find($link)) !== null) {
            return $party;
        }

        $student = DB::table('students')->where('company_id', $companyId)->where('id', $studentId)->first(['id', 'admission_no', 'first_name', 'last_name']);
        $contact = fn (string $kind) => DB::table('contact_points')->where('company_id', $companyId)->where('student_id', $studentId)
            ->where('kind', $kind)->where('is_active', true)->orderByDesc('is_primary')->orderBy('created_at')->value('value');
        $code = mb_substr('STU-'.($student->admission_no ?: substr($studentId, -12)), 0, 30);
        $email = $contact('email');

        $service = app(PartyService::class);
        $party = $service->create($service->validate([
            'type' => 'customer',
            'code' => $code,
            'name' => mb_substr(trim($student->first_name.' '.$student->last_name), 0, 255),
            'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'phone' => ($phone = $contact('mobile')) !== null ? mb_substr((string) $phone, 0, 40) : null,
            'payment_terms_days' => 0,
            'receivable_account_id' => $this->roleAccount('ims.receivable')->id,
            'notes' => 'IMS student '.$studentId,
        ]));
        $party->forceFill(['branch_id' => $branch->id])->save();

        DB::table('acc_student_parties')->insert(['company_id' => $companyId, 'student_id' => $studentId, 'accounting_party_id' => $party->id, 'created_at' => now()]);

        return $party;
    }

    /** Cash account for cash, the linked bank account's GL account, else the bank role. Inside runAs. */
    protected function moneyAccount(string $method, ?int $bankAccountId): ChartOfAccount
    {
        if (in_array($method, ChartMap::CASH_METHODS, true)) {
            return $this->roleAccount('cash');
        }

        if ($method === PaymentMethod::Transfer->value) {
            return $this->roleAccount('ims.branch_clearing');
        }

        if ($bankAccountId !== null && ($gl = BankAccount::query()->whereKey($bankAccountId)->value('chart_of_account_id')) !== null) {
            return ChartOfAccount::query()->findOrFail($gl);
        }

        return $this->roleAccount('bank');
    }

    /**
     * Run $fn in a transaction holding a per-source advisory lock, as the given IMS company. A deadlock with another posting is tried
     * again (three attempts in all): only the outermost transaction can do that, so the package's own retry does not help here.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private function underLock(string $companyId, string $key, callable $fn): mixed
    {
        $attempt = 0;

        return app(CurrentTenant::class)->runAs($companyId, null, fn () => DB::transaction(function () use ($key, $fn, &$attempt) {
            if ($attempt++ > 0) {
                $this->forgetBooks();
            }

            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['acc:'.$key]);

            return $fn();
        }, 3));
    }

    /** @return Collection<int, object> */
    protected function postings(string $type, string $sourceId)
    {
        return DB::table('acc_postings')->where('source_type', $type)->where('source_id', $sourceId)->orderBy('created_at')->orderBy('id')->get();
    }

    private function record(string $companyId, string $branchId, string $type, string $sourceId, string $role, string $key, ?int $document = null, ?int $payment = null, ?int $entry = null): void
    {
        DB::table('acc_postings')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => $branchId, 'source_type' => $type, 'source_id' => $sourceId,
            'role' => $role, 'idempotency_key' => $key, 'accounting_document_id' => $document, 'accounting_payment_id' => $payment,
            'journal_entry_id' => $entry, 'status' => 'posted', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function markVoid(string $postingId): void
    {
        DB::table('acc_postings')->where('id', $postingId)->update(['status' => 'void', 'updated_at' => now()]);
    }

    /** Thrown for sources the ledger cannot take (kept for callers that want a clear message). */
    protected function refuse(string $message): never
    {
        throw new AccountingException($message);
    }

    /** qty × unit price in integer paisa without bcmath (qty up to 3 decimals, half away from zero). */
    private static function lineCents(string $qty, string $unit): int
    {
        $unitCents = Money::toCents($unit);
        [$whole, $frac] = array_pad(explode('.', ltrim(trim($qty), '+')), 2, '');
        $negative = str_starts_with($whole, '-');
        $milli = (int) ltrim($whole, '-') * 1000 + (int) str_pad(substr($frac, 0, 3), 3, '0');
        $product = intdiv($milli * $unitCents * 2 + 1000, 2000);

        return $negative ? -$product : $product;
    }
}
