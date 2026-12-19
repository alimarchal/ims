<?php

namespace Tests\Feature\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Role permissions, the accountant forms (money in / out, transfer, journal, reverse, periods, chart) and the list query budget. */
class AccessAndEntriesTest extends AccountingTestCase
{
    public function test_role_defaults(): void
    {
        $recept = $this->staff($this->company, ['receptionist'], [$this->branchA]);
        $manager = $this->staff($this->company, ['branch_manager'], [$this->branchA]);
        $acct = $this->accountant($this->branchA);

        $this->actingAs($recept)->get('/accounting')->assertForbidden();
        $this->actingAs($recept)->get('/accounting/reports/trial-balance')->assertForbidden();

        $this->actingAs($manager)->get('/accounting')->assertOk();
        $this->actingAs($manager)->get('/accounting/reports/balance-sheet')->assertOk();
        $this->actingAs($manager)->get('/accounting/money-in/create')->assertForbidden();
        $this->actingAs($manager)->post('/accounting/money-in', [])->assertForbidden();
        $this->actingAs($manager)->get('/accounting/journals/create')->assertForbidden();
        $this->actingAs($manager)->post('/accounting/chart', [])->assertForbidden();
        $this->actingAs($manager)->get('/accounting/periods')->assertForbidden();

        $this->actingAs($acct)->get('/accounting/money-in/create')->assertOk();
        $this->actingAs($acct)->get('/accounting/journals/create')->assertOk();
        $this->actingAs($acct)->get('/accounting/chart')->assertOk();
        $this->actingAs($acct)->get('/accounting/periods')->assertForbidden();
        $this->actingAs($acct)->get('/accounting?branch=all')->assertNotFound();

        $this->actingAs($this->owner)->get('/accounting/periods')->assertOk();
        foreach (['trial-balance', 'income-statement', 'balance-sheet', 'cash-book', 'bank-book', 'general-ledger', 'receivables'] as $r) {
            $this->actingAs($this->owner)->get("/accounting/reports/{$r}?filter[branch]=all")->assertOk();
        }
        $this->actingAs($this->owner)->get('/accounting/reports/nope')->assertNotFound();
        $this->actingAs($this->owner)->get('/accounting/reports/trial-balance/export.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_money_in_out_transfer_and_journal_post_balanced_vouchers_once(): void
    {
        $acct = $this->accountant($this->branchA);
        $key = (string) Str::uuid();
        $in = ['category' => 'admission', 'method' => 'cash', 'amount' => '2500', 'date' => '2027-03-01', 'description' => 'Walk-in admission', 'idempotency_key' => $key];

        $this->actingAs($acct)->post('/accounting/money-in', $in)->assertRedirect();
        $this->actingAs($acct)->post('/accounting/money-in', $in)->assertRedirect();
        $this->assertSame(1, DB::table('accounting_journal_entries')->where('idempotency_key', 'ims:'.$key)->count(), 'double submit = one voucher');
        $entry = DB::table('accounting_journal_entries')->where('idempotency_key', 'ims:'.$key)->first();
        $this->assertStringStartsWith('CRV-', $entry->voucher_number);
        $this->assertSame($this->ledgerBranchId($this->branchA), (int) $entry->branch_id);

        $this->actingAs($acct)->post('/accounting/money-out', ['category' => 'rent', 'method' => 'bank', 'amount' => '40000', 'date' => '2027-03-01', 'description' => 'March rent', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $this->actingAs($acct)->post('/accounting/transfers', ['direction' => 'cash_to_bank', 'amount' => '1000', 'date' => '2027-03-01', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $this->actingAs($acct)->post('/accounting/journals', ['date' => '2027-03-01', 'description' => 'Reclass', 'idempotency_key' => (string) Str::uuid(),
            'lines' => [['account' => '5104', 'debit' => '100'], ['account' => '5199', 'credit' => '100']]])->assertRedirect();

        // rules: unbalanced, control account, bad category / amount
        $this->actingAs($acct)->postJson('/accounting/journals', ['date' => '2027-03-01', 'description' => 'x', 'idempotency_key' => (string) Str::uuid(),
            'lines' => [['account' => '5104', 'debit' => '100'], ['account' => '5199', 'credit' => '90']]])->assertStatus(422)->assertJsonPath('reason', 'accounting_unbalanced');
        $this->actingAs($acct)->postJson('/accounting/journals', ['date' => '2027-03-01', 'description' => 'x', 'idempotency_key' => (string) Str::uuid(),
            'lines' => [['account' => '1104', 'debit' => '100'], ['account' => '5199', 'credit' => '100']]])->assertStatus(422)->assertJsonPath('reason', 'accounting_account');
        $this->actingAs($acct)->postJson('/accounting/money-out', ['category' => 'yacht', 'method' => 'cash', 'amount' => '0', 'date' => '2027-03-01', 'description' => 'x', 'idempotency_key' => (string) Str::uuid()])
            ->assertJsonValidationErrors(['category', 'amount']);

        foreach (DB::table('accounting_journal_entries')->where('status', 'posted')->pluck('id') as $id) {
            $s = DB::table('accounting_journal_entry_lines')->where('journal_entry_id', $id)->selectRaw('SUM(base_debit) d, SUM(base_credit) c')->first();
            $this->assertSame((string) $s->d, (string) $s->c);
        }
        $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
    }

    public function test_reverse_manual_voucher_but_not_fee_vouchers(): void
    {
        $this->billed($this->branchA);
        $acct = $this->accountant($this->branchA);
        $number = $this->moneyIn($this->branchA);

        $this->actingAs($acct)->post("/accounting/vouchers/{$number}/reverse", ['reason' => 'typo'])->assertRedirect();
        $this->assertNotNull($this->entry($number)->reversed_by_entry_id);
        $this->actingAs($acct)->postJson("/accounting/vouchers/{$number}/reverse", ['reason' => 'again'])->assertStatus(422);

        $fee = DB::table('accounting_journal_entries')->whereNotNull('origin_module')->value('voucher_number');
        $this->actingAs($acct)->postJson("/accounting/vouchers/{$fee}/reverse", ['reason' => 'not mine'])->assertStatus(422)->assertJsonPath('reason', 'accounting_not_manual');
        $this->actingAs($this->staff($this->company, ['branch_manager'], [$this->branchA]))->post("/accounting/vouchers/{$fee}/reverse", ['reason' => 'not mine'])->assertForbidden();
    }

    public function test_closed_month_refuses_postings_until_reopened(): void
    {
        $this->bridge()->provision($this->company->id);
        $this->actingAs($this->owner)->post('/accounting/periods/2027-02/close')->assertRedirect();
        $post = fn () => $this->actingAs($this->owner)->postJson('/accounting/money-in', ['branch_id' => $this->branchA->id, 'category' => 'other', 'method' => 'cash', 'amount' => '10', 'date' => '2027-02-10', 'description' => 'late', 'idempotency_key' => (string) Str::uuid()]);
        $post()->assertStatus(422);
        $this->actingAs($this->owner)->postJson('/accounting/periods/2027-02/reopen', [])->assertJsonValidationErrors('reason');
        $this->actingAs($this->owner)->post('/accounting/periods/2027-02/reopen', ['reason' => 'late bill'])->assertRedirect();
        $this->actingAs($this->owner)->post('/accounting/money-in', ['branch_id' => $this->branchA->id, 'category' => 'other', 'method' => 'cash', 'amount' => '10', 'date' => '2027-02-10', 'description' => 'late', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $this->actingAs($this->owner)->post('/accounting/periods/1999-01/close')->assertNotFound();
    }

    public function test_add_account_to_the_chart(): void
    {
        $acct = $this->accountant($this->branchA);
        $this->actingAs($acct)->post('/accounting/chart', ['parent' => '5100', 'name' => 'Generator Fuel'])->assertRedirect();
        $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');
        $this->assertSame('5122', DB::table('accounting_chart_of_accounts')->where('company_id', $ledger)->where('account_name', 'Generator Fuel')->where('is_group', false)->value('account_code'));
        $this->actingAs($acct)->postJson('/accounting/chart', ['parent' => '5100', 'name' => 'Dup', 'code' => '5101'])->assertStatus(422)->assertJsonPath('reason', 'accounting_code_taken');
    }

    public function test_voucher_list_query_count_does_not_grow_with_rows(): void
    {
        $acct = $this->accountant($this->branchA);
        $this->moneyIn($this->branchA);
        $count = function () use ($acct): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($acct)->get('/accounting/vouchers')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $count(); // warm-up (lazy provisioning, permission cache)
        $few = $count();
        for ($i = 0; $i < 15; $i++) {
            $this->moneyIn($this->branchA, (string) (100 + $i));
        }
        $this->assertSame($few, $count());
        $this->actingAs($acct)->get('/accounting/vouchers/'.$this->moneyIn($this->branchA).'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
