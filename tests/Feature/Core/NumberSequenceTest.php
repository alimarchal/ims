<?php

namespace Tests\Feature\Core;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Company;
use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

uses(NumberSequenceTestHelpers::class);

/**
 * Not RefreshDatabase: the concurrency case needs committed rows visible to separate PHP processes. The institute it creates is removed again.
 */
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true]);

    $slug = 'seq'.Str::lower(Str::random(6));
    $result = app(CreateCompanyWithDefaults::class)([
        'name' => 'Sequence Test '.$slug, 'short_name' => $slug, 'branch_code' => 'MZD',
        'owner_name' => 'Seq Owner', 'owner_email' => $slug.'@example.test', 'owner_password' => 'secret-123',
    ]);
    $this->company = $result['company'];
    $this->branchId = $result['branch']->id;
});

afterEach(function () {
    $id = $this->company->id;
    DB::table('activity_log')->where('company_id', $id)->delete();
    DB::table('number_sequences')->where('company_id', $id)->delete();
    DB::table('settings')->where('company_id', $id)->delete();
    $userIds = DB::table('users')->where('company_id', $id)->pluck('id');
    DB::table('model_has_roles')->whereIn('model_id', $userIds)->delete();
    DB::table('branch_user')->where('company_id', $id)->delete();
    DB::table('users')->where('company_id', $id)->delete();
    DB::table('branches')->where('company_id', $id)->delete();
    DB::table('companies')->where('id', $id)->delete();

});

test('numbers are sequential formatted and gapless on rollback', function () {
    $yy = now()->format('y');
    $this->assertSame("INV-MZD-{$yy}-000001", $this->next('invoice'));

    try {
        app(CurrentTenant::class)->runAs($this->company->id, $this->branchId, fn () => DB::transaction(function () {
            app(NumberSequenceService::class)->next('invoice');
            throw new \RuntimeException('rollback');
        }));
    } catch (\RuntimeException) {
    }

    $this->assertSame("INV-MZD-{$yy}-000002", $this->next('invoice'));
    $this->assertSame(strtoupper($this->company->short_name)."-{$yy}-000001", $this->next('certificate'));
    $this->assertSame("RCT-MZD-{$yy}-000001", $this->next('receipt'));
});

test('outside a transaction is refused', function () {
    $this->expectException(LogicException::class);
    app(CurrentTenant::class)->runAs($this->company->id, $this->branchId, fn () => app(NumberSequenceService::class)->next('invoice'));
});

test('gapless and unique under concurrency', function () {
    $workers = 4;
    $each = 15;
    $procs = [];
    $pipes = [];

    for ($w = 0; $w < $workers; $w++) {
        $procs[$w] = proc_open(
            [PHP_BINARY, base_path('tests/Support/number_sequence_worker.php'), $this->company->id, $this->branchId, (string) $each],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes[$w],
            base_path(), // the environment is inherited: a list of variables would lose the empty ones (DB_PASSWORD)
        );
    }

    $numbers = [];
    foreach ($procs as $w => $proc) {
        $out = stream_get_contents($pipes[$w][1]);
        $err = stream_get_contents($pipes[$w][2]);
        $this->assertSame(0, proc_close($proc), "worker {$w} failed: {$err}");
        $numbers = array_merge($numbers, array_filter(explode("\n", trim($out))));
    }

    $values = array_map(fn ($n) => (int) substr($n, strrpos($n, '-') + 1), $numbers);
    sort($values);

    $this->assertCount($workers * $each, $values);
    $this->assertSame(range(1, $workers * $each), $values, 'numbers must be unique and without gaps');
});

trait NumberSequenceTestHelpers
{
    private Company $company;

    private string $branchId;

    private function next(string $type): string
    {
        return app(CurrentTenant::class)->runAs($this->company->id, $this->branchId,
            fn () => DB::transaction(fn () => app(NumberSequenceService::class)->next($type)));
    }
}
