<?php

use App\Services\Billing\PaymentService;
use App\Services\Dashboard\DashboardScope;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Reporting\Builder\ReportBuilder;
use App\Services\Reporting\Builder\Sources;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

/*
 | Custom report builder: Ali studies in branch A, Bina in branch B; both paid 1000 cash.
 */
beforeEach(function () {
    DefaultRoles::sync();
    $ali = $this->student(first: 'Ali');
    $bina = $this->student($this->branchB, 'Bina');
    foreach ([[$ali, $this->branchA], [$bina, $this->branchB]] as [$s, $branch]) {
        $this->as($branch, function () use ($s, $branch) {
            $extra = $branch->is($this->branchB) ? ['room_id' => null, 'slot_id' => null] : [];
            app(ScheduleGenerator::class)->create($s, $this->input($extra), $this->owner);
            app(PaymentService::class)->collect($s, ['amount' => '1000', 'method' => 'cash', 'mode' => 'auto'], $this->owner);
        });
    }
});

function balanceReport(): array
{
    return ['source' => 'students', 'columns' => ['student', 'branch', 'balance'], 'filters' => [['field' => 'balance', 'op' => 'gt', 'value' => '0']], 'sort' => ['key' => 'student', 'dir' => 'asc']];
}

test('design with live preview, save, run, export pdf and csv', function () {
    $this->withSession(['current_branch_id' => null]);                       // head office: all branches
    $p = $this->actingAs($this->owner)->postJson('/reporting/builder/preview', ['definition' => balanceReport()])->assertOk()->json();
    expect(array_column($p['rows'], 'student'))->toBe(['Ali Khan', 'Bina Khan'])
        ->and(array_column($p['columns'], 'key'))->toBe(['student', 'branch', 'balance']);

    $this->actingAs($this->owner)->post('/reporting/builder', ['name' => 'Fee due', 'shared' => true, 'definition' => balanceReport()])->assertRedirect();
    $id = DB::table('saved_reports')->where('name', 'Fee due')->value('id');

    $run = $this->actingAs($this->owner)->get("/reporting/builder/run/$id")->assertOk()->viewData('page')['props'];
    expect($run['result']['total'])->toBe(2)->and((float) $run['result']['totals']['balance'])->toBeGreaterThan(0);

    $this->actingAs($this->owner)->get("/reporting/builder/run/$id/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    $csv = $this->actingAs($this->owner)->get("/reporting/builder/run/$id/csv")->assertOk()->streamedContent();
    expect($csv)->toContain('Ali Khan')->toContain('Bina Khan');

    $this->actingAs($this->owner)->post('/reporting/builder', ['name' => 'Fee due', 'definition' => balanceReport()])->assertSessionHasErrors('name');
});

test('summary mode groups and aggregates', function () {
    $this->withSession(['current_branch_id' => null]);
    $p = $this->actingAs($this->owner)->postJson('/reporting/builder/preview', ['definition' => [
        'source' => 'payments', 'group' => [['field' => 'branch'], ['field' => 'received_on', 'grain' => 'month']],
        'aggregates' => [['fn' => 'sum', 'field' => 'amount'], ['fn' => 'count']], 'sort' => ['key' => 'branch', 'dir' => 'asc'],
    ]])->assertOk()->json();
    expect($p['rows'])->toHaveCount(2)
        ->and($p['rows'][0]['sum_amount'])->toBe('1000.00')
        ->and($p['rows'][0]['received_on'])->toBe('2027-03')
        ->and($p['totals']['sum_amount'])->toBe('2000.00');
});

test('only whitelisted fields; values are bound, never SQL', function () {
    $bad = [
        ['source' => 'users'],
        ['source' => 'students', 'columns' => ['password']],
        ['source' => 'students', 'columns' => ['student'], 'filters' => [['field' => 's.id; drop table students', 'op' => 'eq', 'value' => 1]]],
        ['source' => 'students', 'columns' => ['student'], 'filters' => [['field' => 'student', 'op' => 'raw', 'value' => '1=1']]],
        ['source' => 'students', 'group' => ['student'], 'aggregates' => [['fn' => 'sum', 'field' => 'student']]],
        ['source' => 'invoices', 'columns' => ['number'], 'filters' => [['field' => 'status', 'op' => 'in', 'value' => ["paid') or 1=1 --"]]]],
    ];
    foreach ($bad as $d) {
        $this->actingAs($this->owner)->postJson('/reporting/builder/preview', ['definition' => $d])->assertStatus(422);
    }

    $p = $this->actingAs($this->owner)->postJson('/reporting/builder/preview', ['definition' => ['source' => 'students', 'columns' => ['student'],
        'filters' => [['field' => 'student', 'op' => 'contains', 'value' => "' or 1=1 --"]]]])->assertOk()->json();
    expect($p['total'])->toBe(0);
    expect(DB::table('students')->count())->toBe(2);
});

test('every field of every source can be listed, sorted and grouped with the same totals', function () {
    $this->actingAs($this->owner);
    $this->as($this->branchA, function () {
        $scope = DashboardScope::forUser($this->owner);
        foreach (Sources::KEYS as $source) {
            $fields = Sources::fields($source);
            $list = (new ReportBuilder(['source' => $source, 'columns' => array_keys($fields)], $scope))->page(1, 1000);
            $number = array_key_last(array_filter($fields, fn ($f) => in_array($f['type'], ['number', 'money'], true)));
            foreach ($fields as $key => $f) {
                expect((new ReportBuilder(['source' => $source, 'columns' => [$key], 'sort' => ['key' => $key, 'dir' => 'desc']], $scope))->page()['total'])->toBe($list['total']);
                foreach ($f['type'] === 'date' ? ['day', 'month', 'year'] : [null] as $grain) {
                    $rows = (new ReportBuilder(['source' => $source, 'group' => [['field' => $key, 'grain' => $grain]],
                        'aggregates' => [['fn' => 'count'], ...array_map(fn ($fn) => ['fn' => $fn, 'field' => $number], $number ? ['sum', 'avg', 'min', 'max'] : [])]], $scope))->page(1, 1000)['rows'];
                    expect(array_sum(array_column($rows, 'count_rows')))->toEqual($list['total'], "$source $key $grain")
                        ->and(array_sum(array_column($rows, "sum_$number")))->toEqual(array_sum(array_column($list['rows'], (string) $number)), "$source $key $grain $number");
                }
            }
        }
    });
});

test('branch isolation: a shared report shows each viewer only their own branches; private stays private', function () {
    $this->actingAs($this->owner)->post('/reporting/builder', ['name' => 'Shared', 'shared' => true, 'definition' => balanceReport()]);
    $this->actingAs($this->owner)->post('/reporting/builder', ['name' => 'Private', 'shared' => false, 'definition' => balanceReport()]);
    $shared = DB::table('saved_reports')->where('name', 'Shared')->value('id');
    $private = DB::table('saved_reports')->where('name', 'Private')->value('id');

    $managerB = $this->staff($this->company, ['branch_manager'], [$this->branchB]);
    $rows = $this->actingAs($managerB)->get("/reporting/builder/run/$shared")->assertOk()->viewData('page')['props']['result']['rows'];
    expect(array_column($rows, 'student'))->toBe(['Bina Khan']);
    $csv = $this->actingAs($managerB)->get("/reporting/builder/run/$shared/csv")->streamedContent();
    expect($csv)->not->toContain('Ali Khan');

    $preview = $this->actingAs($managerB)->postJson('/reporting/builder/preview', ['definition' => ['source' => 'teachers', 'columns' => ['teacher', 'students_now']]])->json();
    expect($preview['total'])->toBeLessThanOrEqual(1);

    $this->actingAs($managerB)->get("/reporting/builder/run/$private")->assertNotFound();
    $this->actingAs($managerB)->put("/reporting/builder/$shared", ['name' => 'Mine now', 'definition' => balanceReport()])->assertForbidden();
    $list = $this->actingAs($managerB)->get('/reporting/builder')->viewData('page')['props']['reports'];
    expect(collect($list)->pluck('name')->all())->toBe(['Shared']);
});

test('permissions: viewers run but do not design; reception has no builder', function () {
    $this->actingAs($this->owner)->post('/reporting/builder', ['name' => 'Shared', 'shared' => true, 'definition' => balanceReport()]);
    $id = DB::table('saved_reports')->where('name', 'Shared')->value('id');
    $viewer = $this->staff($this->company, ['viewer'], [$this->branchA]);

    $this->actingAs($viewer)->get("/reporting/builder/run/$id")->assertOk();
    $this->actingAs($viewer)->post('/reporting/builder', ['name' => 'X', 'definition' => balanceReport()])->assertForbidden();
    $this->actingAs($viewer)->postJson('/reporting/builder/preview', ['definition' => balanceReport()])->assertForbidden();
    $this->actingAs($this->cashier('receptionist'))->get('/reporting/builder')->assertForbidden();
});

test('codes are words in the language of the user, on the screen and in the CSV', function () {
    $def = ['source' => 'students', 'columns' => ['student', 'gender']];
    $this->actingAs($this->owner)->post('/reporting/builder', ['name' => 'People', 'shared' => true, 'definition' => $def]);
    $id = DB::table('saved_reports')->where('name', 'People')->value('id');

    foreach (['en' => ['Male', 'Female', 'Other'], 'ur' => ['مرد', 'خاتون', 'دیگر']] as $locale => $words) {
        $this->owner->forceFill(['locale' => $locale])->save();
        $rows = $this->actingAs($this->owner)->get("/reporting/builder/run/$id")->assertOk()->viewData('page')['props']['result']['rows'];
        expect($rows)->not->toBeEmpty()->and(array_diff(array_column($rows, 'gender'), $words))->toBe([]);
        expect($this->get("/reporting/builder/run/$id/csv")->streamedContent())->toContain($rows[0]['gender'])->not->toContain(',male');
    }
});
