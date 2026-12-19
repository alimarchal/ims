<?php

use Tests\Feature\Accounting\AccountingTestCase;
use Tests\Feature\Billing\BillingTestCase;
use Tests\Feature\Catalog\CatalogTestCase;
use Tests\Feature\Certificates\CertificatesTestCase;
use Tests\Feature\Core\CoreTestCase;
use Tests\Feature\Crm\CrmTestCase;
use Tests\Feature\Dashboard\DashboardTestCase;
use Tests\Feature\Messaging\MessagingTestCase;
use Tests\Feature\Payroll\PayrollTestCase;
use Tests\Feature\Promotions\PromotionsTestCase;
use Tests\Feature\Schema\SchemaTestCase;
use Tests\Feature\Security\SecurityTestCase;
use Tests\Feature\Students\StudentsTestCase;
use Tests\TestCase;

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
    'Access' => CoreTestCase::class,
    'Accounting' => AccountingTestCase::class,
    'Billing' => BillingTestCase::class,
    'Catalog' => CatalogTestCase::class,
    'Certificates' => CertificatesTestCase::class,
    'Collections' => BillingTestCase::class,
    'Crm' => CrmTestCase::class,
    'Lifecycle' => BillingTestCase::class,
    'Dashboard' => DashboardTestCase::class,
    'Messaging' => MessagingTestCase::class,
    'Notifications' => CoreTestCase::class,
    'Online' => CrmTestCase::class,
    'Ops' => CoreTestCase::class,
    'Payroll' => PayrollTestCase::class,
    'Promotions' => PromotionsTestCase::class,
    'Reporting' => BillingTestCase::class,
    'Schema' => SchemaTestCase::class,
    'Security' => SecurityTestCase::class,
    'Students' => StudentsTestCase::class,
];

foreach ($modules as $folder => $case) {
    pest()->extend($case)->in("Feature/{$folder}");
}

// Core: everything on CoreTestCase except the number-sequence test, which needs a bare application (it forks workers
// that migrate their own database).
foreach (glob(__DIR__.'/Feature/Core/*Test.php') as $file) {
    if (basename($file) === 'NumberSequenceTest.php') {
        pest()->extend(TestCase::class)->in('Feature/Core/NumberSequenceTest.php');

        continue;
    }
    pest()->extend(CoreTestCase::class)->in('Feature/Core/'.basename($file));
}

pest()->extend(TestCase::class)->in('Feature/ExampleTest.php');
