<?php

namespace App\Enums;

/** Values of lookups.type (database CHECK constraint lists the same values). */
enum LookupType: string
{
    case AdmissionType = 'admission_type';
    case ComputerKnowledge = 'computer_knowledge';
    case ReferralSource = 'referral_source';
    case ConcessionReason = 'concession_reason';
    case CertificationRequired = 'certification_required';
    case DocumentType = 'document_type';

    public function label(): string
    {
        return match ($this) {
            self::AdmissionType => __('Admission type'),
            self::ComputerKnowledge => __('Computer knowledge'),
            self::ReferralSource => __('Referral source'),
            self::ConcessionReason => __('Concession reason'),
            self::CertificationRequired => __('Certification required'),
            self::DocumentType => __('Document type'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
