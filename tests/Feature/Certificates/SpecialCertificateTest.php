<?php

namespace Tests\Feature\Certificates;

use App\Models\Certificate\CertificateIssue;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\SnapshotSigner;
use App\Services\Certificates\Special\RecipientList;
use App\Services\Certificates\Special\SpecialCertificateIssuer;
use App\Services\Certificates\Special\SpecialTypes;
use Illuminate\Http\UploadedFile;

uses(SpecialCertificateTestHelpers::class);

/** Special / one-off certificates: manual recipient, existing student, bulk list, own serial series, verification. */
test('manual recipient gets its own serial series and public verification', function () {
    $issuer = app(SpecialCertificateIssuer::class);
    $a = $this->asTenant(fn () => $issuer->issue($this->event(['name' => 'Sana Malik', 'father' => 'Malik Aslam']), $this->owner));
    $b = $this->asTenant(fn () => $issuer->issue($this->event(['type' => 'workshop', 'name' => 'Sana Malik']), $this->owner));
    $c = $this->asTenant(fn () => $issuer->issue($this->event(['name' => 'Bilal Ahmed']), $this->owner));

    $this->assertMatchesRegularExpression('/^TRN-\d\d-000001$/', $a->serial);
    $this->assertMatchesRegularExpression('/^WSH-\d\d-000001$/', $b->serial, 'each type has its own series');
    $this->assertMatchesRegularExpression('/^TRN-\d\d-000002$/', $c->serial);
    $this->assertNull($a->enrollment_id);
    $this->assertSame('training', $a->kind);
    $this->assertSame('Certificate of Training', $a->snapshot['title_override']);
    $this->assertTrue(SnapshotSigner::valid($a->snapshot));

    $this->get('/c/'.$a->verify_code)->assertOk()->assertSee('Advanced Excel Workshop');
    $this->getJson('/api/v1/certificates/verify/'.$a->verify_code)->assertOk()->assertJsonPath('status', 'valid');

    $pdf = $this->asTenant(fn () => app(CertificateIssuer::class)->pdf($a));
    $this->assertStringStartsWith('%PDF', $pdf);
});

test('existing student keeps the link and fields follow the type setting', function () {
    $fx = $this->finishedEnrollment(opts: ['admission_no' => 'ADM-91']);
    $this->asTenant(fn () => Setting::put('certificates.special_fields.training', ['dates'], 'certificates'));
    $issue = $this->asTenant(fn () => app(SpecialCertificateIssuer::class)->issue($this->event(['student_id' => $fx['student']]), $this->owner));

    $this->assertSame($fx['student'], $issue->student_id);
    $this->assertSame('ADM-91', $issue->snapshot['admission_no']);
    $this->assertNull($issue->snapshot['father_name'], 'organisation/father is not a shown field of this type any more');
    $this->assertSame([], $issue->snapshot['extras'], 'venue, hours and remarks are hidden by the setting');
    $this->assertSame('2026-03-01', $issue->snapshot['start_date']);
});

test('bulk list parses and reports per row', function () {
    $rows = RecipientList::parse("Name,Father,CNIC\nAli Raza, Raza Khan, 82101-1234567-1\n\nHina;Org Ltd\n\"Khan, Zaid\"\tZ Sr");
    $this->assertCount(3, $rows);
    $this->assertSame('Ali Raza', $rows[0]['name']);
    $this->assertSame('Khan, Zaid', $rows[2]['name']);

    $out = $this->asTenant(fn () => app(SpecialCertificateIssuer::class)->issueMany($this->event(), array_merge($rows, [['name' => '']]), $this->owner));
    $this->assertSame([true, true, true, false], array_column($out, 'ok'));
    $this->assertSame(3, CertificateIssue::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('kind', 'training')->count());
});

