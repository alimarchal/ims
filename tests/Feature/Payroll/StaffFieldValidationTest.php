<?php

namespace Tests\Feature\Payroll;

use App\Models\Payroll\PayrollProfile;
use Illuminate\Support\Facades\DB;

/** Staff profiles: phone and CNIC are masked inputs, stored canonical, CNIC unique within the institute. */
test('staff phone and CNIC are normalised and the CNIC is unique per institute', function () {
    $ok = $this->actingAs($this->owner)->post('/payroll/staff', [
        'name' => 'Imran', 'phone' => '0300-1234567', 'cnic' => '82101-1234567-1', 'joined_on' => '2027-01-01', 'branch_id' => $this->branchA->id,
    ]);
    $ok->assertSessionHasNoErrors();

    $p = DB::table('payroll_profiles')->where('company_id', $this->company->id)->where('name', 'Imran')->first();
    expect($p->phone)->toBe('+923001234567')->and($p->cnic)->toBe('8210112345671');

    $this->actingAs($this->owner)->post('/payroll/staff', [
        'name' => 'Copy', 'cnic' => '8210112345671', 'joined_on' => '2027-01-01', 'branch_id' => $this->branchA->id,
    ])->assertSessionHasErrors('cnic');

    $this->actingAs($this->owner)->post('/payroll/staff', [
        'name' => 'Bad', 'phone' => '12', 'cnic' => '00000-0000000-0', 'joined_on' => '2027-01-01', 'branch_id' => $this->branchA->id,
    ])->assertSessionHasErrors(['phone', 'cnic']);

    // editing the same person keeps their own CNIC
    $profile = $this->as($this->branchA, fn () => PayrollProfile::query()->where('name', 'Imran')->firstOrFail());
    $this->actingAs($this->owner)->put('/payroll/staff/'.$profile->id, [
        'name' => 'Imran Ali', 'phone' => '+92 300 1234567', 'cnic' => '82101-1234567-1', 'joined_on' => '2027-01-01',
    ])->assertSessionHasNoErrors();
});
