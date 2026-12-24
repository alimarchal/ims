<?php

/**
 * Prepares the three pictures about corrections (5r refund, 5s late fee, 5t closed day) through the app's own services and prints the
 * records as shell variables for shoot.mjs:
 *
 *   export $(DB_DATABASE=ims_guide php scripts/guide/seed_corrections.php)
 *
 * Only for a database whose name starts with ims_guide.
 */

use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Branch;
use App\Models\Fee\FeeType;
use App\Models\User;
use App\Services\Billing\CashBook;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_starts_with(DB::connection()->getDatabaseName(), 'ims_guide')) {
    exit("Only for a guide database.\n");
}

$main = Branch::query()->withoutGlobalScopes()->where('code', 'MAIN')->firstOrFail();
$user = User::query()->withoutGlobalScopes()->where('email', 'manager.main@example.com')->firstOrFail();
auth()->setUser($user);

echo app(CurrentTenant::class)->runAs($main->company_id, $main->id, function () use ($user, $main) {
    $pay = app(PaymentService::class);
    $student = Invoice::query()->where('status', 'scheduled')->whereNotIn('student_id', Invoice::query()->outstanding()->select('student_id'))->orderByDesc('id')->firstOrFail()->student;
    $p = $pay->collect($student, ['amount' => '3000', 'method' => 'cash', 'mode' => 'auto'], $user);
    $pay->refund(Payment::query()->findOrFail($p->id), '1000', 'cash', 'Course fee paid twice', $user);

    $late = Invoice::query()->outstanding()->where('due_date', '<', now()->toDateString())->where('fine_total', '>', 0)->orderByDesc('due_date')->first();
    if ($late === null) {
        $late = Invoice::query()->outstanding()->orderBy('due_date')->firstOrFail();
        app(InvoiceService::class)->addLine($late, FeeType::query()->where('kind', 'fine')->firstOrFail(), 'Late payment fine', '250');
    }

    $day = now()->subDay()->toDateString();
    $book = app(CashBook::class);
    if ($book->day($main->id, $day)['closing'] === null) {
        $book->close($main->id, $day, $book->day($main->id, $day)['totals']['expected_cash'], null, $user);
    }

    return "DEMO_REFUND={$p->id} DEMO_FINE={$late->id} DEMO_DAY={$day}\n";
});
