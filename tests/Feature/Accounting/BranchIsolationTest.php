<?php

namespace Tests\Feature\Accounting;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(BranchIsolationTestHelpers::class);

/**
 * STRICT branch isolation: an accountant of branch A never sees or posts into branch B, whatever URL / id / parameter is crafted;
 * head office (owner) sees every branch and the consolidated books.
 */
beforeEach(function () {
    $this->billed($this->branchA);
    $this->billed($this->branchB, '900');
    $this->voucherA = $this->moneyIn($this->branchA, '1111');
    $this->voucherB = $this->moneyIn($this->branchB, '2222');
});

test('branch a accountant cannot read branch b by any url', function () {
    $a = $this->accountant($this->branchA);
    $b = $this->branchB->id;

    $this->actingAs($a)->get('/accounting/vouchers/'.$this->voucherA)->assertOk();
    $this->actingAs($a)->get('/accounting/vouchers/'.$this->voucherB)->assertNotFound();
    $this->actingAs($a)->get('/accounting/vouchers/'.$this->voucherB.'/pdf')->assertNotFound();
    $this->actingAs($a)->get('/accounting/vouchers/'.$this->voucherB.'?branch='.$b)->assertNotFound();
    $this->actingAs($a)->get('/accounting?branch='.$b)->assertNotFound();
    $this->actingAs($a)->get('/accounting?branch=all')->assertNotFound();
    $this->actingAs($a)->get('/accounting/vouchers?filter[branch]='.$b)->assertNotFound();
    $this->actingAs($a)->get('/accounting/reports/trial-balance?filter[branch]='.$b)->assertNotFound();
    $this->actingAs($a)->get('/accounting/reports/cash-book/export.csv?branch=all')->assertNotFound();
    $this->actingAs($a)->get('/accounting/chart?branch='.$b)->assertNotFound();

    // B's fee receipt voucher (posted by the listener) is invisible too
    $feeB = DB::table('accounting_journal_entries')->where('branch_id', $this->ledgerBranchId($this->branchB))->whereNotNull('origin_module')->value('voucher_number');
    $this->assertNotNull($feeB);
    $this->actingAs($a)->get('/accounting/vouchers/'.$feeB)->assertNotFound();
});

test('lists reports and home only contain the users branch', function () {
    $a = $this->accountant($this->branchA);

    $list = $this->actingAs($a)->get('/accounting/vouchers?per_page=100')->assertOk()->inertiaProps('vouchers.data');
    $this->assertNotEmpty($list);
    $numbers = array_column($list, 'number');
    $this->assertContains($this->voucherA, $numbers);
    $this->assertNotContains($this->voucherB, $numbers);
    $this->assertSame([$this->branchA->name], array_values(array_unique(array_column($list, 'branch'))));

    $home = $this->actingAs($a)->get('/accounting')->assertOk();
    $this->assertSame([], $home->inertiaProps('comparison'));
    $this->assertSame([['id' => $this->branchA->id, 'name' => $this->branchA->name, 'code' => $this->branchA->code]], $home->inertiaProps('branches'));

    // income statement of A = A's own exam income only (1111), not B's (2222)
    $is = $this->actingAs($a)->get('/accounting/reports/income-statement?filter[from]=2027-03-01&filter[to]=2027-03-31')->assertOk()->inertiaProps('result');
    $exam = collect($is['rows'])->firstWhere('code', '4103');
    $this->assertSame('1111.00', $exam['amount']);

    // receivables ageing lists only A's students
    $ageing = $this->actingAs($a)->get('/accounting/reports/receivables')->assertOk()->inertiaProps('result.rows');
    $codesA = DB::table('acc_student_parties')->join('students', 'students.id', '=', 'acc_student_parties.student_id')->where('students.branch_id', $this->branchB->id)->pluck('accounting_party_id');
    $partyCodesB = DB::table('accounting_parties')->whereIn('id', $codesA)->pluck('code')->all();
    foreach ($ageing as $row) {
        $this->assertNotContains($row['code'], $partyCodesB);
    }

    $csv = $this->actingAs($a)->get('/accounting/reports/general-ledger/export.csv?filter[account]=4103&filter[from]=2027-03-01')->assertOk()->streamedContent();
    $this->assertStringContainsString($this->voucherA, $csv);
    $this->assertStringNotContainsString($this->voucherB, $csv);
});

