<?php

namespace Tests\Feature\Certificates;

use App\Mail\Certificates\DailyDigestMail;
use App\Models\Platform\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(HttpFlowTestHelpers::class);

test('role matrix for direct urls', function () {
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);
    $recep = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $viewer = $this->staff($this->company, ['viewer'], [$this->branch]);
    $teacher = $this->teacher();

    $this->actingAs($officer)->get('/certificates/eligible')->assertOk();
    $this->actingAs($officer)->get('/certificates/settings')->assertOk();
    $this->actingAs($recep)->get('/certificates')->assertOk();
    $this->actingAs($recep)->get('/certificates/verify')->assertOk();
    $this->actingAs($recep)->get('/certificates/eligible')->assertForbidden();
    $this->actingAs($recep)->get('/certificates/settings')->assertForbidden();
    $this->actingAs($recep)->postJson('/certificates/issue', [])->assertForbidden();
    $this->actingAs($viewer)->get('/certificates')->assertOk();
    $this->actingAs($viewer)->get('/certificates/verify')->assertForbidden();
    $this->actingAs($viewer)->get('/marks')->assertForbidden();
    $this->actingAs($teacher)->get('/marks')->assertOk();
    $this->actingAs($teacher)->get('/attendance')->assertOk();
    $this->actingAs($teacher)->get('/certificates/eligible')->assertForbidden();
    $this->actingAs($teacher)->put('/certificates/templates/default', [])->assertForbidden();
});

test('issue revoke and reissue over http with permissions and isolation', function () {
    $fx = $this->finishedEnrollment();
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);

    $res = $this->issueVia($fx['enrollment'], $officer);
    $this->assertSame(1, $res['issued']);
    $id = $res['results'][0]['issue_id'] ?? DB::table('certificate_issues')->value('id');

    $this->actingAs($officer)->get("/certificates/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($officer)->get('/certificates')->assertOk()->assertInertia(fn ($p) => $p->component('Certificates/Issued/Index'));

    // other branch / company: 404 on direct URLs
    $other = $this->staff($this->company, ['certificate_officer'], [$this->branch($this->company, 'B2')]);
    $alien = $this->institute('Other Institute', 'OTH')['owner'];
    foreach ([$other, $alien] as $u) {
        $this->actingAs($u)->get("/certificates/{$id}/pdf")->assertNotFound();
        $this->actingAs($u)->post("/certificates/{$id}/revoke", ['reason' => 'nope'])->assertNotFound();
        $this->actingAs($u)->post("/certificates/{$id}/reissue", ['template' => 'classic_gold', 'language' => 'en', 'reason' => 'nope'])->assertNotFound();
    }

    // revoke needs the permission and a reason
    $recep = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $this->actingAs($recep)->post("/certificates/{$id}/revoke", ['reason' => 'x y z'])->assertForbidden();
    $this->actingAs($officer)->post("/certificates/{$id}/revoke", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($officer)->post("/certificates/{$id}/revoke", ['reason' => 'Issued by mistake'])->assertRedirect();
    $this->assertNotNull(DB::table('certificate_issues')->where('id', $id)->value('revoked_at'));
    $this->actingAs($officer)->get("/certificates/{$id}/pdf")->assertStatus(410);

    $this->actingAs($officer)->post("/certificates/{$id}/reissue", ['template' => 'royal_blue', 'language' => 'bilingual', 'bw' => true, 'reason' => 'Name corrected'])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSame(1, DB::table('certificate_issues')->whereNull('revoked_at')->count());
    $this->assertSame(2, DB::table('certificate_issues')->count());
});

test('bulk issue reports partial failures', function () {
    $a = $this->finishedEnrollment();
    $b = $this->finishedEnrollment(opts: ['item_status' => 'running']);
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);
    $res = $this->actingAs($officer)->postJson('/certificates/issue', ['enrollments' => [$a['enrollment'], $b['enrollment'], (string) Str::uuid()], 'template' => 'classic_gold', 'language' => 'ur'])->assertOk()->json();
    $this->assertSame(1, $res['issued']);
    $this->assertSame(2, $res['failed']);
    $this->actingAs($officer)->postJson('/certificates/issue', ['enrollments' => [$a['enrollment']], 'template' => 'bogus', 'language' => 'en'])->assertStatus(422);
});

