<?php

namespace Tests\Feature\Dashboard;

use App\Services\Reports\ReportRegistry;
use App\Services\Reports\ReportRunner;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

test('every report runs with totals and sorting for head office', function () {
    $this->demo();
    $owner = $this->user(['owner'], [$this->main, $this->second]);
    $q = 'filter[from]=2025-01-01&filter[to]=2027-12-31';

    foreach (array_keys(ReportRegistry::all()) as $key) {
        $this->allBranches($owner)->get("/reports/{$key}?{$q}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('Reports/Show')->where('report.key', $key)->has('rows')->has('meta.total')->has('totals'));
    }

    // every choice of every filter, and a text search
    $this->actingAs($owner);
    app(CurrentTenant::class)->runAs($this->company->id, null, function () use ($owner) {
        foreach (ReportRegistry::all() as $key => $def) {
            $runner = new ReportRunner($def);
            $run = fn (array $f, ?string $sort = null) => $runner->page($runner->context($owner, $f + ['from' => '2025-01-01', 'to' => '2027-12-31']), $sort, 1, 200);
            $ctx = $runner->context($owner, []);
            foreach ($def->filters($ctx) as $f) {
                foreach (($f['type'] === 'text' ? ['a'] : array_column($f['options'] ?? [], 'value')) as $value) {
                    $this->assertIsInt($run([$f['key'] => $value])['meta']['total'], "$key {$f['key']}=$value");
                }
            }
            foreach (array_column($def->columns($ctx), 'key') as $col) { // empty values are last ascending, first descending
                $up = array_column($run([], $col)['rows'], $col);
                $down = array_column($run([], '-'.$col)['rows'], $col);
                $this->assertFalse(in_array(null, $up, true) && end($up) !== null, "$key $col");
                $this->assertFalse(in_array(null, $down, true) && $down[0] !== null, "$key -$col");
            }
        }
    });
});

test('fee collection totals match the database and group by works', function () {
    $this->demo();
    $owner = $this->user(['owner'], [$this->main, $this->second]);
    $expected = DB::table('payments')->where('company_id', $this->company->id)->where('status', 'posted')->whereBetween('received_on', ['2025-01-01', '2027-12-31'])->sum('amount');

    $detail = $this->allBranches($owner)->get('/reports/fee-collection?filter[from]=2025-01-01&filter[to]=2027-12-31&per_page=5')->viewData('page')['props'];
    $this->assertEqualsWithDelta((float) $expected, (float) $detail['totals']['amount'], 0.01);
    $this->assertCount(5, $detail['rows']);

    $byMethod = $this->allBranches($owner)->get('/reports/fee-collection?filter[from]=2025-01-01&filter[to]=2027-12-31&filter[group]=method')->viewData('page')['props'];
    $this->assertEqualsWithDelta((float) $expected, array_sum(array_column($byMethod['rows'], 'amount')), 0.01);
    $this->assertSame(['label', 'receipts', 'amount'], array_column($byMethod['report']['columns'], 'key'));

    $only = $this->allBranches($owner)->get('/reports/fee-collection?filter[from]=2025-01-01&filter[to]=2027-12-31&filter[method]=cash&filter[group]=method')->viewData('page')['props'];
    $this->assertSame(['Cash'], array_column($only['rows'], 'label'));

    // unknown / hostile filter values and sort keys are ignored, never injected
    $this->allBranches($owner)->get("/reports/fee-collection?sort=amount;drop%20table%20payments&filter[method]=x'--&filter[from]=nonsense")->assertOk();
    $this->assertTrue(DB::table('payments')->exists());
});

test('a branch user cannot see other branches by any filter', function () {
    $this->demo();
    $manager = $this->user(['branch_manager'], [$this->second]);
    $mineOnly = DB::table('payments')->where('branch_id', $this->second->id)->where('status', 'posted')->sum('amount');

    foreach (['', '&filter[branch]='.$this->main->id, '&filter[branch]=00000000-0000-0000-0000-000000000000'] as $extra) {
        $props = $this->actingAs($manager)->get('/reports/fee-collection?filter[from]=2025-01-01&filter[to]=2027-12-31'.$extra.'&per_page=200')->assertOk()->viewData('page')['props'];
        $this->assertEqualsWithDelta((float) $mineOnly, (float) $props['totals']['amount'], 0.01, 'branch filter must not widen the scope: '.$extra);
        foreach ($props['rows'] as $row) {
            $this->assertSame($this->second->name, $row['branch']);
        }
    }

    $defaulters = $this->actingAs($manager)->get('/reports/defaulters?filter[branch]='.$this->main->id.'&per_page=200')->viewData('page')['props'];
    foreach ($defaulters['rows'] as $row) {
        $this->assertSame($this->second->name, $row['branch']);
    }

    // branch comparison is head-office only, even if the URL is typed by hand
    $this->actingAs($manager)->get('/reports/branch-comparison')->assertNotFound();
    $this->actingAs($manager)->get('/reports/branch-comparison/export')->assertNotFound();
});

test('branch comparison lists only the branches the user may see', function () {
    $this->demo();
    $head = $this->user(['head_office_admin'], [$this->main, $this->second]);
    $props = $this->allBranches($head)->get('/reports/branch-comparison?filter[from]=2025-01-01&filter[to]=2027-12-31')->assertOk()->viewData('page')['props'];
    $this->assertCount(2, $props['rows']);
    $this->assertEqualsWithDelta((float) DB::table('payments')->where('company_id', $this->company->id)->where('status', 'posted')->sum('amount'), (float) $props['totals']['collected'], 0.01);

    // a head-office user pinned to ONE branch (no view_all) only gets that branch
    $pinned = $this->user(['accountant'], [$this->main]);
    $pinned->givePermissionTo('reports.branch_comparison');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $props = $this->actingAs($pinned->fresh())->get('/reports/branch-comparison?filter[from]=2025-01-01&filter[to]=2027-12-31')->assertOk()->viewData('page')['props'];
    $this->assertCount(1, $props['rows']);
    $this->assertSame($this->main->code, $props['rows'][0]['code']);
});

test('csv export is streamed with totals and needs the export permission', function () {
    $this->demo();
    $accountant = $this->user(['accountant'], [$this->main, $this->second]);
    $viewer = $this->user(['viewer'], [$this->main]);

    $response = $this->actingAs($accountant)->get('/reports/fee-collection/export?filter[from]=2025-01-01&filter[to]=2027-12-31');
    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $csv = $response->streamedContent();
    $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
    $lines = array_values(array_filter(explode("\n", trim($csv))));
    $this->assertSame('Date,Receipt,Student,Method,Branch,"Collected by",Amount', trim(substr($lines[0], 3)));
    $this->assertStringStartsWith('Total,', end($lines));
    $this->assertGreaterThan(10, count($lines));

    $this->actingAs($viewer)->get('/reports/fee-collection')->assertOk();
    $this->actingAs($viewer)->get('/reports/fee-collection/export')->assertForbidden();
    $this->actingAs($this->user(['receptionist'], [$this->main]))->get('/reports/fee-collection')->assertForbidden();
});

test('csv neutralises spreadsheet formulas', function () {
    $this->assertSame("'=SUM(A1)", ReportRunner::csvCell('=SUM(A1)', 'text'));
    $this->assertSame("'@cmd", ReportRunner::csvCell('@cmd', 'text'));
    $this->assertSame('-120.00', ReportRunner::csvCell('-120.00', 'money'));
    $this->assertSame('Ali', ReportRunner::csvCell('Ali', 'text'));
});

test('saved views are private to their owner', function () {
    $this->demo(5);
    $a = $this->user(['accountant'], [$this->main]);
    $b = $this->user(['accountant'], [$this->main]);
    $payload = ['id' => 'view-1', 'list' => 'fee-collection', 'name' => 'Cash this month', 'query' => ['filters' => ['method' => 'cash', 'from' => '2026-12-01'], 'sort' => '-amount', 'perPage' => 50]];

    $this->actingAs($a)->postJson('/reports/views', $payload)->assertCreated();
    $this->actingAs($a)->postJson('/reports/views', $payload)->assertCreated(); // idempotent upsert
    $this->assertSame(1, DB::table('report_views')->count());

    $list = $this->actingAs($a)->getJson('/reports/views?list=fee-collection')->assertOk()->json('data');
    $this->assertSame('Cash this month', $list[0]['name']);
    $this->assertSame('cash', $list[0]['query']['filters']['method']);
    $this->assertSame('-amount', $list[0]['query']['sort']);

    $this->actingAs($b)->getJson('/reports/views?list=fee-collection')->assertOk()->assertJsonPath('data', []);
    $this->actingAs($b)->deleteJson('/reports/views/view-1')->assertOk();
    $this->assertSame(1, DB::table('report_views')->count(), 'another user cannot delete it');

    $this->actingAs($a)->postJson('/reports/views', ['list' => 'nope'] + $payload)->assertNotFound();
    $this->actingAs($a)->postJson('/reports/views', ['query' => ['filters' => ['x' => str_repeat('a', 300)]]] + $payload)->assertUnprocessable();
    $this->actingAs($a)->deleteJson('/reports/views/view-1')->assertOk();
    $this->assertSame(0, DB::table('report_views')->count());
});

test('report list depends on permissions', function () {
    $this->demo(5);
    $names = fn ($user) => collect($this->actingAs($user)->get('/reports')->viewData('page')['props']['reports'])->pluck('key')->all();

    $this->assertContains('branch-comparison', $names($this->user(['head_office_admin'], [$this->main, $this->second])));
    $this->assertNotContains('branch-comparison', $names($this->user(['accountant'], [$this->main])));
    $manager = $names($this->user(['branch_manager'], [$this->main]));
    // a branch manager sees every report whose permission the role holds; only the cross-branch comparison is head office's
    $grants = PermissionCatalog::grantsFor('branch_manager');
    $expected = collect(ReportRegistry::all())->filter(fn ($r) => in_array($r->permission(), $grants, true))
        ->map(fn ($r) => $r->key())->reject(fn ($k) => $k === 'branch-comparison')->sort()->values()->all();
    $this->assertSame($expected, collect($manager)->sort()->values()->all());
    $this->assertContains('promotions', $manager);
    $this->assertNotContains('branch-comparison', $manager);
});

test('reports write codes as words in the language of the user', function () {
    $this->demo();
    $owner = $this->user(['owner'], [$this->main, $this->second]);
    $page = fn (string $url) => $this->allBranches($owner)->get($url.'?filter[from]=2025-01-01&filter[to]=2027-12-31&per_page=200')->assertOk()->viewData('page')['props']['rows'];

    foreach (['en' => ['Cash', ['Male', 'Female']], 'ur' => ['نقد', ['مرد', 'خاتون']]] as $locale => [$cash, $genders]) {
        $owner->forceFill(['locale' => $locale])->save();
        $this->assertContains($cash, array_column($page('/reports/fee-collection'), 'method'));
        $this->assertEmpty(array_diff(array_column($page('/reports/admissions'), 'gender'), $genders));
        $this->assertStringContainsString($cash, $this->get('/reports/fee-collection/export?filter[from]=2025-01-01&filter[to]=2027-12-31')->streamedContent());
    }
});
