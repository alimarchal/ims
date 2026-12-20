<?php

use App\Actions\CreateCompanyWithDefaults;
use Illuminate\Support\Facades\DB;

// A freshly onboarded institute must be able to admit its first student: the student statuses (and other lookups)
// have to exist without running the demo seeder.
test('a new institute gets its student statuses and lookups', function () {
    $r = app(CreateCompanyWithDefaults::class)([
        'name' => 'Lookup Check', 'short_name' => 'LC', 'owner_name' => 'Owner',
        'owner_email' => 'lookup@check.test', 'owner_password' => 'a-long-passw0rd!',
    ]);

    expect(DB::table('student_statuses')->where('company_id', $r['company']->id)->count())->toBeGreaterThanOrEqual(7)
        ->and(DB::table('districts')->where('company_id', $r['company']->id)->exists())->toBeTrue();
});
