<?php

// Worker for ConcurrentPostingTest, a separate PHP process with its own database session. Prints "ready", then its voucher numbers, one per line.
//   post <branchId> <count>       waits for an input line, then Money In vouchers dated today, one after the other
//   hold <branchId> <date> <ms>   one Money In voucher on <date>; says "ready" when it is written and keeps the transaction open for <ms>
// "Today" is 2027-03-01, as in the accounting tests.

use App\Models\Branch;
use App\Services\Accounting\AccountingBridge;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
CarbonImmutable::setTestNow('2027-03-01 10:00:00');
Carbon::setTestNow('2027-03-01 10:00:00');

[$_, $mode, $branchId, $what] = $argv;
$branch = app(CurrentTenant::class)->withoutTenancy(fn () => Branch::query()->findOrFail($branchId));
$post = fn (string $date): string => app(AccountingBridge::class)->moneyIn($branch, ['category' => 'exam', 'amount' => '100', 'date' => $date, 'method' => 'cash',
    'description' => 'Worker '.getmypid(), 'idempotency_key' => (string) Str::uuid()]);

if ($mode === 'hold') {
    DB::transaction(function () use ($post, $what, $argv) {
        $voucher = $post($what);
        echo "ready\n{$voucher}\n";
        usleep((int) $argv[4] * 1000);
    });

    exit(0);
}

echo "ready\n";
fgets(STDIN);
for ($i = 0; $i < (int) $what; $i++) {
    echo $post('2027-03-01'), "\n";
}
