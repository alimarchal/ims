<?php

// Worker for RaceTest: gets one request as JSON on its first input line, says "ready", waits for a second line and then sends the
// request through the whole application. Prints {status, body}.

use App\Http\Middleware\ResolveTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$job = json_decode((string) fgets(STDIN), true);
config($job['config'] + ['app.debug' => true]);
Carbon::setTestNow($job['now']);
CarbonImmutable::setTestNow($job['now']);
Auth::guard('web')->setUser(User::query()->findOrFail($job['user']));
$app->make('session')->driver()->put(ResolveTenant::SESSION_BRANCH, $job['branch']);
$request = Request::create($job['url'], $job['method'], $job['body'], server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_REFERER' => url('/')]);

echo "ready\n";
fgets(STDIN);
$response = $app->make(Kernel::class)->handle($request);
$rule = $app->make('session')->driver()->get('rule'); // a refused form post goes back with the rule in the session
echo json_encode(['status' => $response->getStatusCode(), 'body' => $rule ?? json_decode((string) $response->getContent(), true)]);