test('branch a accountant cannot post or reverse in branch b', function () {
    $a = $this->accountant($this->branchA);
    $before = DB::table('accounting_journal_entries')->where('branch_id', $this->ledgerBranchId($this->branchB))->count();

    $this->actingAs($a)->post('/accounting/money-out', [
        'branch_id' => $this->branchB->id, 'category' => 'rent', 'method' => 'cash', 'amount' => '500', 'date' => '2027-03-01',
        'description' => 'sneaky', 'idempotency_key' => (string) Str::uuid(),
    ])->assertNotFound();
    $this->actingAs($a)->post('/accounting/journals', [
        'branch_id' => $this->branchB->id, 'date' => '2027-03-01', 'description' => 'x', 'idempotency_key' => (string) Str::uuid(),
        'lines' => [['account' => '5104', 'debit' => '10'], ['account' => '5199', 'credit' => '10']],
    ])->assertNotFound();
    $this->actingAs($a)->post('/accounting/vouchers/'.$this->voucherB.'/reverse', ['reason' => 'sneaky'])->assertNotFound();
    $this->actingAs($a)->post('/accounting/vouchers/'.$this->voucherB.'/reverse?branch='.$this->branchB->id, ['reason' => 'sneaky'])->assertNotFound();

    $this->assertSame($before, DB::table('accounting_journal_entries')->where('branch_id', $this->ledgerBranchId($this->branchB))->count());
});

test('attachment of another branch is not served', function () {
    Storage::fake(config('accounting.attachments.disk', 'local'));
    $owner = $this->owner;
    $this->actingAs($owner)->post('/accounting/money-out', [
        'branch_id' => $this->branchB->id, 'category' => 'electricity', 'method' => 'bank', 'amount' => '3000', 'date' => '2027-03-01',
        'description' => 'LESCO bill', 'idempotency_key' => (string) Str::uuid(), 'attachment' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf'),
    ])->assertRedirect();
    $entry = DB::table('accounting_journal_entries')->where('description', 'LESCO bill')->first();
    $this->assertSame($this->ledgerBranchId($this->branchB), (int) $entry->branch_id);
    $att = DB::table('accounting_attachments')->where('attachable_id', $entry->id)->value('id');
    $this->assertNotNull($att);

    $this->actingAs($this->accountant($this->branchA))->get("/accounting/vouchers/{$entry->voucher_number}/attachments/{$att}")->assertNotFound();
    $this->actingAs($this->accountant($this->branchB))->get("/accounting/vouchers/{$entry->voucher_number}/attachments/{$att}")->assertOk();
    // an attachment id of B under a voucher of A is not served either
    $this->actingAs($this->accountant($this->branchA))->get("/accounting/vouchers/{$this->voucherA}/attachments/{$att}")->assertNotFound();
});

test('head office sees every branch and the consolidated books', function () {
    $owner = $this->owner;

    $this->actingAs($owner)->get('/accounting/vouchers/'.$this->voucherB)->assertOk();
    $home = $this->actingAs($owner)->get('/accounting?branch=all')->assertOk();
    $this->assertCount(2, $home->inertiaProps('comparison'));
    $this->assertSame('all', $home->inertiaProps('selection'));

    $is = $this->actingAs($owner)->get('/accounting/reports/income-statement?filter[branch]=all&filter[from]=2027-03-01&filter[to]=2027-03-31')->assertOk()->inertiaProps('result');
    $this->assertSame('3333.00', collect($is['rows'])->firstWhere('code', '4103')['amount']);
    $onlyB = $this->actingAs($owner)->get('/accounting/reports/income-statement?filter[branch]='.$this->branchB->id.'&filter[from]=2027-03-01&filter[to]=2027-03-31')->assertOk()->inertiaProps('result');
    $this->assertSame('2222.00', collect($onlyB['rows'])->firstWhere('code', '4103')['amount']);

    $tb = $this->actingAs($owner)->get('/accounting/reports/trial-balance?filter[branch]=all')->assertOk()->inertiaProps('result.totals');
    $this->assertSame($tb['debit'], $tb['credit']);
});

