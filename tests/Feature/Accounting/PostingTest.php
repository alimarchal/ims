<?php

namespace Tests\Feature\Accounting;

use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Fee\DiscountScheme;
use App\Models\Fee\FeeType;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\PaymentPosted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** Billing events -> ledger: balanced, branch-stamped, idempotent, void / reprice / refund / discount, verify + backfill + provision. */
class PostingTest extends AccountingTestCase
{
    public function test_company_and_branches_are_provisioned_with_the_school_chart_and_fixes(): void
    {
        $result = $this->bridge()->provision($this->company->id);

        $this->assertNotNull(DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id'));
        $this->assertSame(2, DB::table('branches')->where('company_id', $this->company->id)->whereNotNull('accounting_branch_id')->count());
        $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');
        $this->assertSame('PKR', DB::table('accounting_currencies')->where('is_base', true)->value('code'));
        $this->assertSame(7, (int) DB::table('accounting_companies')->where('id', $ledger)->value('fiscal_year_start_month'));
        $this->assertSame('receivables', DB::table('accounting_chart_of_accounts')->where('company_id', $ledger)->where('account_code', '1104')->value('control_type'), 'fee receivable is a control account');
        $this->assertTrue(DB::table('accounting_chart_of_accounts')->where('company_id', $ledger)->where('account_code', '2108')->exists(), 'refund clearing account added');
        $this->assertTrue(DB::table('accounting_voucher_types')->where('company_id', $ledger)->where('code', 'CRV-'.$this->branchA->code)->exists(), 'per-branch voucher series');
        // monthly periods cover today
        $this->assertTrue(DB::table('accounting_periods')->where('company_id', $ledger)->where('start_date', '<=', '2027-03-01')->where('end_date', '>=', '2027-03-01')->where('status', 'open')->exists());
        $this->assertGreaterThanOrEqual(12, $result['periods']);

        // idempotent
        $companies = DB::table('accounting_companies')->count();
        $this->bridge()->provision($this->company->id);
        $this->assertSame($companies, DB::table('accounting_companies')->count());
        $this->assertSame($ledger, (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id'));
    }

    public function test_invoice_and_receipt_post_balanced_entries_in_their_branch(): void
    {
        [$s, $paymentId] = $this->billed($this->branchA);

        $postings = DB::table('acc_postings')->where('company_id', $this->company->id)->get();
        $this->assertTrue($postings->contains('role', 'invoice'));
        $this->assertTrue($postings->contains('role', 'receipt'));
        $this->assertTrue($postings->every(fn ($p) => $p->branch_id === $this->branchA->id));

        $entries = DB::table('accounting_journal_entries')->where('status', 'posted')->get();
        $this->assertGreaterThanOrEqual(2, $entries->count());
        foreach ($entries as $e) {
            $this->assertSame($this->ledgerBranchId($this->branchA), (int) $e->branch_id, 'every posting carries its branch');
            $sums = DB::table('accounting_journal_entry_lines')->where('journal_entry_id', $e->id)->selectRaw('SUM(base_debit) d, SUM(base_credit) c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
        }

        // student = party with code STU-<admission no>
        $this->assertTrue(DB::table('accounting_parties')->where('code', 'STU-'.$s->admission_no)->exists());
        $check = $this->bridge()->verify($this->company->id);
        $this->assertSame([], $check['problems']);

        // re-delivery of the events changes nothing
        $count = DB::table('accounting_journal_entries')->count();
        $invoice = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->firstOrFail());
        $this->assertSame('unchanged', $this->bridge()->syncInvoice($this->company->id, $invoice->id));
        $this->assertSame('unchanged', $this->bridge()->syncPayment($this->company->id, $paymentId));
        $this->assertSame($count, DB::table('accounting_journal_entries')->count());
    }

    public function test_void_receipt_and_invoice_are_reversed(): void
    {
        [$s, $paymentId] = $this->billed($this->branchA);
        $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($paymentId), 'wrong', $this->owner));
        $invoice = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->firstOrFail());
        $this->assertSame('500.00', $this->receivable());
        $this->as($this->branchA, fn () => app(InvoiceService::class)->void($invoice, 'mistake', $this->owner));

        $this->assertSame(0, DB::table('acc_postings')->where('company_id', $this->company->id)->where('status', 'posted')->whereIn('source_id', [$invoice->id, $paymentId])->count());
        $this->assertSame('0.00', $this->receivable());
        $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
    }

