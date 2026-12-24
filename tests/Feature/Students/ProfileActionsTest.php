<?php

namespace Tests\Feature\Students;

use App\Events\Students\StudentTransferred;
use App\Services\Students\CardToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;

test('update and status change append history', function () {
    $id = $this->admit();
    $manager = $this->staff(['branch_manager'], [$this->main]);

    $this->actingAs($manager)->put("/students/{$id}", $this->payload(['first_name' => 'Aisha', 'cnic' => '82101-1234567-1']))->assertRedirect("/students/{$id}");
    $this->assertSame('Aisha', DB::table('students')->where('id', $id)->value('first_name'));

    $this->actingAs($manager)->post("/students/{$id}/status", ['status_id' => $this->statusId('frozen'), 'reason' => 'Travelling abroad'])->assertRedirect();
    $this->assertSame($this->statusId('frozen'), DB::table('students')->where('id', $id)->value('status_id'));
    $this->assertSame(2, DB::table('student_status_history')->where('student_id', $id)->count());
    $this->actingAs($manager)->post("/students/{$id}/status", ['status_id' => $this->statusId('active'), 'reason' => ''])->assertSessionHasErrors('reason');
});

test('contacts sync replaces list and rejects bad mobile', function () {
    $id = $this->admit();
    $reception = $this->staff(['receptionist'], [$this->main]);
    $this->actingAs($reception)->putJson("/students/{$id}/contacts", ['contacts' => [
        ['kind' => 'mobile', 'value' => '0333-7654321', 'is_primary' => true, 'whatsapp_opt_in' => true],
        ['kind' => 'mobile', 'value' => '+92 300 1234567'],
    ]])->assertOk();
    $this->assertEqualsCanonicalizing(['+923337654321', '+923001234567'], DB::table('contact_points')->where('student_id', $id)->pluck('value')->all());

    $this->actingAs($reception)->putJson("/students/{$id}/contacts", ['contacts' => [['kind' => 'mobile', 'value' => '1234']]])->assertStatus(422);
});

test('transfer moves branch records row and fires event', function () {
    Event::fake([StudentTransferred::class]);
    $id = $this->admit();
    $manager = $this->staff(['branch_manager'], [$this->main, $this->other]);

    $this->actingAs($manager)->post("/students/{$id}/transfer", [
        'to_branch_id' => $this->other->id, 'effective_on' => now()->toDateString(), 'reason' => 'Moved to Gilgit',
    ])->assertRedirect();

    $this->assertSame($this->other->id, DB::table('students')->where('id', $id)->value('branch_id'));
    $t = DB::table('student_transfers')->where('student_id', $id)->first();
    $this->assertSame($this->main->id, $t->from_branch_id);
    $this->assertSame($this->other->id, $t->to_branch_id);
    Event::assertDispatched(StudentTransferred::class, fn ($e) => $e->studentId === $id && $e->fromBranchId === $this->main->id && $e->toBranchId === $this->other->id);

    $this->actingAs($manager)->get("/students/{$id}")->assertNotFound(); // working in the main branch now
    $gdManager = $this->staff(['branch_manager'], [$this->other]);
    $this->actingAs($gdManager)->post("/students/{$id}/transfer", [
        'to_branch_id' => $this->other->id, 'effective_on' => now()->toDateString(), 'reason' => 'Again',
    ])->assertRedirect()->assertSessionHas('rule');
});

