<?php

// Worker for ConcurrentPostingTest, a separate PHP process with its own database session.
//   post <startAt> <branchId> <count>   Money In vouchers dated today, one after the other, beginning at the unix time <startAt>
//   hold <date> <branchId> <ms>         one Money In voucher on <date>; says "posted", then keeps its transaction open for <ms>
// Prints the voucher numbers, one per line. "Today" is 2027-03-01, as in the accounting tests.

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

[$_, $mode, $when, $branchId, $number] = $argv;
$branch = app(CurrentTenant::class)->withoutTenancy(fn () => Branch::query()->findOrFail($branchId));
$post = fn (string $date): string => app(AccountingBridge::class)->moneyIn($branch, ['category' => 'exam', 'amount' => '100', 'date' => $date, 'method' => 'cash',
    'description' => 'Worker '.getmypid(), 'idempotency_key' => (string) Str::uuid()]);

if ($mode === 'hold') {
    DB::transaction(function () use ($post, $when, $number) {
        $voucher = $post($when);
        echo "posted\n{$voucher}\n";
        usleep((int) $number * 1000);
    });

    exit(0);
}

time_sleep_until((float) $when);

for ($i = 0; $i < (int) $number; $i++) {
    echo $post('2027-03-01'), "\n";
}
