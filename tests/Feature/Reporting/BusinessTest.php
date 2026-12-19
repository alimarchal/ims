<?php

use App\Services\Accounting\AccountingBridge;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Str;

/*
 | Business reports: branch A enrols Ali (paid 1500 cash) and pays rent 300; branch B pays rent 100. Ledger figures come through
 | AccountingBridge only (billing posts to the ledger synchronously in tests).
 */
beforeEach(function () {
    DefaultRoles::sync();
    $ali = $this->student(first: 'Ali');
    $this->as($this->branchA, function () use ($ali) {
        app(ScheduleGenerator::class)->create($ali, $this->input(), $this->owner);
        app(PaymentService::class)->collect($ali, ['amount' => '1500', 'method' => 'cash', 'mode' => 'auto'], $this->owner);
    });
    foreach ([[$this->branchA, '300.00'], [$this->branchB, '100.00']] as [$branch, $amount]) {
        app(AccountingBridge::class)->moneyOut($branch, ['category' => 'rent', 'amount' => $amount, 'date' => '2027-03-01', 'method' => 'cash',
            'description' => 'Rent', 'idempotency_key' => (string) Str::uuid()]);
    }
});

test('head office sees all branches combined and compared; a branch is separate', function () {
    $all = $this->actingAs($this->owner)->get('/reporting/business?branch=all')->assertOk()->viewData('page')['props'];
    expect($all['data']['profit']['expense'])->toBe('400.00')
        ->and((float) $all['data']['profit']['income'])->toBeGreaterThan(0)
        ->and($all['data']['branches'])->toHaveCount(2)
        ->and($all['data']['expenses'][0]['amount'])->toBe('400.00')
        ->and($all['data']['fees']['collected'])->toBe('1500.00')
        ->and($all['data']['trend'])->toHaveCount(6)
        ->and(collect($all['analysis'])->pluck('key'))->toContain('collection-efficiency', 'course-profitability', 'enrolment-trend')
        ->and($all['statements'])->toContain('income-statement', 'balance-sheet', 'trial-balance', 'cash-book');

    $a = $this->actingAs($this->owner)->get('/reporting/business?branch='.$this->branchA->id.'&preset=custom&from=2027-03-01&to=2027-03-01')->viewData('page')['props']['data'];
    expect($a['profit']['expense'])->toBe('300.00')->and($a['branches'])->toBe([])->and($a['period']['from'])->toBe('2027-03-01');

    $this->actingAs($this->owner)->get('/reporting/business/pdf?branch=all')->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('a branch accountant sees only the own branch and cannot widen it', function () {
    $acc = $this->staff($this->company, ['accountant'], [$this->branchB]);
    $b = $this->actingAs($acc)->get('/reporting/business')->assertOk()->viewData('page')['props']['data'];
    expect($b['profit']['expense'])->toBe('100.00')->and($b['fees']['collected'])->toBe('0.00');

    $this->actingAs($acc)->get('/reporting/business?branch='.$this->branchA->id)->assertNotFound();
    $this->actingAs($acc)->get('/reporting/business?branch=all')->assertNotFound();
    $this->actingAs($this->cashier('receptionist'))->get('/reporting/business')->assertForbidden();
});

test('new registry reports: collection efficiency, enrolment trend, course profitability, with PDF', function () {
    $eff = $this->actingAs($this->owner)->get('/reports/collection-efficiency?filter[by]=course&filter[from]=2027-03-01&filter[to]=2027-04-30')->assertOk()->viewData('page')['props'];
    $rows = collect($eff['rows']);
    expect($rows->pluck('name')->all())->toContain('Admission & other fees')
        ->and((float) $eff['totals']['collected'])->toBe(1500.0);

    $trend = $this->actingAs($this->owner)->get('/reports/enrolment-trend')->viewData('page')['props']['rows'];
    expect($trend[0]['enrolled'])->toBe(1);

    $profit = collect($this->actingAs($this->owner)->get('/reports/course-profitability?filter[from]=2027-03-01&filter[to]=2027-04-30')->viewData('page')['props']['rows']);
    expect($profit)->not->toBeEmpty()->and($profit->first()['margin'])->toBe($profit->first()['collected']);   // no payroll yet

    $this->actingAs($this->owner)->get('/reporting/reports/collection-efficiency/pdf?filter[by]=teacher')->assertOk()->assertHeader('content-type', 'application/pdf');

    // finance reports need reports.finance; another branch sees none of branch A's fees
    $this->actingAs($this->cashier('receptionist'))->get('/reports/collection-efficiency')->assertForbidden();
    $b = $this->actingAs($this->staff($this->company, ['accountant'], [$this->branchB]))->get('/reports/collection-efficiency?filter[from]=2027-03-01&filter[to]=2027-04-30')->viewData('page')['props'];
    expect($b['rows'])->toBe([]);
});