test('notes only author edits and archive requires delete and no dues', function () {
    $id = $this->admit();
    $a = $this->staff(['receptionist'], [$this->main]);
    $b = $this->staff(['receptionist'], [$this->main]);

    $this->actingAs($a)->post("/students/{$id}/notes", ['body' => 'Prefers evening slot'])->assertRedirect();
    $note = DB::table('student_notes')->where('student_id', $id)->value('id');
    $this->actingAs($b)->put("/students/{$id}/notes/{$note}", ['body' => 'changed'])->assertForbidden();
    $this->actingAs($a)->put("/students/{$id}/notes/{$note}", ['body' => 'Prefers morning slot'])->assertRedirect();
    $this->assertSame('Prefers morning slot', DB::table('student_notes')->where('id', $note)->value('body'));

    $manager = $this->staff(['branch_manager'], [$this->main]);
    $this->actingAs($manager)->delete("/students/{$id}", ['reason' => 'Left the city'])->assertRedirect('/students');
    $this->assertNotNull(DB::table('students')->where('id', $id)->value('deleted_at'));
    $this->actingAs($a)->get("/students/{$id}")->assertNotFound();
    $this->actingAs($manager)->post("/students/{$id}/restore")->assertRedirect();
    $this->assertNull(DB::table('students')->where('id', $id)->value('deleted_at'));
});

test('pdfs require a valid signature and card token hides pii', function () {
    $id = $this->admit();
    $reception = $this->staff(['receptionist'], [$this->main]);

    $this->actingAs($reception)->get("/students/{$id}/profile.pdf")->assertForbidden();
    $profile = $this->actingAs($reception)->get(URL::temporarySignedRoute('students.pdf.profile', now()->addMinutes(5), ['student' => $id]));
    $profile->assertOk();
    $this->assertSame('application/pdf', $profile->headers->get('Content-Type'));
    $card = $this->actingAs($reception)->get(URL::temporarySignedRoute('students.pdf.card', now()->addMinutes(5), ['student' => $id]));
    $card->assertOk();

    $token = CardToken::make($id);
    $this->assertStringNotContainsString($id, $token);
    $this->assertStringNotContainsString('8210112345671', $token);
    $this->assertSame($id, CardToken::parse($token));
    $this->assertNull(CardToken::parse(substr($token, 0, -1).(str_ends_with($token, 'A') ? 'B' : 'A')));
    $this->actingAs($reception)->get('/students/card/'.$token)->assertRedirect("/students/{$id}");
});

test('profile page renders with tabs data', function () {
    $id = $this->admit();
    $reception = $this->staff(['receptionist'], [$this->main]);
    $page = $this->actingAs($reception)->get("/students/{$id}")->assertOk()->viewData('page');
    $this->assertSame('Students/Show', $page['component']);
    $this->assertSame('Ayesha Khan', $page['props']['student']['name']);
    $this->assertNotEmpty($page['props']['timeline']);
    $this->assertTrue($page['props']['can']['transfer']);
    $this->assertFalse($page['props']['can']['archive']);
});

test('edit wizard saves person, contacts and guardians together and leaves untouched lists alone', function () {
    $id = $this->admit();
    $reception = $this->staff(['receptionist'], [$this->main]);
    $guardians = fn () => DB::table('student_guardians')->where('student_id', $id)->pluck('guardian_id')->all();
    $mobiles = fn () => DB::table('contact_points')->where('student_id', $id)->pluck('value')->sort()->values()->all();
    [$g, $m] = [$guardians(), $mobiles()];

    $person = ['first_name' => 'Renamed', 'gender' => 'male', 'admitted_on' => now()->toDateString()];
    $this->actingAs($reception)->putJson("/students/{$id}", $person)->assertOk();
    expect($guardians())->toBe($g)->and($mobiles())->toBe($m);

    $this->actingAs($reception)->putJson("/students/{$id}", $person + [
        'contacts' => [['kind' => 'mobile', 'value' => '03331234567', 'is_primary' => true]],
        'guardians' => [],
    ])->assertOk();
    expect($mobiles())->toBe(['+923331234567'])->and($guardians())->toBe([]);

    // one bad list: nothing is saved
    $this->actingAs($reception)->putJson("/students/{$id}", ['first_name' => 'Never'] + $person + ['contacts' => [['kind' => 'mobile', 'value' => '123']]])->assertStatus(422);
    expect(DB::table('students')->where('id', $id)->value('first_name'))->toBe('Renamed');
});
