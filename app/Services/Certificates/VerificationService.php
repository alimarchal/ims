<?php

namespace App\Services\Certificates;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Public certificate lookup by verification code. Resolved BEFORE any tenant is known: one indexed query on the globally unique
 * code, joined to branch and institute, reading only the legal snapshot (never the student record), so nothing but the
 * minimised fields can leak. Malformed codes run the same query with an impossible code so the work (and the answer shape)
 * does not tell an attacker whether a string "looked valid".
 */
final class VerificationService
{
    /** A value that can never be a stored code (codes are A-Z2-7); keeps timing equal for malformed input. */
    private const IMPOSSIBLE = '00000000';

    /** @return array{result: VerificationResult, name_mode: string, company_id: ?string}|null */
    public function find(string $input): ?array
    {
        $code = VerifyCode::normalize($input);

        $row = DB::table('certificate_issues as ci')
            ->join('branches as b', fn ($j) => $j->on('b.id', '=', 'ci.branch_id')->on('b.company_id', '=', 'ci.company_id'))
            ->join('companies as c', 'c.id', '=', 'ci.company_id')
            ->where('ci.verify_code', $code ?? self::IMPOSSIBLE)
            ->first(['ci.verify_code', 'ci.serial', 'ci.issued_on', 'ci.revoked_at', 'ci.snapshot', 'ci.company_id', 'ci.branch_id', 'b.name as branch_name', 'c.name as company_name']);

        if ($row === null || $code === null || ! hash_equals((string) $row->verify_code, $code)) {
            return null;
        }

        $snap = json_decode((string) $row->snapshot, true) ?: [];
        $settings = new CertificateSettings($row->company_id, $row->branch_id);
        $mode = $settings->nameDisplay();
        $integrity = ! isset($snap['hmac']) ? 'unsigned' : (SnapshotSigner::valid($snap) ? 'ok' : 'mismatch');

        return [
            'result' => new VerificationResult(
                status: $row->revoked_at === null ? VerificationResult::VALID : VerificationResult::REVOKED,
                code: $code,
                holderName: (string) ($snap['holder_name'] ?? ''),
                programName: (string) ($snap['program_name'] ?? ''),
                serialNo: $row->serial,
                issuedOn: CarbonImmutable::parse($row->issued_on),
                branchName: $row->branch_name,
                instituteName: (string) ($snap['institute_name'] ?? $row->company_name),
                revokedAt: $row->revoked_at ? CarbonImmutable::parse($row->revoked_at) : null,
                revokedReason: null, // the internal reason is for staff only
                grade: isset($snap['grade']) ? (string) $snap['grade'] : null,
                integrity: $integrity,
                fingerprint: isset($snap['hmac']) ? SnapshotSigner::short((string) $snap['hmac']) : null,
                fields: $settings->publicFields(),
                downloadUrl: ($settings->verifiedCopyEnabled() && $row->revoked_at === null && $integrity !== 'mismatch') ? route('certificates.public.pdf', $code) : null,
            ),
            'name_mode' => $mode,
            'company_id' => $row->company_id,
        ];
    }

    /** Holder name as the public sees it, following the institute's setting. */
    public static function publicName(VerificationResult $r, string $mode): ?string
    {
        return match ($mode) {
            'full' => $r->holderName,
            'hidden' => null,
            default => $r->maskedHolder(),
        };
    }
}