test('wizard and preview render for officer', function () {
    $fx = $this->finishedEnrollment();
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);
    $this->actingAs($officer)->get('/certificates/issue?enrollments[]='.$fx['enrollment'])->assertOk()->assertInertia(fn ($p) => $p->component('Certificates/Issue/Wizard'));
    $this->actingAs($officer)->get('/certificates/issue/preview?enrollment='.$fx['enrollment'].'&template=classic_gold&language=en')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($officer)->get('/certificates/templates')->assertOk();
});

test('settings save upload and default template', function () {
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);
    $payload = [
        'require_fee_clearance' => true, 'require_pass' => true, 'require_marks' => false, 'pass_percent' => 45,
        'grade_bands' => [['min' => 80, 'grade' => 'A'], ['min' => 45, 'grade' => 'P']],
        'verify_name_display' => 'hidden', 'verification_base_url' => 'https://verify.example.pk', 'default_template' => 'royal_blue',
        'default_language' => 'bilingual', 'default_bw' => false, 'registration_text' => 'Reg 123',
        'digest_recipients' => "boss@example.test\nsecond@example.test",
        'signers' => [['name' => 'Principal Name', 'title' => 'Principal']],
    ];
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $this->actingAs($officer)->post('/certificates/settings', $payload + ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)])->assertSessionHasNoErrors();

    $this->asTenant(function () {
        $this->assertEquals(45, Setting::lookup('assessment.pass_percent'));
        $this->assertSame('hidden', Setting::lookup('certificates.verify_name_display'));
        $logo = Setting::lookup('certificates.logo');
        $this->assertStringStartsWith('local:certificates/', $logo);
        Storage::disk('local')->assertExists(substr($logo, 6));
        Storage::disk('public')->assertDirectoryEmpty('/');
    });

    $this->actingAs($officer)->post('/certificates/settings', $payload + ['logo' => UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')])->assertSessionHasErrors('logo');
    $this->actingAs($officer)->post('/certificates/settings', $payload + ['logo' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertSessionHasErrors('logo');

    $program = DB::table('programs')->where('company_id', $this->company->id)->value('id');
    $this->actingAs($officer)->put('/certificates/templates/default', ['template' => 'classic_gold', 'program' => $program])->assertRedirect();
    $this->asTenant(fn () => $this->assertSame('classic_gold', Setting::lookup('certificates.program_template.'.$program)));
});

test('daily digest uses configured recipients only', function () {
    Mail::fake();
    $fx = $this->finishedEnrollment();
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);
    $this->issueVia($fx['enrollment'], $officer);

    $this->artisan('ims:certificates:daily-digest')->assertSuccessful();
    Mail::assertNothingSent();

    $this->asTenant(fn () => Setting::put('certificates.digest_recipients', ['boss@example.test']));
    $this->artisan('ims:certificates:daily-digest')->assertSuccessful();
    Mail::assertSent(DailyDigestMail::class, fn ($m) => $m->hasTo('boss@example.test'));

    Mail::fake();
    $this->artisan('ims:certificates:daily-digest', ['--date' => '2020-01-01'])->assertSuccessful();
    Mail::assertNothingSent();
});

test('main lists do not n plus one', function () {
    $officer = $this->staff($this->company, ['certificate_officer'], [$this->branch]);
    $measure = function (string $url) use ($officer) {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($officer)->get($url)->assertOk();

        return count(DB::getQueryLog());
    };

    foreach ($urls0 = ['/marks', '/certificates', '/certificates/eligible'] as $u) {
        $this->actingAs($officer)->get($u)->assertOk(); // warm caches (permissions, settings)
    }
    $first = $this->finishedEnrollment();
    $this->issueVia($first['enrollment'], $officer);
    $this->finishedEnrollment();
    $this->finishedEnrollment();
    $urls = ['/marks', '/certificates', '/certificates/eligible'];
    $small = array_map($measure, $urls);

    for ($i = 0; $i < 8; $i++) {
        $e = $this->finishedEnrollment();
        if ($i % 2 === 0) {
            $this->issueVia($e['enrollment'], $officer);
        }
    }
    $large = array_map($measure, $urls);
    foreach ($urls as $i => $u) {
        $this->assertSame($small[$i], $large[$i], "$u query count grew with rows ({$small[$i]} -> {$large[$i]})");
    }
});

trait HttpFlowTestHelpers
{
    private function issueVia(string $enrollment, $user, string $template = 'classic_gold'): array
    {
        return $this->actingAs($user)->postJson('/certificates/issue', ['enrollments' => [$enrollment], 'template' => $template, 'language' => 'en'])->assertOk()->json();
    }
}
