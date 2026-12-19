<?php

// Worker for NumberSequenceTest: argv = companyId branchId count. Prints one receipt number per line.

use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$_, $companyId, $branchId, $count] = $argv;

app(CurrentTenant::class)->runAs($companyId, $branchId, function () use ($count) {
    for ($i = 0; $i < (int) $count; $i++) {
        echo DB::transaction(function () {
            $n = app(NumberSequenceService::class)->next('receipt');
            usleep(random_int(0, 3000)); // hold the row lock a little to force contention

            return $n;
        }), "\n";
    }
});