test('http issue manual with photo and permissions', function () {
    $this->actingAs($this->owner);
    $img = UploadedFile::fake()->image('p.jpg', 400, 500);
    $r = $this->post('/certificates/special', $this->event(['mode' => 'manual', 'name' => 'Noor Fatima', 'photo' => 1, 'photo_file' => $img, 'template' => 'royal_blue']), ['Accept' => 'application/json']);
    $r->assertOk()->assertJsonPath('issued', 1);
    $issue = CertificateIssue::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('kind', 'training')->firstOrFail();
    $this->assertTrue($issue->snapshot['opts']['photo']);
    $this->assertStringStartsWith('local:certificates/', $issue->snapshot['photo_path']);

    $this->postJson('/certificates/special', $this->event(['mode' => 'bulk', 'list' => "A One\nB Two"]))->assertOk()->assertJsonPath('issued', 2);
    $this->post('/certificates/special/preview', $this->event(['mode' => 'manual', 'name' => 'Preview Person']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->getJson('/certificates/special')->assertOk();

    $teacher = $this->teacher();
    $this->actingAs($teacher)->postJson('/certificates/special', $this->event(['mode' => 'manual', 'name' => 'X']))->assertForbidden();
});

test('the ticked fields are printed, a student is found by full name and a list over the limit is refused', function () {
    $this->actingAs($this->owner);
    $post = fn (array $in) => $this->postJson('/certificates/special', $this->event(['type' => 'workshop', 'mode' => 'manual', 'name' => 'Sana Malik'] + $in))->assertOk();
    $extras = fn () => array_column(CertificateIssue::query()->withoutGlobalScopes()->where('kind', 'workshop')->latest('id')->firstOrFail()->snapshot['extras'], 'key');
    $post(['fields' => ['remarks']]);   // not a default field of a workshop
    $this->assertSame(['remarks'], $extras());
    $post(['fields' => null]);          // every box cleared
    $this->assertSame([], $extras());

    $student = Student::query()->withoutGlobalScopes()->findOrFail($this->finishedEnrollment()['student']);
    $this->assertSame([$student->id], array_column($this->getJson('/certificates/special/students?q='.urlencode($student->full_name))->json('data'), 'id'));

    $this->postJson('/certificates/special', $this->event(['mode' => 'bulk', 'list' => implode("\n", array_map(fn ($i) => "Person $i", range(1, RecipientList::MAX + 1)))]))->assertJsonValidationErrors('list');
});

test('special certificates cannot be reissued but can be revoked', function () {
    $a = $this->asTenant(fn () => app(SpecialCertificateIssuer::class)->issue($this->event(['name' => 'Sana Malik']), $this->owner));
    $this->actingAs($this->owner)->postJson('/certificates/'.$a->id.'/reissue', ['template' => 'classic_gold', 'language' => 'en', 'reason' => 'typo here'])->assertStatus(422);
    $this->actingAs($this->owner)->post('/certificates/'.$a->id.'/revoke', ['reason' => 'issued by mistake'])->assertRedirect();
    $this->get('/c/'.$a->verify_code)->assertOk()->assertSee('revoked', false);
    $this->assertSame(8, count(SpecialTypes::keys()));
});

test('all types render in every language', function () {
    foreach (SpecialTypes::keys() as $type) {
        foreach (['en', 'ur', 'bilingual'] as $lang) {
            $pdf = $this->asTenant(fn () => app(SpecialCertificateIssuer::class)->preview($this->event(['type' => $type, 'language' => $lang, 'template' => SpecialTypes::defaultTemplate($type), 'name' => 'Sana Malik', 'title_ur' => 'ایکسل ورکشاپ', 'position' => 'First']), null));
            $this->assertStringStartsWith('%PDF', $pdf, "$type/$lang");
        }
    }
});

trait SpecialCertificateTestHelpers
{
    private function event(array $over = []): array
    {
        return $over + ['type' => 'training', 'template' => 'classic_gold', 'language' => 'en', 'title' => 'Advanced Excel Workshop', 'start' => '2026-03-01', 'end' => '2026-03-05', 'venue' => 'Main Lab', 'hours' => '20', 'remarks' => 'Excellent'];
    }
}
