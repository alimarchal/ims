<?php

namespace Tests\Feature\Certificates;

use App\Models\Academic\Enrollment;
use App\Models\Certificate\CertificateIssue;
use App\Models\Platform\Setting;
use App\Services\Certificates\CertificateIssuer;

class VerificationTest extends CertificatesTestCase
{
    private function issued(array $opts = []): CertificateIssue
    {
        $fx = $this->finishedEnrollment(opts: $opts);

        return $this->asTenant(fn () => app(CertificateIssuer::class)->issue(Enrollment::query()->findOrFail($fx['enrollment']), 'royal_blue', 'en', false, $this->owner));
    }

    public function test_public_page_shows_valid_with_masked_holder_and_no_pii(): void
    {
        $issue = $this->issued(['cnic' => '8210112345675', 'admission_no' => 'ADM-SECRET-1']);
        $html = $this->get('/c/'.$issue->verify_code)->assertOk()->getContent();

        $this->assertStringContainsString('VALID', $html);
        $this->assertStringContainsString('Muhammad A** R*** K***', $html);
        $this->assertStringNotContainsString('Ali Raza Khan', $html);
        foreach (['8210112345675', '82101', 'ADM-SECRET-1', 'Younas', 'Moon Creations School'] as $leak) {
            $this->assertStringNotContainsString($leak, $html, "public page must not contain [$leak]");
        }
        $this->assertStringContainsString($issue->serial, $html);
    }

    public function test_lowercase_and_spaced_code_is_accepted_and_works_for_guests_across_tenants(): void
    {
        $issue = $this->issued();
        $other = $this->institute('Other Institute', 'OTH');
        $this->actingAs($other['owner'])->get('/c/'.strtolower($issue->verify_code))->assertOk()->assertSee('VALID');
        $this->get('/c/'.$issue->verify_code)->assertOk();
    }

    public function test_revoked_certificate_shows_revoked_without_the_internal_reason(): void
    {
        $issue = $this->issued();
        $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($issue, 'Fake documents submitted', $this->owner));

        $res = $this->get('/c/'.$issue->verify_code)->assertOk();
        $res->assertSee('REVOKED');
        $this->assertStringNotContainsString('Fake documents', $res->getContent());
    }

    public function test_unknown_malformed_and_odd_codes_all_look_alike_404(): void
    {
        $this->issued();
        $bodies = [];
        foreach (['ABCDEFGH', 'abc', '00000000', 'ZZZZZZZZ99', 'not_a_code'] as $code) {
            $res = $this->get('/c/'.$code)->assertNotFound()->assertSee('NOT FOUND');
            $bodies[] = preg_replace(['/code <b>[^<]*<\/b>/', '/nonce="[^"]*"/'], ['code', 'nonce'], $res->getContent());
        }
        $this->assertCount(1, array_unique($bodies), 'the answer must not depend on how valid the code looked');
        $this->get('/c/%3Cscript%3Ealert(1)%3C/script%3E')->assertNotFound();
    }

    public function test_repeated_misses_are_rate_limited(): void
    {
        $this->issued();
        for ($i = 0; $i < 15; $i++) {
            $this->get('/c/AAAAAAA'.($i % 5 + 2))->assertNotFound();
        }
        $res = $this->get('/c/AAAAAAA3')->assertStatus(429);
        $this->assertNotEmpty($res->headers->get('Retry-After'));
    }

    public function test_per_ip_throttle_applies_to_valid_lookups_too(): void
    {
        $issue = $this->issued();
        $last = 200;
        for ($i = 0; $i < 40; $i++) {
            $last = $this->get('/c/'.$issue->verify_code)->getStatusCode();
            if ($last === 429) {
                break;
            }
        }
        $this->assertSame(429, $last);
    }

    public function test_json_api_returns_only_non_sensitive_fields_with_cors(): void
    {
        $issue = $this->issued(['cnic' => '8210112345675']);
        $res = $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertOk();
        $res->assertHeader('Access-Control-Allow-Origin', '*');
        $res->assertJson(['status' => 'valid', 'serial' => $issue->serial, 'holder' => 'Muhammad A** R*** K***', 'programme' => $issue->snapshot['program_name']]);
        $this->assertEqualsCanonicalizing(['status', 'serial', 'holder', 'programme', 'issued_on', 'campus', 'institute', 'revoked_on', 'grade', 'integrity', 'fingerprint'], array_keys($res->json()));
        $this->assertStringNotContainsString('8210112345675', $res->getContent());
        $this->assertStringNotContainsString('Younas', $res->getContent());
    }

    public function test_json_api_not_found_revoked_and_preflight(): void
    {
        $issue = $this->issued();
        $this->getJson('/api/v1/certificates/verify/ABCDEFGH')->assertNotFound()->assertExactJson(['status' => 'not_found'])->assertHeader('Access-Control-Allow-Origin', '*');
        $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($issue, 'Mistake', $this->owner));
        $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertOk()->assertJson(['status' => 'revoked'])->assertJsonPath('revoked_on', now()->toDateString());
        $this->call('OPTIONS', '/api/v1/certificates/verify/'.$issue->verify_code)->assertStatus(204)->assertHeader('Access-Control-Allow-Methods');
    }

    public function test_holder_name_display_follows_the_setting(): void
    {
        $issue = $this->issued();
        $this->asTenant(fn () => Setting::put('certificates.verify_name_display', 'hidden'));
        $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertJsonPath('holder', null);
        $this->assertStringNotContainsString('Muhammad', $this->get('/c/'.$issue->verify_code)->getContent());

        $this->asTenant(fn () => Setting::put('certificates.verify_name_display', 'full'));
        $this->getJson('/api/v1/certificates/verify/'.$issue->verify_code)->assertJsonPath('holder', 'Muhammad Ali Raza Khan');
        $this->assertStringContainsString('Muhammad Ali Raza Khan', $this->get('/c/'.$issue->verify_code)->getContent());
    }

    public function test_verification_base_url_setting_is_used_in_the_qr_link(): void
    {
        $this->asTenant(fn () => Setting::put('certificates.verification_base_url', 'https://verify.example.pk/'));
        $issue = $this->issued();
        $this->assertSame('https://verify.example.pk/c/'.$issue->verify_code, $issue->snapshot['verify_url']);
    }

    public function test_staff_verify_page_is_tenant_and_branch_scoped(): void
    {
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
    }
}