test('every posting carries a branch', function () {
    $this->assertSame(0, DB::table('accounting_journal_entries')->whereNull('branch_id')->count());
    $this->assertSame(0, DB::table('accounting_party_documents')->whereNull('branch_id')->count());
    $this->assertSame(0, DB::table('accounting_party_payments')->whereNull('branch_id')->count());
    $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);
});

test('balances of every accounting screen are those of the users branch only', function () {
    $totals = function ($user, string $branch = '') {
        $page = fn (string $url, string $prop) => $this->actingAs($user)->get('/accounting'.$url.(str_contains($url, '?') ? '&' : '?').$branch)->assertOk()->inertiaProps($prop);

        return [
            'cash' => $page('', 'kpis.cash'),
            'receivable' => $page('', 'kpis.receivable'),
            'chart' => collect($page('/chart', 'accounts'))->firstWhere('code', '1101')['balance'],
            'cash book' => $page('/reports/cash-book?to=2027-03-31', 'result.totals.closing'),
            'trial balance' => collect($page('/reports/trial-balance', 'result.rows'))->firstWhere('code', '1101')['debit'],
            'balance sheet' => collect($page('/reports/balance-sheet', 'result.rows'))->firstWhere('code', '1101')['amount'],
        ];
    };
    // receipts of 700 / 900 and the vouchers of 1111 / 2222
    $expected = [
        'a' => ['cash' => '1811.00', 'chart' => '1811.00', 'cash book' => '1811.00', 'trial balance' => '1811.00', 'balance sheet' => '1811.00'],
        'b' => ['cash' => '3122.00', 'chart' => '3122.00', 'cash book' => '3122.00', 'trial balance' => '3122.00', 'balance sheet' => '3122.00'],
        'all' => ['cash' => '4933.00', 'chart' => '4933.00', 'cash book' => '4933.00', 'trial balance' => '4933.00', 'balance sheet' => '4933.00'],
    ];

    $a = $totals($this->accountant($this->branchA));
    $b = $totals($this->accountant($this->branchB));
    $all = $totals($this->owner, 'branch=all');
    foreach (['a' => $a, 'b' => $b, 'all' => $all] as $who => $seen) {
        $this->assertEquals($expected[$who], collect($seen)->except('receivable')->all(), $who);
    }
    $this->assertSame((float) $all['receivable'], (float) $a['receivable'] + (float) $b['receivable']);
});

test('a user without any branch sees no accounting data and cannot post', function () {
    $nobody = $this->staff($this->company, ['accountant'], []);
    $before = DB::table('accounting_journal_entries')->count();

    foreach (['', '/vouchers', '/vouchers/'.$this->voucherA, '/vouchers/'.$this->voucherA.'/pdf', '/chart', '/reports/trial-balance', '/reports/cash-book', '/reports/receivables',
        '/reports/general-ledger/export.csv?filter[account]=4103', '/vouchers?branch='.$this->branchA->id, '/vouchers?branch=all'] as $url) {
        $this->actingAs($nobody)->get('/accounting'.$url)->assertNotFound();
    }
    $this->actingAs($nobody)->get('/accounting/periods')->assertForbidden();
    foreach ([null, $this->branchA->id] as $branch) {
        $this->actingAs($nobody)->post('/accounting/money-in', ['branch_id' => $branch, 'category' => 'exam', 'method' => 'cash', 'amount' => '500', 'date' => '2027-03-01',
            'description' => 'sneaky', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
    }
    $this->assertSame($before, DB::table('accounting_journal_entries')->count());
});

test('the package own branch assignment stays off because it would hide the books from everyone', function () {
    $this->assertFalse(config('accounting.branches.require_assignment'));
    $this->actingAs($this->owner)->get('/accounting/vouchers/'.$this->voucherB)->assertOk();
    $this->actingAs($this->accountant($this->branchA))->get('/accounting/vouchers/'.$this->voucherA)->assertOk();

    config(['accounting.branches.require_assignment' => true]);
    $this->actingAs($this->owner)->get('/accounting/vouchers/'.$this->voucherB)->assertNotFound();
    $this->actingAs($this->accountant($this->branchA))->get('/accounting/vouchers/'.$this->voucherA)->assertNotFound();
});

trait BranchIsolationTestHelpers
{
    private string $voucherA;

    private string $voucherB;
}
