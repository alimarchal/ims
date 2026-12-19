<?php

namespace Tests\Feature\Crm;

use Illuminate\Support\Facades\DB;

/** CRM inquiries, contacts and appointments share the phone / e-mail rules (overseas numbers allowed with their + code). */
test('lead phones and e-mail are stored canonical; junk is refused inline', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'receptionist');

    $id = $this->actingAs($u)->postJson('/crm/leads', ['name' => ' Hina ', 'phone' => '۰۳۰۰ ۵۵۵۰۰۰۹', 'phone2' => '+44 20 7946 0958', 'email' => 'Hina@Example.PK', 'source' => 'phone'])
        ->assertSuccessful()->json('id');
    $lead = DB::table('leads')->where('id', $id)->first();
    expect($lead->phone)->toBe('+923005550009')->and($lead->phone2)->toBe('+442079460958')->and($lead->email)->toBe('hina@example.pk');

    $this->actingAs($u)->postJson('/crm/leads', ['name' => 'X', 'phone' => '12345', 'source' => 'phone'])->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->actingAs($u)->postJson('/crm/leads', ['name' => 'X', 'source' => 'phone'])->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->actingAs($u)->postJson('/crm/leads', ['name' => 'X', 'phone' => '0300-5550010', 'email' => 'not-mail', 'source' => 'phone'])->assertStatus(422)->assertJsonValidationErrors('email');
});

test('marketing contacts use the same rules', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'receptionist');

    $this->actingAs($u)->postJson('/crm/contacts', ['name' => 'Zara', 'phone' => '0333-1234567', 'source' => 'walk_in'])->assertCreated();
    expect(DB::table('marketing_contacts')->where('company_id', $c->id)->value('phone'))->toBe('+923331234567');

    $this->actingAs($u)->postJson('/crm/contacts', ['name' => 'Bad', 'phone' => '0333-12', 'source' => 'walk_in'])->assertStatus(422)->assertJsonValidationErrors('phone');
});
