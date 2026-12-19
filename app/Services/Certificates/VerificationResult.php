<?php

namespace App\Services\Certificates;

use DateTimeInterface;

/**
 * What the public verification page may show. Built by the (later) controller from a certificate issue; holds only
 * minimised, non-sensitive fields: masked holder name, programme, issue date, campus, serial. Never CNIC, phone, address.
 */
final readonly class VerificationResult
{
    public const VALID = 'valid';

    public const REVOKED = 'revoked';

    public const NOT_FOUND = 'not_found';

    public function __construct(
        public string $status,
        public string $code = '',
        public ?string $holderName = null,
        public ?string $programName = null,
        public ?string $serialNo = null,
        public ?DateTimeInterface $issuedOn = null,
        public ?string $branchName = null,
        public ?string $instituteName = null,
        public ?DateTimeInterface $revokedAt = null,
        public ?string $revokedReason = null,
        public ?string $grade = null,
        /** ok = signed and intact, mismatch = stored record no longer matches its signature, unsigned = issued before signing existed */
        public string $integrity = 'unsigned',
        public ?string $fingerprint = null,
        /** @var list<string> fields the institute allows on the public page (program, issue_date, branch, serial, grade, institute) */
        public array $fields = ['program', 'issue_date', 'branch', 'serial', 'institute'],
        public ?string $downloadUrl = null,
    ) {}

    public function shows(string $field): bool
    {
        return in_array($field, $this->fields, true);
    }

    public static function notFound(string $code = ''): self
    {
        return new self(self::NOT_FOUND, $code);
    }

    /** "Muhammad Ali Raza Khan" -> "Muhammad A** R*** K***": enough for the holder to recognise, little for a stranger. */
    public static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return implode(' ', array_map(
            static fn (string $p, int $i) => $i === 0 || mb_strlen($p) <= 1 ? $p : mb_substr($p, 0, 1).str_repeat('*', min(3, mb_strlen($p) - 1)),
            $parts,
            array_keys($parts),
        ));
    }

    public function maskedHolder(): string
    {
        return $this->holderName ? self::maskName($this->holderName) : '';
    }
}
