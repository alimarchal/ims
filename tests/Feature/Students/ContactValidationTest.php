<?php

namespace Tests\Feature\Students;

use Illuminate\Support\Facades\DB;

/** Masked fields on admission: canonical storage, per-person de-duplication and friendly inline errors (also in Urdu). */
test('the same number or e-mail twice for one person is refused on the repeated row', function () {
    $user = $this->staff(['receptionist'], [$this->main]);

    $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => [
        ['kind' => 'mobile', 'value' => '0300-1234567', 'is_primary' => true],
        ['kind' => 'mobile', 'value' => '+92 300 1234567'],
        ['kind' => 'email', 'value' => 'ayesha@example.test'],
        ['kind' => 'email', 'value' => 'Ayesha@Example.TEST'],
    ]]))->assertStatus(422)
        ->assertJsonValidationErrors(['contacts.1.value', 'contacts.3.value'])
        ->assertJsonMissingValidationErrors(['contacts.0.value', 'contacts.2.value']);

    $this->actingAs($user)->postJson('/students', $this->payload(['guardians' => [
        ['name' => 'Muhammad Khan', 'relationship' => 'father', 'contacts' => [['kind' => 'mobile', 'value' => '03451234567'], ['kind' => 'mobile', 'value' => '0345-1234567']]],
    ]]))->assertStatus(422)->assertJsonValidationErrors('guardians.0.contacts.1.value');

    expect(DB::table('students')->where('company_id', $this->company->id)->count())->toBe(0);
});

test('a student and the guardian may share a number (different people)', function () {
    $id = $this->admit(['contacts' => [['kind' => 'mobile', 'value' => '0300-7654321']], 'guardians' => [
        ['name' => 'Muhammad Khan', 'relationship' => 'father', 'contacts' => [['kind' => 'mobile', 'value' => '+923007654321']]],
    ]]);

    expect(DB::table('contact_points')->where('student_id', $id)->value('value'))->toBe('+923007654321');
});

test('urdu digits and landlines are stored canonical; placeholder CNIC and B-Form are refused', function () {
    $user = $this->staff(['receptionist'], [$this->main]);

    $id = $this->admit(['cnic' => '۸۲۱۰۱-۱۲۳۴۵۶۷-۱', 'contacts' => [
        ['kind' => 'mobile', 'value' => '۰۳۱۱-۲۲۲۳۳۳۴'], ['kind' => 'landline', 'value' => '05822-123456'],
    ]], $user);
    expect(DB::table('students')->where('id', $id)->value('cnic'))->toBe('8210112345671')
        ->and(DB::table('contact_points')->where('student_id', $id)->orderBy('kind')->pluck('value')->all())->toBe(['+925822123456', '+923112223334']);

    $this->actingAs($user)->postJson('/students', $this->payload(['cnic' => '11111-1111111-1']))->assertStatus(422)->assertJsonValidationErrors('cnic');
    $this->actingAs($user)->postJson('/students', $this->payload(['guardians' => [
        ['name' => 'X', 'relationship' => 'father', 'cnic' => '00000-0000000-0'],
    ]]))->assertStatus(422)->assertJsonValidationErrors('guardians.0.cnic');
    $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => [['kind' => 'landline', 'value' => '0300-1234567']]]))
        ->assertStatus(422)->assertJsonValidationErrors('contacts.0.value');
});

test('validation messages follow the user language', function () {
    $user = $this->staff(['receptionist'], [$this->main]);
    $user->forceFill(['locale' => 'ur'])->save();

    $res = $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => [['kind' => 'mobile', 'value' => '0123-4567890']]]))->assertStatus(422);

    expect($res->json('errors')['contacts.0.value'][0])->toContain('موبائل')->toContain('0300-1234567');
});
