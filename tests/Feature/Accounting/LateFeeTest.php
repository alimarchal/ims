<?php

namespace Tests\Feature\Accounting;

use App\Models\Billing\Invoice;
use App\Models\Fee\FeeType;
use App\Services\Billing\InvoiceService;
use App\Services\Catalog\HolidayService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Late fines from the rule screen to the ledger. The admission invoice of 500 is due on Saturday 6 March 2027; 100 of it is paid.
 * The seeded rule (5 days, 10 %, at most 500) starts earlier, so a new rule from 1 March replaces it.
 */

beforeEach(function () {
    $this->rule = function (array $data) {
        $type = $this->as($this->branchA, fn () => FeeType::query()->where('kind', 'fine')->value('id'));
        $this->actingAs($this->owner)->post('/fees/late-fee-rules', $data + ['fee_type_id' => $type, 'branch_id' => null, 'grace_days' => 0, 'type' => 'flat', 'value' => '250',
            'cap' => null, 'effective_from' => '2027-03-01'])->assertSessionHasNoErrors()->assertRedirect();
    };
    $this->run = function (string $day): int {
        CarbonImmutable::setTestNow($day.' 08:00:00');
        Carbon::setTestNow($day.' 08:00:00');
        $before = DB::table('invoice_lines')->count();
        $this->artisan('ims:invoices:apply-late-fees')->assertSuccessful();

        return DB::table('invoice_lines')->count() - $before;
    };
    $this->invoice = fn ($student) => $this->as($student->branch, fn () => Invoice::query()->where('student_id', $student->id)->whereNotNull('number')->sole());
});

test('each kind of rule adds its fine once, on the first day after the grace days', function (array $rule, string $lastFree, string $firstLate, string $fine) {
    ($this->rule)($rule);
    [$s] = $this->billed($this->branchA, '100');

    expect(($this->run)($lastFree))->toBe(0)
        ->and(($this->run)($firstLate))->toBe(1)
        ->and(($this->run)($firstLate))->toBe(0, 'second run on the same day')
        ->and(($this->run)('2027-05-01'))->toBe(0, 'weeks later');

    $i = ($this->invoice)($s);
    $total = number_format(500 + (float) $fine, 2, '.', '');
    $owed = number_format(400 + (float) $fine, 2, '.', '');
    expect([(string) $i->fine_total, (string) $i->total, (string) $i->balance, $i->status->value])->toBe([$fine, $total, $owed, 'partial'])
        ->and(DB::table('acc_postings')->where('source_id', $i->id)->where('role', 'adjust_up')->count())->toBe(1)
        ->and($this->bridge()->verify($this->company->id)['problems'])->toBe([]);
})->with([
    'fixed amount, no grace' => [['value' => '250'], '2027-03-06', '2027-03-07', '250.00'],
    'fixed amount, 3 days' => [['value' => '250', 'grace_days' => 3], '2027-03-09', '2027-03-10', '250.00'],
    'fixed amount above the maximum' => [['value' => '250', 'cap' => '200'], '2027-03-06', '2027-03-07', '200.00'],
    'percent of the whole fee' => [['type' => 'percent', 'value' => '12.5'], '2027-03-06', '2027-03-07', '62.50'],
    'percent above the maximum' => [['type' => 'percent', 'value' => '50', 'cap' => '80'], '2027-03-06', '2027-03-07', '80.00'],
]);

test('the rule of the branch comes before the rule of the institute', function () {
    ($this->rule)(['value' => '250']);
    ($this->rule)(['value' => '70', 'branch_id' => $this->branchB->id]);
    [$a] = $this->billed($this->branchA, '100');
    [$b] = $this->billed($this->branchB, '100');

    expect(($this->run)('2027-03-07'))->toBe(2)
        ->and((string) ($this->invoice)($a)->fine_total)->toBe('250.00')
        ->and((string) ($this->invoice)($b)->fine_total)->toBe('70.00');
});

test('paid, cancelled and not yet issued invoices get no fine', function () {
    ($this->rule)([]);
    [$paid] = $this->billed($this->branchA, '500');
    [$void] = $this->billed($this->branchA, '100');
    $this->as($this->branchA, fn () => app(InvoiceService::class)->void(($this->invoice)($void), 'mistake', $this->owner));

    expect(($this->run)('2027-04-30'))->toBe(0)
        ->and((string) ($this->invoice)($paid)->total)->toBe('500.00');
});

test('a closed day on the due date gives the student the next open day before the fine', function () {
    ($this->rule)([]);
    [$s] = $this->billed($this->branchA, '100');
    $this->as($this->branchA, fn () => app(HolidayService::class)->create(['date' => '2027-03-06', 'name' => 'Rain', 'kind' => 'custom']));   // Sunday the 7th is off

    expect(($this->run)('2027-03-07'))->toBe(0)
        ->and(($this->run)('2027-03-08'))->toBe(0)
        ->and(($this->run)('2027-03-09'))->toBe(1)
        ->and((string) ($this->invoice)($s)->fine_total)->toBe('250.00');
});

test('a due date that stayed on a closed day counts from the next open day', function () {
    ($this->rule)([]);
    [$s] = $this->billed($this->branchA, '100');
    DB::table('invoices')->where('student_id', $s->id)->whereNotNull('number')->update(['due_date' => '2027-03-07']);   // a Sunday

    expect(($this->run)('2027-03-08'))->toBe(0)
        ->and(($this->run)('2027-03-09'))->toBe(1);
});
