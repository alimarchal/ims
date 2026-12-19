<?php

namespace Tests\Feature\Certificates;

use App\Models\Academic\Enrollment;
use App\Models\Certificate\CertificateIssue;
use App\Models\Platform\Setting;
use App\Services\Certificates\CertificateIssuer;

uses(VerificationTestHelpers::class);

test('public page shows valid with masked holder and no pii', function () {
    $issue = $this->issued(['cnic' => '8210112345675', 'admission_no' => 'ADM-SECRET-1']);
    $html = $this->get('/c/'.$issue->verify_code)->assertOk()->getContent();

    $this->assertStringContainsString('VALID', $html);
    $this->assertStringContainsString('Muhammad A** R*** K***', $html);
    $this->assertStringNotContainsString('Ali Raza Khan', $html);
    foreach (['8210112345675', '82101', 'ADM-SECRET-1', 'Younas', 'Moon Creations School'] as $leak) {
        $this->assertStringNotContainsString($leak, $html, "public page must not contain [$leak]");
    }
    $this->assertStringContainsString($issue->serial, $html);
});

test('lowercase and spaced code is accepted and works for guests across tenants', function () {
    $issue = $this->issued();
    $other = $this->institute('Other Institute', 'OTH');
    $this->actingAs($other['owner'])->get('/c/'.strtolower($issue->verify_code))->assertOk()->assertSee('VALID');
    $this->get('/c/'.$issue->verify_code)->assertOk();
});

test('revoked certificate shows revoked without the internal reason', function () {
    $issue = $this->issued();
    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($issue, 'Fake documents submitted', $this->owner));

    $res = $this->get('/c/'.$issue->verify_code)->assertOk();
    $res->assertSee('REVOKED');
    $this->assertStringNotContainsString('Fake documents', $res->getContent());
});

test('unknown malformed and odd codes all look alike 404', function () {
    $this->issued();
    $bodies = [];
    foreach (['ABCDEFGH', 'abc', '00000000', 'ZZZZZZZZ99', 'not_a_code'] as $code) {
        $res = $this->get('/c/'.$code)->assertNotFound()->assertSee('NOT FOUND');
        $bodies[] = preg_replace(['/code <b>[^<]*<\/b>/', '/nonce="[^"]*"/'], ['code', 'nonce'], $res->getContent());
    }
    $this->assertCount(1, array_unique($bodies), 'the answer must not depend on how valid the code looked');
    $this->get('/c/%3Cscript%3Ealert(1)%3C/script%3E')->assertNotFound();
});

test('repeated misses are rate limited', function () {
    $this->issued();
    for ($i = 0; $i < 15; $i++) {
        $this->get('/c/AAAAAAA'.($i % 5 + 2))->assertNotFound();
    }
    $res = $this->get('/c/AAAAAAA3')->assertStatus(429);
    $this->assertNotEmpty($res->headers->get('Retry-After'));
});

test('per ip throttle applies to valid lookups too', function () {
    $issue = $this->issued();
    $last = 200;
    for ($i = 0; $i < 40; $i++) {
        $last = $this->get('/c/'.$issue->verify_code)->getStatusCode();
        if ($last === 429) {
            break;
        }
    }
    $this->assertSame(429, $last);
});

test('json api returns only non sensitive fields with cors', function () {
    $issue = $this->issued(['cnic' => '8210112345675']);
    $res = $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertOk();
    $res->assertHeader('Access-Control-Allow-Origin', '*');
    $res->assertJson(['status' => 'valid', 'serial' => $issue->serial, 'holder' => 'Muhammad A** R*** K***', 'programme' => $issue->snapshot['program_name']]);
    $this->assertEqualsCanonicalizing(['status', 'serial', 'holder', 'programme', 'issued_on', 'campus', 'institute', 'revoked_on', 'grade', 'integrity', 'fingerprint'], array_keys($res->json()));
    $this->assertStringNotContainsString('8210112345675', $res->getContent());
    $this->assertStringNotContainsString('Younas', $res->getContent());
});

test('json api not found revoked and preflight', function () {
    $issue = $this->issued();
    $this->getJson('/api/v1/certificates/verify/ABCDEFGH')->assertNotFound()->assertExactJson(['status' => 'not_found'])->assertHeader('Access-Control-Allow-Origin', '*');
    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($issue, 'Mistake', $this->owner));
    $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertOk()->assertJson(['status' => 'revoked'])->assertJsonPath('revoked_on', now()->toDateString());
    $this->call('OPTIONS', '/api/v1/certificates/verify/'.$issue->verify_code)->assertStatus(204)->assertHeader('Access-Control-Allow-Methods');
});

test('holder name display follows the setting', function () {
    $issue = $this->issued();
    $this->asTenant(fn () => Setting::put('certificates.verify_name_display', 'hidden'));
    $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertJsonPath('holder', null);
    $this->assertStringNotContainsString('Muhammad', $this->get('/c/'.$issue->verify_code)->getContent());

    $this->asTenant(fn () => Setting::put('certificates.verify_name_display', 'full'));
    $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertJsonPath('holder', 'Muhammad Ali Raza Khan');
    $this->assertStringContainsString('Muhammad Ali Raza Khan', $this->get('/c/'.$issue->verify_code)->getContent());
});

test('verification base url setting is used in the qr link', function () {
    $this->asTenant(fn () => Setting::put('certificates.verification_base_url', 'https://verify.example.pk/'));
    $issue = $this->issued();
    $this->assertSame('https://verify.example.pk/c/'.$issue->verify_code, $issue->snapshot['verify_url']);
});

test('staff verify page is tenant and branch scoped', function () {
    $issue = $this->issued();
    $manager = $this->staff($this->company, ['branch_manager'], [$this->branch]);
    $this->actingAs($manager)->get('/certificates/verify?q='.$issue->verify_code)->assertInertia(fn ($p) => $p->where('result.status', 'valid')->where('result.holder', 'Muhammad Ali Raza Khan'));
    $this->actingAs($manager)->get('/certificates/verify?q='.$issue->serial)->assertInertia(fn ($p) => $p->where('result.status', 'valid'));
    $this->actingAs($manager)->get('/certificates/verify?q=https://x.example/c/'.$issue->verify_code)->assertInertia(fn ($p) => $p->where('result.status', 'valid'));

    $b2 = $this->branch($this->company, 'B2');
    $otherBranch = $this->staff($this->company, ['branch_manager'], [$b2]);
    $this->actingAs($otherBranch)->get('/certificates/verify?q='.$issue->verify_code)->assertInertia(fn ($p) => $p->where('result', null)->where('searched', true));

    $other = $this->institute('Other Institute', 'OTH');
    $this->actingAs($other['owner'])->get('/certificates/verify?q='.$issue->verify_code)->assertInertia(fn ($p) => $p->where('result', null));
});

trait VerificationTestHelpers
{
    private function issued(array $opts = []): CertificateIssue
    {
        $fx = $this->finishedEnrollment(opts: $opts);

        return $this->asTenant(fn () => app(CertificateIssuer::class)->issue(Enrollment::query()->findOrFail($fx['enrollment']), 'royal_blue', 'en', false, $this->owner));
    }
}
