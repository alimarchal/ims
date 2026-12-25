<?php

namespace Tests\Feature\Certificates;

use App\Http\Controllers\Certificates\SettingsController;
use App\Models\Academic\Enrollment;
use App\Models\Certificate\CertificateIssue;
use App\Models\Platform\Setting;
use App\Services\Certificates\AssetPrep;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateSnapshot;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\SnapshotSigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionMethod;

uses(PrintOptionsTestHelpers::class);

/** Extra fields, student photo, verification options, signed fingerprint, serial format. */
test('extra fields are snapshotted ordered and stay after settings change', function () {
    $this->setting('certificates.extra_fields', [
        ['key' => 'a', 'source' => 'roll_no', 'label_en' => 'Roll No.', 'label_ur' => 'رول نمبر', 'show' => true, 'templates' => []],
        ['key' => 'b', 'source' => 'custom', 'label_en' => 'Note', 'label_ur' => '', 'text' => 'Top of the batch', 'show' => true, 'templates' => []],
        ['key' => 'c', 'source' => 'dob', 'label_en' => 'DOB', 'show' => false, 'templates' => []],
        ['key' => 'd', 'source' => 'session', 'show' => true, 'templates' => ['royal_blue']],
    ]);
    $fx = $this->finishedEnrollment(opts: ['admission_no' => 'ADM-77']);
    $issue = $this->issue($fx);

    $labels = array_column($issue->snapshot['extras'], 'label');
    $this->assertSame(['Roll No.', 'Note'], $labels, 'hidden and out-of-scope fields are not printed; order is kept');
    $this->assertSame('ADM-77', $issue->snapshot['extras'][0]['value']);

    // the institute changes its mind: the issued certificate must reprint identically
    $this->setting('certificates.extra_fields', []);
    $this->asTenant(fn () => Storage::disk('local')->delete(CertificateIssuer::pdfPath($issue)));
    $pdf = $this->asTenant(fn () => app(CertificateIssuer::class)->pdf($issue->fresh()));
    $this->assertStringStartsWith('%PDF', $pdf);
    $html = (new CertificateRenderer)->html(CertificateSnapshot::toData($issue->snapshot), 'classic_gold');
    $this->assertStringContainsString('Top of the batch', $html);
    $this->assertStringContainsString('Roll No.', $html);
});

test('photo option global program and issue time', function () {
    $fx = $this->finishedEnrollment();
    $this->givePhoto($fx['student']);

    $off = $this->issue($fx);
    $this->assertFalse($off->snapshot['opts']['photo']);
    $this->assertNull($off->snapshot['photo_path']);
    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($off, 'reissue test', $this->owner));

    $this->setting('certificates.photo_default', true);
    $on = $this->issue($fx);
    $this->assertTrue($on->snapshot['opts']['photo']);
    $this->assertStringStartsWith('local:certificates/'.$this->company->id.'/photos/', $on->snapshot['photo_path']);
    $this->assertFileExists(CertificateSnapshot::toData($on->snapshot)->photoPath);
    $html = (new CertificateRenderer)->html(CertificateSnapshot::toData($on->snapshot), 'royal_blue');
    $this->assertStringContainsString('data:image/jpeg;base64', $html);
    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($on, 'next', $this->owner));

    // programme says off, issue time says on again
    $this->setting('certificates.program_photo.'.$fx['program'], 'off');
    $viaProgram = $this->issue($fx);
    $this->assertFalse($viaProgram->snapshot['opts']['photo']);
    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($viaProgram, 'again', $this->owner));
    $forced = $this->issue($fx, 'classic_gold', ['photo' => true]);
    $this->assertTrue($forced->snapshot['opts']['photo']);
});

test('photo off draws no frame or placeholder', function () {
    $d = CertificateData::sample()->with('photoPath', AssetPrep::samplePhoto());
    $r = new CertificateRenderer;
    $withOpt = fn (bool $on) => $r->html($d->with('opts', ['photo' => $on, 'security' => false]), 'classic_gold');
    $this->assertStringNotContainsString('image/jpeg', $withOpt(false));
    $this->assertStringContainsString('image/jpeg', $withOpt(true));
});

