<?php

namespace Tests\Feature\Security;

use App\Models\Student\Student;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Mass assignment, injection probes, stored XSS, CSRF, throttles, headers, cookies, uploads, signed URLs, consent, N+1. */
class HardeningTest extends SecurityTestCase
{
    private User $owner;

    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world(4);
        $this->owner = User::query()->where('email', 'owner@demo.test')->firstOrFail();
        $this->reception = $this->member('receptionist');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'first_name' => 'Ayesha', 'last_name' => 'Khan', 'gender' => 'female', 'dob' => '2004-05-06',
            'admitted_on' => now()->toDateString(),
            'district_id' => DB::table('districts')->where('company_id', $this->company->id)->value('id'),
            'contacts' => [['kind' => 'mobile', 'value' => '0300-1112223', 'is_primary' => true, 'sms_opt_in' => true, 'whatsapp_opt_in' => false, 'email_opt_in' => false]],
            'guardians' => [],
        ], $overrides);
    }

    public function test_mass_assignment_of_tenant_and_status_fields_is_ignored(): void
    {
        $other = $this->otherCompany->id;
        $res = $this->actingAs($this->reception)->postJson('/students', $this->payload([
            'company_id' => $other, 'branch_id' => $this->gd->id, 'status_id' => DB::table('student_statuses')->where('company_id', $other)->value('id'),
            'admission_no' => 'HACK-1', 'id' => '00000000-0000-0000-0000-000000000001', 'deleted_at' => now()->toDateString(), 'created_by' => 1,
        ]))->assertCreated();

        $row = DB::table('students')->where('id', $res->json('uuid'))->first();
        $this->assertNotNull($row);
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame($this->main->id, $row->branch_id, 'branch comes from the session, never from the form');
        $this->assertNotSame('HACK-1', $row->admission_no);
        $this->assertNull($row->deleted_at);
        $this->assertSame($this->company->id, DB::table('student_statuses')->where('id', $row->status_id)->value('company_id'));
    }

    public function test_filter_sort_and_search_parameters_resist_injection_and_wildcards(): void
    {
        $probes = ["' OR 1=1--", '%', '_', '%%%_', '\\', "'; DROP TABLE students;--", '<script>alert(1)</script>', str_repeat('a', 3000)];
        $bad = [];

        foreach ($this->appRoutes() as $route) {
            if ($this->method($route) !== 'GET' || $route->parameterNames() !== [] || $this->isPublic($route) || str_contains($route->uri(), 'stream')) {
                continue;
            }
            foreach ($probes as $p) {
                $query = http_build_query(['q' => $p, 'search' => $p, 'filter' => ['search' => $p, 'status' => $p, 'branch_id' => $p, 'from' => $p, $p => $p],
                    'sort' => $p, 'per_page' => $p, 'page' => $p]);
                $status = $this->actingAs($this->owner)->hit('GET', '/'.$route->uri().'?'.$query)->getStatusCode();
                if ($status >= 500) {
                    $bad[] = "GET /{$route->uri()} probe ".substr($p, 0, 20)." -> {$status}";
                }
            }
        }

        $this->assertSame([], $bad, "server errors on hostile query strings:\n".implode("\n", $bad));
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('students'));

        // wildcards are literal: '%' must not match every student
        $json = $this->actingAs($this->owner)->getJson('/search?q='.urlencode('%%'))->json();
        $items = collect($json['groups'] ?? [])->flatMap(fn ($g) => $g['items'])->all();
        $this->assertSame([], $items, 'a % search must not match everything');
    }

    public function test_stored_xss_is_escaped_in_pages_and_pdfs(): void
    {
        $payload = '<script>alert(1)</script>"><img src=x onerror=alert(2)>';
        $id = $this->actingAs($this->reception)->postJson('/students', $this->payload(['first_name' => 'Xss'.$payload, 'last_name' => 'T']))->assertCreated()->json('uuid');
        $this->actingAs($this->owner)->post("/students/{$id}/notes", ['body' => $payload]);

        $html = $this->actingAs($this->owner)->hit('GET', "/students/{$id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x', $html);

        $captured = [];
        app()->instance(PdfFactory::class, new class($captured) extends PdfFactory
        {
            public function __construct(private array &$sink) {}

            public function fromHtml(string $html, string $format = self::A4, array $config = [], ?string $title = null): string
            {
                $this->sink[] = $html;

                return '%PDF-1.4 test';
            }
        });

        $this->actingAs($this->owner)->get(URL::temporarySignedRoute('students.pdf.profile', now()->addMinute(), ['student' => $id]))->assertOk();
        $this->actingAs($this->owner)->get(URL::temporarySignedRoute('students.pdf.card', now()->addMinute(), ['student' => $id]))->assertOk();
        $this->assertNotEmpty($captured);
        foreach ($captured as $doc) {
            $this->assertStringNotContainsString('<script>alert(1)', $doc);
            $this->assertStringNotContainsString('<img src=x', $doc);
            $this->assertStringContainsString('&lt;script&gt;', $doc);
        }
    }

    public function test_csrf_is_required_on_state_changing_requests(): void
    {
        $middleware = new class(app(), app('encrypter')) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $request = Request::create('/students', 'POST', ['first_name' => 'x']);
        $request->setLaravelSession(app('session')->driver());

        $this->expectException(TokenMismatchException::class);
        $middleware->handle($request, fn () => response('passed'));
    }

    public function test_login_certificate_verify_and_search_are_throttled(): void
    {
        $max = (int) config('ims.security.login_max_attempts', 5);
        for ($i = 0; $i < $max; $i++) {
            $this->post('/login', ['email' => 'owner@demo.test', 'password' => 'wrong-'.$i]);
        }
        $this->post('/login', ['email' => 'owner@demo.test', 'password' => 'password'])->assertStatus(429);

        $last = null;
        for ($i = 0; $i < 70; $i++) {
            $last = $this->getJson('/api/v1/certificates/verify/ABCDEFGH')->getStatusCode();
        }
        $this->assertSame(429, $last, 'public verification API is rate limited');

        $last = null;
        for ($i = 0; $i < 70; $i++) {
            $last = $this->actingAs($this->owner)->getJson('/search?q=ali')->getStatusCode();
        }
        $this->assertSame(429, $last, 'global search is rate limited');
    }

    public function test_security_headers_and_session_cookie_flags(): void
    {
        config(['ims.security.csp_mode' => 'enforce']);
        $res = $this->get('/login')->assertOk();

        $csp = (string) $res->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]+'/", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringNotContainsString('http', $csp, 'no remote origin is ever allowed');
        $this->assertSame('SAMEORIGIN', $res->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $res->headers->get('Referrer-Policy'));
        $this->assertFalse($res->headers->has('X-Powered-By'));
        $this->assertFalse($res->headers->has('Server'));

        $this->assertTrue(config('session.http_only'));
        $this->assertContains(config('session.same_site'), ['lax', 'strict']);
        $this->assertNotSame('none', config('session.same_site'));

        // error pages (404 for refused cross-branch URLs) must be styled under the enforced CSP: their <style> carries the nonce
        $missing = $this->get('/no-such-page-'.uniqid())->assertNotFound();
        preg_match("/style-src 'self' 'nonce-([^']+)'/", (string) $missing->headers->get('Content-Security-Policy'), $m);
        $this->assertNotEmpty($m[1] ?? null, 'error responses carry the CSP');
        $this->assertStringContainsString('<style nonce="'.$m[1].'">', $missing->getContent());
        $this->assertStringNotContainsString('<style>', $missing->getContent());
    }

    public function test_document_uploads_are_validated_private_and_not_traversable(): void
    {
        $student = $this->params['student'];
        $url = "/students/{$student}/documents";

        // a PHP script dressed as a JPEG (content sniffing, not the extension)
        // (a real temp file: the testing fakes report the mime of the extension, real uploads are sniffed with fileinfo)
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, "<?php system(\$_GET['c']); ?>");
        $fake = new UploadedFile($tmp, 'photo.jpg', 'image/jpeg', null, true);
        $this->actingAs($this->owner)->post($url, ['kind' => 'photo', 'file' => $fake])->assertSessionHasErrors('file');

        $this->actingAs($this->owner)->post($url, ['kind' => 'other', 'file' => UploadedFile::fake()->create('shell.php', 2, 'application/x-php')])->assertSessionHasErrors('file');
        $this->actingAs($this->owner)->post($url, ['kind' => 'other', 'file' => UploadedFile::fake()->image('big.jpg')->size(20 * 1024)])->assertSessionHasErrors('file');

        $before = DB::table('student_documents')->count();
        $this->actingAs($this->owner)->post($url, ['kind' => 'other', 'file' => UploadedFile::fake()->image('../../../../public/evil.jpg', 200, 200)])->assertSessionHasNoErrors();
        $doc = DB::table('student_documents')->orderByDesc('created_at')->first();
        $this->assertSame($before + 1, DB::table('student_documents')->count());
        $this->assertStringNotContainsString('..', $doc->path);
        $this->assertStringNotContainsString('evil', $doc->path, 'stored under a generated name');
        $this->assertNotSame('public', $doc->disk);
        $this->assertFileDoesNotExist(public_path('evil.jpg'));
        $this->assertFalse(Storage::disk('public')->exists($doc->path));

        // documents are never reachable through a public URL: no /storage/{path} route serves the private disk
        $this->get('/storage/'.$doc->path)->assertNotFound();
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
    }

    public function test_signed_pdf_urls_expire_and_cannot_be_tampered_with(): void
    {
        $student = $this->params['student'];
        $other = DB::table('students')->where('company_id', $this->company->id)->where('id', '!=', $student)->where('branch_id', $this->main->id)->value('id');

        $expired = URL::temporarySignedRoute('students.pdf.profile', now()->subMinute(), ['student' => $student]);
        $this->actingAs($this->owner)->get($expired)->assertForbidden();

        $valid = URL::temporarySignedRoute('students.pdf.profile', now()->addMinutes(5), ['student' => $student]);
        $this->actingAs($this->owner)->get(str_replace($student, (string) $other, $valid))->assertForbidden();

        // a valid link does not bypass the login nor another branch's lock
        $this->forgetAuth();
        $this->get($valid)->assertRedirect('/login');
        $this->actingAs($this->member('receptionist', $this->gd))->get($valid)->assertNotFound();

        // public share links (WhatsApp/e-mail "Send" of a receipt): the signature is the only key; no listing, no guessing
        $payment = $this->params['payment'];
        $this->forgetAuth();
        $share = URL::temporarySignedRoute('documents.download', now()->addDays(7), ['type' => 'receipt', 'id' => $payment]);
        $this->get($share)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('documents.download', ['type' => 'receipt', 'id' => $payment]))->assertForbidden();
        $this->get(str_replace('receipt', 'invoice', $share))->assertForbidden();
        $this->get(URL::temporarySignedRoute('documents.download', now()->subMinute(), ['type' => 'receipt', 'id' => $payment]))->assertForbidden();
        $this->get(URL::temporarySignedRoute('documents.download', now()->addDay(), ['type' => 'receipt', 'id' => (string) Str::uuid()]))->assertNotFound();
    }

    public function test_messages_respect_contact_consent(): void
    {
        $id = $this->actingAs($this->reception)->postJson('/students', $this->payload([
            'contacts' => [
                ['kind' => 'mobile', 'value' => '0300-4445556', 'is_primary' => true, 'sms_opt_in' => false, 'whatsapp_opt_in' => false, 'email_opt_in' => false],
                ['kind' => 'email', 'value' => 'no-mail@example.test', 'email_opt_in' => false],
            ],
        ]))->assertCreated()->json('uuid');

        DB::table('message_outbox')->delete();
        $student = app(CurrentTenant::class)->runAs($this->company->id, $this->main->id, fn () => Student::query()->findOrFail($id));
        app(CurrentTenant::class)->runAs($this->company->id, $this->main->id,
            fn () => app(Messenger::class)->queue('fee_due', $student, ['amount' => '100'], ['sms', 'whatsapp', 'email']));

        $this->assertSame(0, DB::table('message_outbox')->whereIn('status', ['queued', 'sent'])->whereIn('channel', ['sms', 'whatsapp', 'email'])->count(),
            'no channel without the matching opt-in');
    }

    public function test_lazy_loading_is_prevented_and_main_lists_have_no_n_plus_one(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());

        foreach (['/students', '/invoices', '/payments', '/messages', '/certificates', '/accounting/vouchers', '/admin/users'] as $url) {
            if (! app('router')->getRoutes()->match(Request::create($url))) {
                continue;
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $status = $this->actingAs($this->owner)->hit('GET', $url)->getStatusCode();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertLessThan(500, $status, $url);
            $this->assertLessThan(60, $queries, "{$url} ran {$queries} queries (N+1?)");
        }
    }
}
