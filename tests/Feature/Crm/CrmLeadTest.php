<?php

namespace Tests\Feature\Crm;

use App\Events\Students\StudentAdmitted;
use App\Services\Crm\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('phone normalisation', function () {
    $this->assertSame('+923001234567', Phone::normalize('0300-1234567'));
    $this->assertSame('+923001234567', Phone::normalize('+92 300 1234567'));
    $this->assertSame('+923001234567', Phone::normalize('3001234567'));
    $this->assertSame('+923001234567', Phone::normalize('3.001234567E9'));
    $this->assertNull(Phone::normalize('12345'));
    $this->assertNull(Phone::normalize(''));
});

test('a wrong date typed in the address of a list is ignored', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $this->lead($c, $b, 'Old Lead', '+923222222222');
    $owner = $this->staff($c->id, $b->id, 'owner');

    foreach (['/crm/leads', '/messages', '/online'] as $url) {
        $this->actingAs($owner)->get($url.'?filter[created_from]=abc&filter[created_to]=xyz')->assertOk();
    }
});

test('an unknown filter in the address of a list gets our own error page, in the language of the user', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $owner = $this->staff($c->id, $b->id, 'owner');

    $this->actingAs($owner)->get('/crm/leads?filter[nothing]=x')->assertStatus(400)->assertSee('This address is not valid')->assertDontSee('Oops');
    $owner->forceFill(['locale' => 'ur'])->save();
    $this->actingAs($owner)->get('/crm/leads?filter[nothing]=x')->assertStatus(400)->assertSee('یہ پتہ درست نہیں');
});

test('quick add detects duplicates against students leads and contacts', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'receptionist');
    $this->makeStudent($c, $b, 'Sana', [], 'active', '+923211111111');
    $this->lead($c, $b, 'Old Lead', '+923222222222');
    $this->contactRow($c, $b, 'Old Contact', '+923233333333');

    foreach (['0321-1111111' => 'student', '0322 2222222' => 'lead', '03233333333' => 'contact'] as $phone => $type) {
        $r = $this->actingAs($u)->postJson('/crm/leads/check', ['phone' => $phone])->assertOk();
        $this->assertContains($type, collect($r->json('matches'))->pluck('type')->all(), $phone);
    }
    $this->actingAs($u)->postJson('/crm/leads/check', ['phone' => '03009990000'])->assertOk()->assertJsonCount(0, 'matches');
});

test('create lead through http and pipeline', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'receptionist');

    $resp = $this->actingAs($u)->postJson('/crm/leads', ['name' => 'Hina', 'phone' => '0300 5550001', 'source' => 'phone']);
    $id = $resp->assertSuccessful()->json('id');
    $this->assertNotNull($id);
    $lead = DB::table('leads')->where('id', $id)->first();
    $this->assertSame('+923005550001', $lead->phone);
    $this->assertSame($b->id, $lead->branch_id);
    $this->assertFalse((bool) $lead->consent_whatsapp);

    $this->actingAs($u)->postJson("/crm/leads/{$id}/status", ['status' => 'lost'])->assertStatus(422);
    $this->actingAs($u)->postJson("/crm/leads/{$id}/status", ['status' => 'lost', 'reason' => 'Too far'])->assertRedirect();
    $this->assertSame('lost', DB::table('leads')->where('id', $id)->value('status'));
    $this->assertGreaterThanOrEqual(2, DB::table('lead_activities')->where('lead_id', $id)->count());
});

test('an inquiry keeps the programs the person asked about', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'receptionist');
    [$one, $two] = array_map(function (string $code) use ($c) {
        DB::table('programs')->insert(['id' => $id = (string) Str::uuid7(), 'company_id' => $c->id, 'code' => $code, 'name' => $code, 'kind' => 'certificate',
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }, ['OFFICE', 'DESIGN']);
    $asked = fn (string $id) => DB::table('lead_programs')->where('lead_id', $id)->where('company_id', $c->id)->pluck('program_id')->all();

    $id = $this->actingAs($u)->postJson('/crm/leads', ['name' => 'Hina', 'phone' => '0300 5550002', 'source' => 'phone', 'program_ids' => [$one]])->assertSuccessful()->json('id');
    $this->assertSame([$one], $asked($id));

    $this->actingAs($u)->putJson("/crm/leads/{$id}", ['name' => 'Hina', 'phone' => '0300 5550002', 'source' => 'phone', 'program_ids' => [$two]])->assertSessionHasNoErrors();
    $this->assertSame([$two], $asked($id));
});

test('convert redirects to admission with prefill', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'branch_manager');
    $id = $this->lead($c, $b, 'Zara Ahmed', '+923001230000');

    $r = $this->actingAs($u)->post("/crm/leads/{$id}/convert");
    $r->assertRedirect();
    $this->assertStringContainsString('/students/create', $r->headers->get('Location'));
    $this->assertStringNotContainsString('923001230000', $r->headers->get('Location'), 'no personal data in the address');

    $prefill = fn (string $url) => $this->get($url)->assertOk()->viewData('page')['props']['prefill'];
    $this->assertSame(['Zara', 'Ahmed', '+923001230000'], array_slice(array_values($prefill($r->headers->get('Location'))), 0, 3));
    $this->assertSame($id, session('crm.converting_lead'));
    // the admission was left; the next one is somebody else and must not close this inquiry
    $this->assertNull($prefill('/students/create'));
    $this->assertNull(session('crm.converting_lead'));
});

test('admitting a student marks matching lead admitted', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $leadId = $this->lead($c, $b, 'Amna', '+923217654321');
    $student = $this->makeStudent($c, $b, 'Amna', [], 'active', '+923217654321');

    event(new StudentAdmitted($student->id, $c->id, $b->id));

    $row = DB::table('leads')->where('id', $leadId)->first();
    $this->assertSame('admitted', $row->status);
    $this->assertSame($student->id, $row->student_id);
});

test('appointment conflict warning and lead status link', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $u = $this->staff($c->id, $b->id, 'receptionist');
    $leadId = $this->lead($c, $b);
    $day = now()->addDay()->format('Y-m-d');
    $payload = ['kind' => 'counselling', 'lead_id' => $leadId, 'starts_at' => $day.' 10:00', 'duration_minutes' => 60, 'staff_id' => $u->id];

    $first = $this->actingAs($u)->postJson('/crm/appointments', $payload)->assertSuccessful();
    $this->assertSame('appointment', DB::table('leads')->where('id', $leadId)->value('status'));

    $r = $this->actingAs($u)->postJson('/crm/appointments/conflicts', ['starts_at' => $day.' 10:30', 'duration_minutes' => 30, 'staff_id' => $u->id])->assertOk();
    $this->assertNotEmpty($r->json('conflicts'));
    $r = $this->actingAs($u)->postJson('/crm/appointments/conflicts', ['starts_at' => $day.' 11:00', 'duration_minutes' => 30, 'staff_id' => $u->id])->assertOk();
    $this->assertEmpty($r->json('conflicts'));
    $this->assertNotNull($first->json());
});