test('circle photo is a transparent png and bw is grey', function () {
    $uri = AssetPrep::photo(AssetPrep::samplePhoto(), 1.0, 'circle', true, 300);
    $this->assertStringStartsWith('data:image/png;base64,', $uri);
    $im = imagecreatefromstring(base64_decode(substr($uri, strlen('data:image/png;base64,'))));
    $this->assertSame(127, (imagecolorat($im, 0, 0) >> 24) & 0x7F, 'corner outside the circle is transparent');
    $c = imagecolorat($im, 150, 150);
    $this->assertSame(($c >> 16) & 255, $c & 255, 'black and white mode converts the photo to grey');
});

test('signed fingerprint is stored printed and detects tampering', function () {
    $issue = $this->issue($this->finishedEnrollment());
    $snap = $issue->snapshot;
    $this->assertTrue(SnapshotSigner::valid($snap));
    $short = SnapshotSigner::short($snap['hmac']);
    $this->assertMatchesRegularExpression('/^[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}$/', $short);
    $this->assertSame($short, $snap['opts']['hmac']);

    $this->get('/c/'.$issue->verify_code)->assertOk()->assertSee($short)->assertDontSee('does not match its security signature');

    // records written behind the application's back (a stored one cannot be edited: certificate_issues_guard_trg)
    $write = function (string $code, array $changes) use ($issue, $snap): string {
        DB::table('certificate_issues')->insert(['id' => (string) Str::uuid7(), 'serial' => $code, 'verify_code' => $code, 'kind' => 'character', 'enrollment_id' => null,
            'snapshot' => json_encode($changes + $snap)] + (array) DB::table('certificate_issues')->where('id', $issue->id)->first());

        return $code;
    };
    $this->get('/c/'.$write('CAPYCAPY', []))->assertOk()->assertDontSee('does not match its security signature');
    $forged = $write('FAKEFAKE', ['holder_name' => 'Somebody Else']);

    $this->get('/c/'.$forged)->assertOk()->assertSee('does not match its security signature');
    $this->getJson('/api/v1/certificates/verify/'.$forged)->assertOk()->assertJson(['integrity' => 'mismatch']);
});

test('hash changes when any printed value changes', function () {
    $snap = $this->issue($this->finishedEnrollment())->snapshot;
    foreach (['holder_name' => 'X', 'grade' => 'F', 'issue_date' => '2020-01-01'] as $k => $v) {
        $this->assertNotSame($snap['hmac'], SnapshotSigner::sign([$k => $v] + $snap), "changing $k must change the signature");
    }
    $snap['extras'][] = ['key' => 'x', 'label' => 'L', 'label_ur' => '', 'value' => 'V'];
    $this->assertFalse(SnapshotSigner::valid($snap));
});

test('public page shows only the configured fields and verified copy is opt in', function () {
    $issue = $this->issue($this->finishedEnrollment());
    $page = fn () => $this->get('/c/'.$issue->verify_code)->assertOk()->getContent();

    $html = $page();
    $this->assertStringContainsString('Programme', $html);
    $this->assertStringNotContainsString('Download verified copy', $html);
    $this->get('/c/'.$issue->verify_code.'/pdf')->assertNotFound();

    $this->setting('certificates.verify_fields', ['serial']);
    $html = $page();
    $this->assertStringNotContainsString('<dt>Programme</dt>', $html);
    $this->assertStringContainsString($issue->serial, $html);
    $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertJson(['programme' => null, 'serial' => $issue->serial]);

    $this->setting('certificates.verified_copy', true);
    $this->assertStringContainsString('Download verified copy', $page());
    $res = $this->get('/c/'.$issue->verify_code.'/pdf')->assertOk();
    $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
    $this->assertStringStartsWith('%PDF', $res->getContent());

    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($issue, 'wrong data', $this->owner));
    $this->get('/c/'.$issue->verify_code.'/pdf')->assertNotFound();
});

test('serial format and qr and verify line options reach the pdf', function () {
    $this->setting('certificates.serial_format', 'TRN/{yyyy}/{n}');
    $this->setting('certificates.serial_padding', 4);
    $this->setting('certificates.qr_on', false);
    $this->setting('certificates.verify_line', true);
    $issue = $this->issue($this->finishedEnrollment());

    $this->assertMatchesRegularExpression('#^TRN/\d{4}/0001$#', $issue->serial);
    $this->assertFalse($issue->snapshot['opts']['qr']);
    $html = (new CertificateRenderer)->html(CertificateSnapshot::toData($issue->snapshot), 'classic_gold');
    $this->assertStringContainsString('Verify at', $html);
    $this->assertStringContainsString(SnapshotSigner::short($issue->snapshot['hmac']), $html);
    $this->assertStringNotContainsString('width:24mm; height:24mm', $html, 'QR image is not drawn when switched off');
});

