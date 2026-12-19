<?php

namespace App\Http\Controllers\Certificates\Verification;

use App\Http\Controllers\Controller;
use App\Services\Certificates\VerificationResult;
use App\Services\Certificates\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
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
