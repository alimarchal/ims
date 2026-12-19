<?php

namespace App\Http\Controllers\Certificates;

use App\Models\Certificate\CertificateIssue;
use App\Services\Certificates\VerifyCode;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Staff "Verify certificate" page: type or scan a code, a serial or the printed link. Tenant scoped (own institute/branch). */
class VerifyController extends CertificatesController
{
    public function show(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $result = null;

        if ($q !== '') {
            $result = $this->lookup($q);
        }

        return Inertia::render('Certificates/Verify/Staff', ['q' => $q, 'result' => $result, 'searched' => $q !== '']);
    }

    /** @return array<string, mixed>|null */
    private function lookup(string $input): ?array
    {
        // a scanned QR gives "https://host/c/CODE": take the last path segment
        if (preg_match('~/c/([A-Za-z0-9]+)/?(?:[?#].*)?$~', $input, $m)) {
            $input = $m[1];
        }

        $code = VerifyCode::normalize($input);
        $serial = strtoupper(trim($input));

        $issue = CertificateIssue::query()
            ->where(fn ($w) => $w->when($code, fn ($q) => $q->where('verify_code', $code))->orWhere('serial', $serial))
            ->with(['issuer:id,name', 'revoker:id,name', 'branch:id,name,code'])
            ->first();

        if ($issue === null) {
            return null;
        }

        $s = $issue->snapshot;

        return [
            'status' => $issue->revoked_at === null ? 'valid' : 'revoked',
            'serial' => $issue->serial,
            'code' => $issue->verify_code,
            'holder' => $s['holder_name'] ?? '',
            'father' => $s['father_name'] ?? null,
            'admission_no' => $s['admission_no'] ?? null,
            'program' => $s['program_name'] ?? '',
            'grade' => $issue->grade,
            'percentage' => $s['percentage'] ?? null,
            'issued_on' => $issue->issued_on->toDateString(),
            'branch' => $issue->branch?->name,
            'issued_by' => $issue->issuer?->name,
            'revoked_at' => $issue->revoked_at?->toIso8601String(),
            'revoke_reason' => $issue->revoke_reason,
            'revoked_by' => $issue->revoker?->name,
            'verify_url' => $s['verify_url'] ?? null,
        ];
    }
}
