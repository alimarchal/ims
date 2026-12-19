<?php

/*
|--------------------------------------------------------------------------
| Test cases
|--------------------------------------------------------------------------
|
| Each module's feature tests extend that module's base test case (it builds the world the tests need: tenants, roles,
| seeded catalog, ...). Pest allows one base class per folder, so the mapping lives here; a test file adds only its
| own helper traits with `uses(...)`. Unit tests run on the plain PHPUnit test case (no application).
|
*/

$modules = [
    'Access' => Tests\Feature\Core\CoreTestCase::class,
    'Accounting' => Tests\Feature\Accounting\AccountingTestCase::class,
    'Billing' => Tests\Feature\Billing\BillingTestCase::class,
    'Catalog' => Tests\Feature\Catalog\CatalogTestCase::class,
    'Certificates' => Tests\Feature\Certificates\CertificatesTestCase::class,
    'Collections' => Tests\Feature\Billing\BillingTestCase::class,
    'Crm' => Tests\Feature\Crm\CrmTestCase::class,
    'Dashboard' => Tests\Feature\Dashboard\DashboardTestCase::class,
    'Messaging' => Tests\Feature\Messaging\MessagingTestCase::class,
    'Notifications' => Tests\Feature\Core\CoreTestCase::class,
    'Online' => Tests\Feature\Crm\CrmTestCase::class,
    'Ops' => Tests\Feature\Core\CoreTestCase::class,
    'Payroll' => Tests\Feature\Payroll\PayrollTestCase::class,
    'Promotions' => Tests\Feature\Promotions\PromotionsTestCase::class,
    'Reporting' => Tests\Feature\Billing\BillingTestCase::class,
    'Schema' => Tests\Feature\Schema\SchemaTestCase::class,
    'Security' => Tests\Feature\Security\SecurityTestCase::class,
    'Students' => Tests\Feature\Students\StudentsTestCase::class,
];

foreach ($modules as $folder => $case) {
    pest()->extend($case)->in("Feature/{$folder}");
}

// Core: everything on CoreTestCase except the number-sequence test, which needs a bare application (it forks workers
// that migrate their own database).
foreach (glob(__DIR__.'/Feature/Core/*Test.php') as $file) {
    if (basename($file) === 'NumberSequenceTest.php') {
        pest()->extend(Tests\TestCase::class)->in('Feature/Core/NumberSequenceTest.php');

        continue;
    }
    pest()->extend(Tests\Feature\Core\CoreTestCase::class)->in('Feature/Core/'.basename($file));
}

pest()->extend(Tests\TestCase::class)->in('Feature/ExampleTest.php');
