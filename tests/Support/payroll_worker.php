<?php

// Worker for PayrollConcurrencyTest: argv = post|pay runId lineId userId now. Prints "ready", then "ok" or the reason of the refusal.

use App\Exceptions\RuleViolation;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunLine;
use App\Models\User;
use App\Services\Payroll\PayrollRunService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $runId, $lineId, $userId, $now] = $argv;
Carbon::setTestNow($now);
CarbonImmutable::setTestNow($now);

$run = PayrollRun::withoutGlobalScopes()->findOrFail($runId);
$line = PayrollRunLine::withoutGlobalScopes()->findOrFail($lineId);
$user = User::query()->findOrFail($userId);
$payroll = app(PayrollRunService::class);
echo "ready\n";

try {
    $action === 'post' ? $payroll->post($run, $user) : $payroll->pay($run, $line, 'cash', substr($now, 0, 10), null, $user);
    echo 'ok';
} catch (RuleViolation $e) {
    echo $e->reason;
}
