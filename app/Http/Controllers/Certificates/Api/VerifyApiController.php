<?php

namespace App\Http\Controllers\Certificates\Api;

use App\Http\Controllers\Controller;
use App\Services\Certificates\VerificationResult;
use App\Services\Certificates\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** `GET /api/v1/certificates/verify/{code}`: public, throttled, non-sensitive fields only, CORS open (read-only). */
class VerifyApiController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function show(Request $request, string $code): JsonResponse
    {
        $key = 'cert-verify-miss:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 15)) {
            return $this->json(['status' => 'throttled', 'message' => 'Too many unsuccessful attempts. Try again later.'], 429, ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }

        $found = $this->verification->find($code);

        if ($found === null) {
            RateLimiter::hit($key, 600);

            return $this->json(['status' => VerificationResult::NOT_FOUND], 404);
        }

        /** @var VerificationResult $r */
        $r = $found['result'];

        return $this->json([
            'status' => $r->status,
            'serial' => $r->shows('serial') ? $r->serialNo : null,
            'holder' => VerificationService::publicName($r, $found['name_mode']),
            'programme' => $r->shows('program') ? $r->programName : null,
            'issued_on' => $r->shows('issue_date') ? $r->issuedOn?->toDateString() : null,
            'campus' => $r->shows('branch') ? $r->branchName : null,
            'institute' => $r->shows('institute') ? $r->instituteName : null,
            'grade' => $r->shows('grade') ? $r->grade : null,
            'revoked_on' => $r->revokedAt?->toDateString(),
            'integrity' => $r->integrity,
            'fingerprint' => $r->fingerprint,
        ], 200);
    }

    public function options(): JsonResponse
    {
        return $this->json(null, 204);
    }

    /** @param array<string, mixed>|null $data @param array<string, string> $extra */
    private function json(?array $data, int $status, array $extra = []): JsonResponse
    {
        return response()->json($data, $status, $extra + [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Accept, Content-Type',
            'Access-Control-Max-Age' => '86400',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