test('result mode none hides grade and table lists courses', function () {
    $this->setting('certificates.result_mode', 'none');
    $none = $this->issue($this->finishedEnrollment());
    $html = (new CertificateRenderer)->html(CertificateSnapshot::toData($none->snapshot), 'classic_gold');
    $this->assertStringNotContainsString('Percentage', $html);

    $this->setting('certificates.result_mode', 'table');
    $table = $this->issue($this->finishedEnrollment());
    $this->assertNotEmpty($table->snapshot['results']);
    $html = (new CertificateRenderer)->html(CertificateSnapshot::toData($table->snapshot), 'classic_gold');
    $this->assertStringContainsString('Marks', $html);
});

test('a signer name has its own cell and a masked cnic stays left to right in a bilingual certificate', function () {
    $this->setting('certificates.signers', [['name' => 'Director Name', 'title' => 'Director', 'image' => null]]);
    $data = CertificateSnapshot::toData($this->issue($this->finishedEnrollment())->snapshot);
    $html = (new CertificateRenderer)->html($data, 'classic_gold');
    // mPDF broke a name that shared a cell, or a nested table, with the signature picture
    $this->assertMatchesRegularExpression('#</tr><tr><td[^>]*></td><td[^>]*><div[^>]*>Director Name</div>#', $html);

    $both = CertificateSnapshot::toData(['locale' => 'bilingual'] + $this->issue($this->finishedEnrollment(opts: ['cnic' => '8291412345676']))->snapshot);
    $this->assertStringContainsString('<span dir="ltr">82914-*******-6</span>', (new CertificateRenderer)->html($both, 'classic_gold'));
});

test('settings preview prints the own institute and the unsaved signers', function () {
    $this->setting('certificates.signers', [['name' => 'Old Name', 'title' => 'Director', 'image' => null]]);
    $own = $this->asTenant(fn () => (new ReflectionMethod(SettingsController::class, 'ownInstitute'))->invoke(app(SettingsController::class),
        ['signers' => [['name' => 'New Name', 'title' => 'Principal'], ['name' => '', 'title' => 'x']], 'registration_text' => 'Reg. 55']));
    $this->assertSame('Moon Creations', $own['instituteName']);
    $this->assertSame([['image' => null, 'name' => 'New Name', 'title' => 'Principal']], $own['signers']);
    $this->assertSame('Reg. 55', $own['registrationText']);

    $body = ['template' => CertificateTemplates::keys()[0], 'language' => 'en', 'photo_default' => true, 'photo_shape' => 'rect', 'photo_scale' => 1, 'qr_on' => true, 'verify_line' => true,
        'security_border' => true, 'watermark' => null, 'result_mode' => 'grade', 'extra_fields' => [], 'registration_text' => null, 'signers' => [['name' => 'New Name', 'title' => '']]];
    $this->actingAs($this->teacher())->postJson('/certificates/settings/preview', $body)->assertForbidden();
    $status = $this->actingAs($this->owner)->postJson('/certificates/settings/preview', $body)->status();
    $this->assertContains($status, [200, 501], 'a picture, or 501 where the server has no PDF converter');
});

trait PrintOptionsTestHelpers
{
    private function issue(array $fx, string $tpl = 'classic_gold', array $overrides = []): CertificateIssue
    {
        return $this->asTenant(fn () => app(CertificateIssuer::class)->issue(Enrollment::query()->findOrFail($fx['enrollment']), $tpl, 'en', false, $this->owner, null, null, $overrides));
    }

    private function setting(string $key, mixed $value): void
    {
        $this->asTenant(fn () => Setting::put($key, $value, 'certificates'));
    }

    private function givePhoto(string $studentId): void
    {
        $im = imagecreatetruecolor(400, 500);
        imagefill($im, 0, 0, imagecolorallocate($im, 120, 150, 190));
        ob_start();
        imagejpeg($im);
        $bytes = (string) ob_get_clean();
        $path = 'students/'.$this->company->id.'/'.$studentId.'/photo-test.jpg';
        Storage::disk('local')->put($path, $bytes);
        DB::table('student_documents')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $studentId, 'kind' => 'photo', 'disk' => 'local',
            'path' => $path, 'mime' => 'image/jpeg', 'size_bytes' => strlen($bytes), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
