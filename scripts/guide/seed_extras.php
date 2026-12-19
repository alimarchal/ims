<?php

/**
 * Fills the screens that `php artisan ims:demo` leaves empty, so the user-guide screenshots show real rows:
 * payroll (people, pay rules, an absence, an advance, last month's payroll approved and partly paid, this month's draft)
 * and promotions (two offers with shared coupon codes).
 *
 *   DB_DATABASE=ims_guide php scripts/guide/seed_extras.php
 *
 * Throw-away demo databases only. Safe to run twice (it stops when payroll people already exist).
 */

use App\Models\Branch;
use App\Models\Company;
use App\Models\Payroll\PayrollProfile;
use App\Models\User;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollStaffService;
use App\Services\Promotions\CouponService;
use App\Services\Promotions\OfferService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->withoutGlobalScopes()->where('email', 'owner@demo.test')->firstOrFail();
$company = Company::query()->withoutGlobalScopes()->whereKey($owner->company_id)->firstOrFail();
$main = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MAIN')->firstOrFail();
$tenant = app(CurrentTenant::class);
auth()->setUser($owner);
$as = fn (Branch $b, callable $fn) => $tenant->runAs($company->id, $b->id, $fn);

if (PayrollProfile::query()->withoutGlobalScopes()->exists()) {
    echo "payroll already filled\n";
} else {
    $staff = app(PayrollStaffService::class);
    $today = CarbonImmutable::now();
    $from = $today->subMonths(3)->startOfMonth()->toDateString();
    $people = [
        ['teacher1@demo.test', [['base_salary', 25000], ['fee_share', null, 30], ['allowance', 2000, null, 'Transport'], ['security_retention', null, 10, 'share']]],
        ['teacher2@demo.test', [['fee_share', null, 40], ['absence_deduction', 500, null, 'per_day']]],
        ['teacher3@demo.test', [['base_salary', 18000], ['per_class', 300]]],
        ['teacher4@demo.test', [['base_salary', 30000], ['allowance', 3000, null, 'House rent']]],
        ['reception.main@demo.test', [['base_salary', 22000]]],
        ['accountant.main@demo.test', [['base_salary', 35000]]],
    ];
    $profiles = [];
    foreach ($people as [$email, $rules]) {
        $u = User::query()->withoutGlobalScopes()->where('email', $email)->first();
        if (! $u) {
            continue;
        }
        $p = $as($main, fn () => $staff->saveProfile(null, ['user_id' => $u->id, 'name' => $u->name, 'joined_on' => $from, 'is_active' => true], $main->id, $owner));
        foreach ($rules as $r) {
            [$kind, $amount, $percent, $extra] = $r + [null, null, null, null];
            $data = ['kind' => $kind, 'effective_from' => $from, 'amount' => $amount !== null ? (string) $amount : null, 'percent' => $percent !== null ? (string) $percent : null];
            if (in_array($kind, ['allowance', 'monthly_fine'], true)) {
                $data['label'] = $extra;
            }
            if (in_array($kind, ['absence_deduction', 'security_retention'], true)) {
                $data['unit'] = $extra;
            }
            $as($main, fn () => $staff->addRule($p, $data, $owner));
        }
        $profiles[$email] = $p;
    }
    $last = $today->subMonth();
    $as($main, fn () => $staff->saveAbsence($profiles['teacher2@demo.test'], ['absent_on' => $last->startOfMonth()->addDays(9)->toDateString(), 'kind' => 'absent', 'is_paid' => false, 'classes_missed' => 2, 'reason' => 'Sick, no leave applied'], $owner));
    $as($main, fn () => $staff->saveAbsence($profiles['teacher3@demo.test'], ['absent_on' => $today->startOfMonth()->addDays(3)->toDateString(), 'kind' => 'leave', 'is_paid' => true, 'classes_missed' => 1, 'reason' => 'Family wedding'], $owner));
    $as($main, fn () => $staff->giveAdvance($profiles['teacher4@demo.test'], ['kind' => 'advance', 'amount' => '10000', 'instalment' => '2500', 'given_on' => $last->startOfMonth()->addDays(4)->toDateString(), 'method' => 'cash'], $owner));

    $runs = app(PayrollRunService::class);
    $run = $as($main, fn () => $runs->create($main, $last->format('Y-m'), $owner));
    $run = $as($main, fn () => $runs->post($run, $owner));
    foreach ($run->lines()->get()->take(4) as $line) {
        $as($main, fn () => $runs->pay($run, $line, 'cash', $last->endOfMonth()->toDateString(), null, $owner));
    }
    $as($main, fn () => $runs->create($main, $today->format('Y-m'), $owner));
    echo "payroll: ".count($profiles)." people, {$last->format('M Y')} approved, {$today->format('M Y')} draft\n";
}

$offers = app(OfferService::class);
$coupons = app(CouponService::class);
if (! \App\Models\Promotions\Offer::query()->withoutGlobalScopes()->exists()) {
    $start = CarbonImmutable::now()->startOfMonth();
    $o1 = $as($main, fn () => $offers->create(['name' => 'New Year 20% off registration', 'type' => 'percent', 'value' => 20, 'fee_kinds' => ['registration'],
        'valid_from' => $start->toDateString(), 'valid_to' => $start->addMonths(2)->endOfMonth()->toDateString(), 'one_per_student' => true, 'stackable' => false,
        'design' => 'classic', 'accent' => '#0A66C2']));
    $as($main, fn () => $coupons->shared($o1, 'NEWYEAR20', 200, null));
    $o2 = $as($main, fn () => $offers->create(['name' => 'Rs 1,000 off tuition for referrals', 'type' => 'flat', 'value' => 1000, 'fee_kinds' => ['tuition'],
        'valid_from' => $start->toDateString(), 'valid_to' => $start->addMonths(3)->endOfMonth()->toDateString(), 'one_per_student' => true, 'stackable' => false,
        'design' => 'bold', 'accent' => '#E11D48']));
    $as($main, fn () => $coupons->shared($o2, 'FRIEND1000', 100, null));
    $as($main, fn () => $coupons->batch($o2, 5));
    echo "promotions: 2 offers with coupons\n";
}
