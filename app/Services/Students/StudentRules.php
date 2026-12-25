<?php

namespace App\Services\Students;

use App\Enums\ContactKind;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Models\Student\Student;
use App\Rules\Cnic;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Validation rules shared by the admission wizard and the edit screens (whitelisted fields only).
 * Formats: CNIC / B-Form 12345-1234567-1 (dashes optional, sanity-checked by App\Rules\Cnic, stored as 13 digits); Pakistani mobile 03xx-xxxxxxx (also +92 / 92 forms,
 * stored as E.164 +923xxxxxxxxx); landline +92 + 9-10 digits; e-mail RFC, stored lower-case.
 */
final class StudentRules
{
    public const CNIC_REGEX = '/^\d{5}-?\d{7}-?\d$/';

    public static function companyId(): string
    {
        return (string) app(CurrentTenant::class)->companyId();
    }

    private static function exists(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('company_id', self::companyId());
    }

    /** An active value of a form list; $current (what the record already has) stays valid after it was switched off. */
    private static function offered(string $table, ?string $current, ?string $type = null): Exists
    {
        $rule = self::exists($table)->where(fn ($q) => $q->where('is_active', true)->when($current, fn ($w) => $w->orWhere('id', $current)));

        return $type === null ? $rule : $rule->where('type', $type);
    }

    /** Code of an active document type of the institute (Settings > Form lists). */
    public static function documentType(): Exists
    {
        return Rule::exists('lookups', 'code')->where('company_id', self::companyId())->where('type', 'document_type')->where('is_active', true);
    }

    /** Person + legacy fields (students table). $current = the student being edited. */
    public static function person(string $prefix = '', ?Student $current = null): array
    {
        $value = fn (string $table, string $column, ?string $type = null) => self::offered($table, $current?->getAttribute($column), $type);

        return [
            $prefix.'first_name' => ['required', 'string', 'max:60', 'regex:/\S/'],
            $prefix.'last_name' => ['nullable', 'string', 'max:60'],
            $prefix.'gender' => ['required', Rule::in(Gender::values())],
            $prefix.'dob' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:today'],
            $prefix.'cnic' => ['nullable', 'string', 'max:15', Cnic::bForm()],
            $prefix.'qualification_id' => ['nullable', 'uuid', $value('qualifications', 'qualification_id')],
            $prefix.'district_id' => ['nullable', 'uuid', $value('districts', 'district_id')],
            $prefix.'address' => ['nullable', 'string', 'max:255'],
            $prefix.'blood_group_id' => ['nullable', 'uuid', $value('blood_groups', 'blood_group_id')],
            $prefix.'admitted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addDays(31)->toDateString()],
            $prefix.'referral_source_id' => ['nullable', 'uuid', $value('lookups', 'referral_source_id', 'referral_source')],
            $prefix.'admission_type_id' => ['nullable', 'uuid', $value('lookups', 'admission_type_id', 'admission_type')],
            $prefix.'computer_knowledge_id' => ['nullable', 'uuid', $value('lookups', 'computer_knowledge_id', 'computer_knowledge')],
            $prefix.'certification_required_id' => ['nullable', 'uuid', $value('lookups', 'certification_required_id', 'certification_required')],
            $prefix.'applied_program_ids' => ['sometimes', 'array', 'max:200'],
            $prefix.'applied_program_ids.*' => ['uuid', 'distinct', self::exists('programs')],
        ];
    }

    /** A list of contact points (`contacts.*`) for a student or a guardian. */
    public static function contacts(string $key = 'contacts', int $max = 12, bool $required = false): array
    {
        return [
            $key => [$required ? 'required' : 'nullable', 'array', 'max:'.$max],
            $key.'.*.kind' => ['required', Rule::in(ContactKind::values())],
            $key.'.*.value' => ['required', 'string', 'max:120', new ContactValueRule],
            $key.'.*.phone_network_id' => ['nullable', 'uuid', self::exists('phone_networks')],
            $key.'.*.label' => ['nullable', 'string', 'max:30'],
            $key.'.*.is_primary' => ['sometimes', 'boolean'],
            $key.'.*.sms_opt_in' => ['sometimes', 'boolean'],
            $key.'.*.whatsapp_opt_in' => ['sometimes', 'boolean'],
            $key.'.*.email_opt_in' => ['sometimes', 'boolean'],
            $key.'.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    public static function guardians(string $key = 'guardians'): array
    {
        return [
            $key => ['nullable', 'array', 'max:4'],
            $key.'.*.guardian_id' => ['nullable', 'uuid', self::exists('guardians')],
            $key.'.*.name' => ['required', 'string', 'max:120', 'regex:/\S/'],
            $key.'.*.cnic' => ['nullable', 'string', 'max:15', new Cnic],
            $key.'.*.occupation' => ['nullable', 'string', 'max:80'],
            $key.'.*.relationship' => ['required', Rule::in(GuardianRelationship::values())],
            $key.'.*.is_primary' => ['sometimes', 'boolean'],
            $key.'.*.is_emergency' => ['sometimes', 'boolean'],
            ...self::contacts($key.'.*.contacts', 4),
        ];
    }
}