    public function test_added_charge_books_only_the_difference(): void
    {
        [$s] = $this->billed($this->branchA, '100');
        $invoice = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->firstOrFail());
        $before = $this->receivable();
        $fine = $this->as($this->branchA, fn () => FeeType::query()->where('kind', 'fine')->firstOrFail());
        $this->as($this->branchA, fn () => app(InvoiceService::class)->addLine($invoice, $fine, 'Late fee', '250'));

        $this->assertSame(number_format((float) $before + 250, 2, '.', ''), $this->receivable());
        $this->assertTrue(DB::table('acc_postings')->where('source_id', $invoice->id)->where('role', 'adjust_up')->exists());
        $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
    }

    public function test_discount_is_a_credit_note_to_the_concession_expense(): void
    {
        $flat = $this->as($this->branchA, fn () => DiscountScheme::query()->where('code', 'flat_500')->firstOrFail());
        $s = $this->student($this->branchA, 'Disc');
        $this->as($this->branchA, fn () => app(\App\Services\Enrollment\ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-01', 'discount_scheme_ids' => [$flat->id]]), $this->owner));
        $tuition = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->whereHas('lines', fn ($l) => $l->where('discount_amount', '>', 0))->first());
        $this->assertNotNull($tuition, 'an issued invoice carries the discount');
        app(InvoiceService::class); // keep container warm

        $this->assertTrue(DB::table('acc_postings')->where('source_id', $tuition->id)->where('role', 'credit')->exists());
        $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');
        $concession = DB::table('accounting_journal_entry_lines as l')->join('accounting_chart_of_accounts as a', 'a.id', '=', 'l.chart_of_account_id')
            ->where('a.company_id', $ledger)->where('a.account_code', '5207')->sum('l.base_debit');
        $this->assertGreaterThan(0, (float) $concession);
        $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
    }

    public function test_refund_goes_through_the_clearing_account_and_cash(): void
    {
        [, $paymentId] = $this->billed($this->branchA, '2000');
        $refund = $this->as($this->branchA, fn () => app(PaymentService::class)->refund(Payment::query()->findOrFail($paymentId), '300', 'cash', 'left course', $this->owner));

        $this->assertSame(2, DB::table('acc_postings')->where('source_id', $refund->id)->where('status', 'posted')->count());
        $entry = DB::table('accounting_journal_entries')->where('idempotency_key', 'like', '%'.$refund->id.'%')->first();
        $this->assertNotNull($entry);
        $this->assertSame($this->ledgerBranchId($this->branchA), (int) $entry->branch_id);
        $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
    }

    public function test_verify_command_detects_a_branch_mismatch(): void
    {
        $this->billed($this->branchA);
        $this->artisan('ims:accounting:verify', ['--company' => $this->company->id])->assertExitCode(0);

        $this->bridge()->provision($this->company->id);
        DB::table('acc_postings')->where('role', 'receipt')->update(['branch_id' => $this->branchB->id]);
        $this->artisan('ims:accounting:verify', ['--company' => $this->company->id])->assertExitCode(1);
    }

    public function test_backfill_posts_missing_documents_once(): void
    {
        // history from before the module existed: billing events are not delivered
        Event::fake([InvoiceIssued::class, PaymentPosted::class]);
        $this->billed($this->branchB);
        $this->assertSame(0, DB::table('acc_postings')->count());

        $this->artisan('ims:accounting:backfill', ['--company' => $this->company->id])->assertExitCode(0);
        $after = DB::table('accounting_journal_entries')->count();
        $this->assertGreaterThan(0, $after);
        $this->artisan('ims:accounting:backfill', ['--company' => $this->company->id])->assertExitCode(0);
        $this->assertSame($after, DB::table('accounting_journal_entries')->count(), 'idempotent');
        $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
        $this->assertTrue(DB::table('acc_postings')->get()->every(fn ($p) => $p->branch_id === $this->branchB->id));
    }

    public function test_provision_command_maps_a_new_branch(): void
    {
        $this->bridge()->provision($this->company->id);
        $c = $this->branch($this->company, 'C3', 'Third');
        $this->artisan('ims:accounting:provision', ['--only-missing' => true])->assertExitCode(0);
        $this->assertNotNull(DB::table('branches')->where('id', $c->id)->value('accounting_branch_id'));
    }

    private function receivable(): string
    {
        $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');
        $row = DB::table('accounting_journal_entry_lines as l')->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounting_chart_of_accounts as a', 'a.id', '=', 'l.chart_of_account_id')
            ->where('a.company_id', $ledger)->where('a.account_code', '1104')->where('e.status', 'posted')->selectRaw('COALESCE(SUM(l.base_debit - l.base_credit), 0) AS b')->first();

        return number_format((float) $row->b, 2, '.', '');
    }
}
