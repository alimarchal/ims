<?php

namespace App\Http\Controllers\Certificates\Verification;

use App\Http\Controllers\Controller;
use App\Models\Certificate\CertificateIssue;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateSnapshot;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\VerificationResult;
use App\Services\Certificates\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;

/**
 * Public verification page `/c/{code}` (no login, any institute). Mobile friendly HTML, minimised data.
 * Anti-enumeration: a per-IP throttle on every call (route) plus a stricter throttle on MISSES here, one indexed lookup whatever the
 * input looks like, and a not-found answer that is the same for "never existed" and "malformed".
 */
class PublicVerifyController extends Controller
{
    public const MISS_LIMIT = 15;

    public const MISS_DECAY = 600;

    public function __construct(private readonly VerificationService $verification) {}

    public function show(Request $request, string $code): Response
    {
        $key = 'cert-verify-miss:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MISS_LIMIT)) {
            return $this->page(VerificationResult::notFound(''), 'masked', 429, RateLimiter::availableIn($key));
        }

        $found = $this->verification->find($code);

        if ($found === null) {
            RateLimiter::hit($key, self::MISS_DECAY);

            // never echo arbitrary input back: only a canonical-looking code is shown
            $shown = preg_match('/^[A-Za-z0-9]{1,16}$/', $code) === 1 ? strtoupper($code) : '';

            return $this->page(VerificationResult::notFound($shown), 'masked', 404);
        }

        return $this->page($found['result'], $found['name_mode'], 200);
    }

    /** "Download verified copy": only when the institute enabled it, the certificate is valid and its record is intact. */
    public function pdf(Request $request, string $code): \Symfony\Component\HttpFoundation\Response
    {
        $found = $this->verification->find($code);

        abort_if($found === null || $found['result']->status !== VerificationResult::VALID || $found['result']->downloadUrl === null, 404);

        $row = DB::table('certificate_issues')->where('verify_code', $found['result']->code)->first();
        abort_if($row === null, 404);

        $issue = new CertificateIssue;
        $issue->forceFill(['id' => $row->id, 'company_id' => $row->company_id, 'issued_on' => $row->issued_on]);
        $disk = Storage::disk('local');
        $bytes = $disk->exists(CertificateIssuer::pdfPath($issue)) ? (string) $disk->get(CertificateIssuer::pdfPath($issue)) : '';

        if ($bytes === '' || $row->pdf_sha256 === null || ! hash_equals((string) $row->pdf_sha256, hash('sha256', $bytes))) {
            // stored file missing or altered: rebuild it from the (signed) snapshot, never serve a modified file
            $snap = json_decode((string) $row->snapshot, true) ?: [];
            $key = (string) ($snap['template_key'] ?? CertificateTemplates::DEFAULT);
            $bytes = (new CertificateRenderer)->pdf(CertificateSnapshot::toData($snap), CertificateTemplates::exists($key) ? $key : CertificateTemplates::DEFAULT, (bool) $row->print_bw);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="certificate-'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) $row->serial).'.pdf"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function page(VerificationResult $result, string $mode, int $status, ?int $retryAfter = null): Response
    {
        $html = view('certificates.verify', [
            'result' => $result,
            'nameMode' => $mode,
            'appName' => config('app.name'),
            'nonce' => Vite::cspNonce(),
        ])->render();

        $headers = [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ];

        if ($retryAfter !== null) {
            $headers['Retry-After'] = (string) $retryAfter;
        }

        return response($html, $status, $headers);
    }
}
