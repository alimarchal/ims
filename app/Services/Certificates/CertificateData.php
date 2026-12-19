<?php

namespace App\Services\Certificates;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Everything a certificate shows, as a plain immutable value object (no database, no tenancy).
 * The issuing code builds this from the legal snapshot stored with the certificate issue.
 *
 * @phpstan-type Course array{name: string, hours?: string|int|float|null, grade?: string|null}
 * @phpstan-type Signer array{name: string, title?: string|null, image?: string|null}
 */
final readonly class CertificateData
{
    public const LOCALES = ['en', 'ur', 'bilingual'];

    /**
     * @param  list<Course>  $courses
     * @param  list<string>  $phones
     * @param  list<Signer>  $signers
     */
    public function __construct(
        public string $holderName,
        public string $serialNo,
        public string $verifyCode,
        public string $verifyUrl,
        public string $instituteName,
        public string $programName,
        public ?string $fatherName = null,
        public ?string $admissionNo = null,
        public ?string $cnicMasked = null,
        public array $courses = [],
        public ?string $duration = null,
        public ?DateTimeInterface $startDate = null,
        public ?DateTimeInterface $endDate = null,
        public ?DateTimeInterface $issueDate = null,
        public ?string $grade = null,
        public ?string $percentage = null,
        public ?string $branchName = null,
        public ?string $address = null,
        public array $phones = [],
        public ?string $logoPath = null,
        public array $signers = [],
        public ?string $registrationText = null,
        public ?string $photoPath = null,
        public string $locale = 'en',
        public ?string $holderNameUr = null,
        public ?string $fatherNameUr = null,
        public ?string $programNameUr = null,
        public ?string $instituteNameUr = null,
        public ?string $titleOverride = null,
        /** @var list<array{key?: string, label: string, label_ur?: string|null, value: string}> settings-driven extra fields, frozen at issue */
        public array $extras = [],
        /** @var array<string, mixed> print options frozen at issue (photo, qr, verify line, watermark, security border, result mode, hmac ...) */
        public array $opts = [],
        /** @var list<array{name: string, hours?: string|null, obtained?: string|null, max?: string|null, percent?: string|null, grade?: string|null, result?: string|null}> per-course result rows */
        public array $results = [],
        public ?string $sealPath = null,
    ) {
        if (! in_array($locale, self::LOCALES, true)) {
            throw new InvalidArgumentException("Unknown certificate locale [{$locale}].");
        }
    }

    /** @param array<string, mixed> $a snake_case keys (e.g. a decoded legal snapshot) */
    public static function fromArray(array $a): self
    {
        $date = static function (mixed $v): ?DateTimeInterface {
            if ($v === null || $v === '') {
                return null;
            }

            return $v instanceof DateTimeInterface ? $v : new DateTimeImmutable((string) $v);
        };

        return new self(
            holderName: (string) ($a['holder_name'] ?? ''),
            serialNo: (string) ($a['serial_no'] ?? ''),
            verifyCode: (string) ($a['verify_code'] ?? ''),
            verifyUrl: (string) ($a['verify_url'] ?? ''),
            instituteName: (string) ($a['institute_name'] ?? ''),
            programName: (string) ($a['program_name'] ?? ''),
            fatherName: $a['father_name'] ?? null,
            admissionNo: $a['admission_no'] ?? null,
            cnicMasked: $a['cnic_masked'] ?? null,
            courses: array_values((array) ($a['courses'] ?? [])),
            duration: $a['duration'] ?? null,
            startDate: $date($a['start_date'] ?? null),
            endDate: $date($a['end_date'] ?? null),
            issueDate: $date($a['issue_date'] ?? null),
            grade: $a['grade'] ?? null,
            percentage: isset($a['percentage']) ? (string) $a['percentage'] : null,
            branchName: $a['branch_name'] ?? null,
            address: $a['address'] ?? null,
            phones: array_values((array) ($a['phones'] ?? [])),
            logoPath: $a['logo_path'] ?? null,
            signers: array_values((array) ($a['signers'] ?? [])),
            registrationText: $a['registration_text'] ?? null,
            photoPath: $a['photo_path'] ?? null,
            locale: (string) ($a['locale'] ?? 'en'),
            holderNameUr: $a['holder_name_ur'] ?? null,
            fatherNameUr: $a['father_name_ur'] ?? null,
            programNameUr: $a['program_name_ur'] ?? null,
            instituteNameUr: $a['institute_name_ur'] ?? null,
            titleOverride: $a['title_override'] ?? null,
            extras: array_values((array) ($a['extras'] ?? [])),
            opts: (array) ($a['opts'] ?? []),
            results: array_values((array) ($a['results'] ?? [])),
            sealPath: $a['seal_path'] ?? null,
        );
    }

    /** Print option with a default (opts are frozen into the snapshot, so a reprint repeats them). */
    public function opt(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->opts) && $this->opts[$key] !== null ? $this->opts[$key] : $default;
    }

    public function with(string $property, mixed $value): self
    {
        $args = get_object_vars($this);
        $args[$property] = $value;

        return new self(...$args);
    }

    /**
     * Short tamper-evident fingerprint of the legally relevant fields. Printed in the microtext line; the verification
     * service can recompute it from the stored snapshot and compare.
     */
    public function fingerprint(): string
    {
        $canon = implode('|', [
            $this->serialNo, $this->verifyCode, $this->holderName, $this->programName,
            $this->issueDate?->format('Y-m-d'), $this->grade, $this->percentage,
        ]);

        return strtoupper(substr(hash('sha256', $canon), 0, 16));
    }

    /** Realistic sample used by the preview command, thumbnails and tests. */
    public static function sample(string $locale = 'en'): self
    {
        return new self(
            holderName: 'Muhammad Ali Raza Khan',
            serialNo: 'MCSIT-26-000123',
            verifyCode: 'AB12CD34',
            verifyUrl: 'https://ims.example.pk/c/AB12CD34',
            instituteName: 'Marchal Computer Science & IT Institute',
            programName: 'Diploma in Information Technology',
            fatherName: 'Muhammad Younas Khan',
            admissionNo: 'ADM-26-00457',
            cnicMasked: '82101-*******-5',
            courses: [
                ['name' => 'Computer Fundamentals', 'hours' => 26, 'grade' => 'A'],
                ['name' => 'MS Office Professional', 'hours' => 52, 'grade' => 'A'],
                ['name' => 'Internet & Email', 'hours' => 13, 'grade' => 'A+'],
                ['name' => 'Graphic Designing', 'hours' => 52, 'grade' => 'B+'],
                ['name' => 'Web Development (HTML/CSS/JS)', 'hours' => 78, 'grade' => 'A'],
                ['name' => 'Urdu & English Typing', 'hours' => 26, 'grade' => 'A+'],
            ],
            duration: '6 Months',
            startDate: new DateTimeImmutable('2026-01-05'),
            endDate: new DateTimeImmutable('2026-06-30'),
            issueDate: new DateTimeImmutable('2026-07-10'),
            grade: 'A',
            percentage: '86.5%',
            branchName: 'Muzaffarabad Campus',
            address: 'Plot 12, Upper Chatter, Muzaffarabad, AJK',
            phones: ['05822-441122', '0300-1234567'],
            signers: [
                ['name' => 'Engr. Sajid Mehmood', 'title' => 'Director'],
                ['name' => 'Ms. Nadia Aslam', 'title' => 'Controller of Examinations'],
            ],
            registrationText: 'Registered with TEVTA AJK, Reg. No. 1234/AJK',
            locale: $locale,
            holderNameUr: 'محمد علی رضا خان',
            fatherNameUr: 'محمد یونس خان',
            programNameUr: 'ڈپلومہ ان انفارمیشن ٹیکنالوجی',
            instituteNameUr: 'مارچل انسٹی ٹیوٹ آف کمپیوٹر سائنس اینڈ آئی ٹی',
        );
    }
}
