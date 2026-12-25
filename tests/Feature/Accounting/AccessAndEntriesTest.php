<?php

namespace Tests\Feature\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Role permissions, the accountant forms (money in / out, transfer, journal, reverse, periods, chart) and the list query budget. */
test('role defaults', function () {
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
    foreach (['trial-balance', 'income-statement', 'balance-sheet', 'cash-book', 'receivables'] as $r) {
        $this->assertStringContainsString('/MediaBox [0 0 226.77', $this->actingAs($this->owner)->get("/accounting/reports/{$r}/export.pdf?format=80mm")->assertOk()->getContent(), $r);
    }
});

test('money in out transfer and journal post balanced vouchers once', function () {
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
});

test('reverse manual voucher but not fee vouchers', function () {
    $this->billed($this->branchA);
    $acct = $this->accountant($this->branchA);
    $number = $this->moneyIn($this->branchA);

    $this->actingAs($acct)->post("/accounting/vouchers/{$number}/reverse", ['reason' => 'typo'])->assertRedirect();
    $this->assertNotNull($this->entry($number)->reversed_by_entry_id);
    $this->actingAs($acct)->postJson("/accounting/vouchers/{$number}/reverse", ['reason' => 'again'])->assertStatus(422);

    $fee = DB::table('accounting_journal_entries')->whereNotNull('origin_module')->value('voucher_number');
    $this->actingAs($acct)->postJson("/accounting/vouchers/{$fee}/reverse", ['reason' => 'not mine'])->assertStatus(422)->assertJsonPath('reason', 'accounting_not_manual');
    $this->actingAs($this->staff($this->company, ['branch_manager'], [$this->branchA]))->post("/accounting/vouchers/{$fee}/reverse", ['reason' => 'not mine'])->assertForbidden();
});

test('closed month refuses postings until reopened', function () {
    $this->bridge()->provision($this->company->id);
    $this->actingAs($this->owner)->post('/accounting/periods/2027-02/close')->assertRedirect();
    $post = fn () => $this->actingAs($this->owner)->postJson('/accounting/money-in', ['branch_id' => $this->branchA->id, 'category' => 'other', 'method' => 'cash', 'amount' => '10', 'date' => '2027-02-10', 'description' => 'late', 'idempotency_key' => (string) Str::uuid()]);
    $post()->assertStatus(422);
    $this->actingAs($this->owner)->postJson('/accounting/periods/2027-02/reopen', [])->assertJsonValidationErrors('reason');
    $this->actingAs($this->owner)->post('/accounting/periods/2027-02/reopen', ['reason' => 'late bill'])->assertRedirect();
    $this->actingAs($this->owner)->post('/accounting/money-in', ['branch_id' => $this->branchA->id, 'category' => 'other', 'method' => 'cash', 'amount' => '10', 'date' => '2027-02-10', 'description' => 'late', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
    $this->actingAs($this->owner)->post('/accounting/periods/1999-01/close')->assertNotFound();
});

test('add account to the chart', function () {
    $acct = $this->accountant($this->branchA);
    $this->actingAs($acct)->post('/accounting/chart', ['parent' => '5100', 'name' => 'Generator Fuel'])->assertRedirect();
    $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');
    $this->assertSame('5122', DB::table('accounting_chart_of_accounts')->where('company_id', $ledger)->where('account_name', 'Generator Fuel')->where('is_group', false)->value('account_code'));
    $this->actingAs($acct)->postJson('/accounting/chart', ['parent' => '5100', 'name' => 'Dup', 'code' => '5101'])->assertStatus(422)->assertJsonPath('reason', 'accounting_code_taken');
});

test('voucher list query count does not grow with rows', function () {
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
    $this->assertStringContainsString('/MediaBox [0 0 226.77', $this->actingAs($acct)->get('/accounting/vouchers/'.$this->moneyIn($this->branchA).'/pdf?format=80mm')->assertOk()->getContent());
});

test('vouchers show and find the invoice and receipt numbers of the institute, not the numbers of the ledger', function () {
    $acct = $this->accountant($this->branchA);
    $this->billed($this->branchA);
    foreach (['accounting_party_documents', 'accounting_party_payments'] as $table) {
        $doc = DB::table($table)->whereNotNull('journal_entry_id')->whereNotNull('reference')->orderByDesc('id')->first();
        $number = DB::table('accounting_journal_entries')->where('id', $doc->journal_entry_id)->value('voucher_number');
        $v = $this->actingAs($acct)->get("/accounting/vouchers/{$number}")->assertOk()->viewData('page')['props']['voucher'];
        expect($v['reference'])->toBe($doc->reference)->and($v['description'])->toContain($doc->reference)->not->toContain($doc->number);
        $rows = $this->actingAs($acct)->get('/accounting/vouchers?filter[from]=2020-01-01&filter[to]=2035-01-01&filter[q]='.$doc->reference)->assertOk()->viewData('page')['props']['vouchers']['data'];
        expect(array_column($rows, 'number'))->toContain($number)->and($rows[0]['reference'])->toBe($doc->reference);
    }
});

test('recent vouchers on the accounting home show the receipt number of the institute', function () {
    $this->billed($this->branchA);
    $recent = $this->actingAs($this->accountant($this->branchA))->get('/accounting')->assertOk()->viewData('page')['props']['recent'];
    $own = DB::table('payments')->where('branch_id', $this->branchA->id)->value('number');

    expect(implode(' | ', array_column($recent, 'description')))->toContain($own);
});

test('a long ledger says that it is cut and still totals the whole period', function () {
    $this->moneyIn($this->branchA, '1500');
    $r = $this->actingAs($this->accountant($this->branchA))->get('/accounting/reports/cash-book?from=2027-03-01&to=2027-03-31')->assertOk()->viewData('page')['props']['result'];

    expect($r['cut'])->toBeNull()->and($r['totals']['debit'])->toBe('1500.00')->and($r['totals']['closing'])->toBe('1500.00');
});

test('accumulated depreciation lowers the assets in the balance sheet and the chart', function () {
    $acct = $this->accountant($this->branchA);
    $this->moneyIn($this->branchA, '1500');
    $this->actingAs($acct)->post('/accounting/journals', ['date' => '2027-03-01', 'description' => 'Depreciation', 'idempotency_key' => (string) Str::uuid(),
        'lines' => [['account' => '5114', 'debit' => '200'], ['account' => '1206', 'credit' => '200']]])->assertSessionHasNoErrors();

    $sheet = $this->get('/accounting/reports/balance-sheet?to=2027-03-31')->assertOk()->viewData('page')['props']['result'];
    $assets = collect($sheet['rows'])->where('section', 'assets');
    expect($assets->firstWhere('code', '1206')['amount'])->toBe('-200.00')
        ->and(number_format($assets->sum(fn ($r) => (float) $r['amount']), 2, '.', ''))->toBe($sheet['totals']['assets'])
        ->and($sheet['totals']['assets'])->toBe('1300.00')->and($sheet['totals']['difference'])->toBe('0.00')
        ->and(collect($sheet['rows'])->pluck('section')->unique()->values()->all())->toBe(['assets', 'equity']); // the year's result has no code: still last
    $chart = collect($this->get('/accounting/chart')->viewData('page')['props']['accounts']);
    expect($chart->firstWhere('code', '1000')['balance'])->toBe('1300.00');
});
