<?php

namespace Tests\Feature\Ops;

use Symfony\Component\Finder\Finder;

/*
 * set_time_limit() in a controller arms a timer for the whole PHP process: under PHPUnit/Pest that is the entire test run,
 * which then dies minutes later in an unrelated test ("Premature end of PHP process"). Every call must skip tests.
 */
test('app code never arms a process time limit while tests run', function () {
    $offenders = [];
    foreach ((new Finder)->files()->in(app_path())->name('*.php')->contains('set_time_limit') as $file) {
        if (! str_contains($file->getContents(), 'runningUnitTests()')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});
