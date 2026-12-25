<?php

namespace Tests\Feature\Students;

use App\Events\Students\StudentAdmitted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

test('admission creates student with number history normalized contacts and event', function () {
    Event::fake([StudentAdmitted::class]);
    $reception = $this->staff(['receptionist'], [$this->main]);

    $res = $this->actingAs($reception)->postJson('/students', $this->payload())->assertCreated();
    $id = $res->json('uuid');
    $this->assertStringContainsString('/enrollments/create', $res->json('redirect'));
    $this->assertStringContainsString('student='.$id, $res->json('redirect'));

    $s = DB::table('students')->where('id', $id)->first();
    $this->assertSame('8210112345671', $s->cnic);
    $this->assertSame($this->main->id, $s->branch_id);
    $this->assertSame($this->statusId('active'), $s->status_id);
    $this->assertNotEmpty($s->admission_no);

    $contacts = DB::table('contact_points')->where('student_id', $id)->orderBy('kind')->get()->keyBy('kind');
    $this->assertSame('+923001234567', $contacts['mobile']->value);
    $this->assertTrue((bool) $contacts['mobile']->is_primary);
    $this->assertFalse((bool) $contacts['mobile']->email_opt_in, 'an e-mail opt-in on a mobile is dropped');
    $this->assertSame('ayesha@example.test', $contacts['email']->value);
    $this->assertTrue((bool) $contacts['email']->is_primary, 'first contact of a kind becomes primary');

    $g = DB::table('student_guardians')->where('student_id', $id)->first();
    $this->assertNotNull($g);
    $this->assertSame('+923451234567', DB::table('contact_points')->where('guardian_id', $g->guardian_id)->value('value'));
    $this->assertSame(1, DB::table('student_status_history')->where('student_id', $id)->count());

    Event::assertDispatched(StudentAdmitted::class, fn ($e) => $e->studentId === $id && $e->branchId === $this->main->id);
});

test('admission numbers are sequential per branch', function () {
    $a = $this->admit(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03001111111']]]);
    $b = $this->admit(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03002222222']], 'guardians' => []]);
    $na = DB::table('students')->where('id', $a)->value('admission_no');
    $nb = DB::table('students')->where('id', $b)->value('admission_no');
    $this->assertNotSame($na, $nb);
    $this->assertSame((int) substr($na, -5) + 1, (int) substr($nb, -5));
});

test('strict formats are rejected', function () {
    $user = $this->staff(['receptionist'], [$this->main]);

    $this->actingAs($user)->postJson('/students', $this->payload(['cnic' => '12345-123456-1']))->assertStatus(422)->assertJsonValidationErrors('cnic');
    $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => [['kind' => 'mobile', 'value' => '0123-4567890']]]))
        ->assertStatus(422)->assertJsonValidationErrors('contacts.0.value');
    $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => [['kind' => 'email', 'value' => 'not-an-email']]]))
        ->assertStatus(422)->assertJsonValidationErrors('contacts.0.value');
    $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => []]))->assertStatus(422)->assertJsonValidationErrors('contacts');
    $this->actingAs($user)->postJson('/students', $this->payload(['dob' => now()->addDay()->toDateString()]))->assertStatus(422)->assertJsonValidationErrors('dob');
    $this->actingAs($user)->postJson('/students', $this->payload(['district_id' => '019b0000-0000-7000-8000-000000000000']))->assertStatus(422)->assertJsonValidationErrors('district_id');

    $this->assertSame(0, DB::table('students')->where('company_id', $this->company->id)->count());
});

test('duplicate cnic is blocked with modal reason even across branches', function () {
    $first = $this->admit();
    $gd = $this->staff(['receptionist'], [$this->other]);

    $res = $this->actingAs($gd)->postJson('/students', $this->payload([
        'contacts' => [['kind' => 'mobile', 'value' => '03119999999']], 'confirm_duplicates' => true,
    ]))->assertStatus(422);

    $this->assertSame('duplicate_cnic', $res->json('reason'));
    $match = collect($res->json('context.matches'))->firstWhere('uuid', $first);
    $this->assertNotNull($match);
    $this->assertFalse($match['openable'], 'a student of another branch is reported but cannot be opened');
});

test('duplicate phone requires confirmation', function () {
    $this->admit();
    $user = $this->staff(['receptionist'], [$this->main]);
    $sibling = $this->payload(['first_name' => 'Bilal', 'gender' => 'male', 'cnic' => null, 'guardians' => []]);

    $res = $this->actingAs($user)->postJson('/students', $sibling)->assertStatus(422);
    $this->assertSame('duplicate_phone', $res->json('reason'));

    $this->actingAs($user)->postJson('/students', $sibling + ['confirm_duplicates' => true])->assertCreated();

    $check = $this->actingAs($user)->postJson('/students/check-duplicates', ['phones' => ['0300-1234567']])->assertOk();
    $this->assertCount(2, $check->json('matches'));
});

test('a shared landline is found as a duplicate too', function () {
    $user = $this->staff(['receptionist'], [$this->main]);
    $contacts = [['kind' => 'mobile', 'value' => '03007654321'], ['kind' => 'landline', 'value' => '05822-445566']];
    $this->actingAs($user)->postJson('/students', $this->payload(['contacts' => $contacts]))->assertCreated();

    $check = $this->actingAs($user)->postJson('/students/check-duplicates', ['phones' => ['05822-445566']])->assertOk();
    $this->assertCount(1, $check->json('matches'));
});

test('photo and cnic scans are private and need documents permission', function () {
    // A private disk with its own root: Storage::fake() shares storage/framework/testing with concurrently running suites.
    $root = sys_get_temp_dir().'/ims-students-'.bin2hex(random_bytes(6));
    config(['filesystems.disks.private' => ['driver' => 'local', 'root' => $root, 'visibility' => 'private']]);
    Storage::forgetDisk('private');
    $reception = $this->staff(['receptionist'], [$this->main]);
    $body = $this->payload();
    $res = $this->actingAs($reception)->post('/students', [
        'payload' => json_encode($body),
        'photo' => UploadedFile::fake()->image('me.jpg', 300, 400),
        'cnic_front' => UploadedFile::fake()->image('front.jpg', 600, 380),
    ], ['Accept' => 'application/json'])->assertCreated();
    $id = $res->json('uuid');

    $docs = DB::table('student_documents')->where('student_id', $id)->get()->keyBy('kind');
    $this->assertCount(2, $docs);
    $this->assertSame('private', $docs['cnic_front']->disk);
    $this->assertFileExists($root.'/'.$docs['cnic_front']->path);
    $this->assertStringStartsNotWith(public_path(), $root);

    $this->actingAs($reception)->get("/students/{$id}/documents/{$docs['cnic_front']->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    $accountant = $this->staff(['accountant'], [$this->main]);
    $this->actingAs($accountant)->get("/students/{$id}/documents/{$docs['photo']->id}")->assertOk();
    $this->actingAs($accountant)->get("/students/{$id}/documents/{$docs['cnic_front']->id}")->assertForbidden();

    auth()->logout();
    $this->get("/students/{$id}/documents/{$docs['photo']->id}")->assertRedirect();
});
