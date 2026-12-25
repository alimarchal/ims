<?php

namespace App\Support\Lists;

use App\Enums\DistrictRegion;
use App\Enums\LookupType;
use App\Models\Lookup\BloodGroup;
use App\Models\Lookup\District;
use App\Models\Lookup\Lookup;
use App\Models\Lookup\PhoneNetwork;
use App\Models\Lookup\Qualification;
use App\Models\Lookup\StudentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The value lists of the admission and enrolment forms that an institute edits in Settings > Form lists. One definition per
 * list: its model, its label columns and what may be done with it. Nothing here is ever deleted, only switched off.
 */
final class FormLists
{
    public const COLORS = ['gray', 'blue', 'green', 'amber', 'red', 'purple', 'teal'];

    /**
     * list key => definition
     *  - en / ur: label columns (ur NULL = the list has no translation); max: length of the label columns
     *  - add / edit / toggle: allowed operations; extra: the additional column shown in the editor
     * A row with is_system (document types the program uses itself) can be renamed and moved, never switched off.
     *
     * @return array<string, array{model: class-string<Model>, type: ?LookupType, en: string, ur: ?string, max: int, add: bool, edit: bool, toggle: bool, extra: ?string}>
     */
    public static function all(): array
    {
        $lookup = fn (LookupType $t, ?string $extra = null) => self::def(Lookup::class, 'label_en', 'label_ur', 80, extra: $extra, type: $t);

        return [
            'districts' => self::def(District::class, 'name', 'name_ur', 60, extra: 'region'),
            'qualifications' => self::def(Qualification::class, 'name', 'name_ur', 80),
            'phone_networks' => self::def(PhoneNetwork::class, 'name', 'name_ur', 40),
            'admission_type' => $lookup(LookupType::AdmissionType),
            'computer_knowledge' => $lookup(LookupType::ComputerKnowledge),
            'referral_source' => $lookup(LookupType::ReferralSource),
            'document_type' => $lookup(LookupType::DocumentType, 'is_required'),
            'certification_required' => $lookup(LookupType::CertificationRequired),
            'concession_reason' => $lookup(LookupType::ConcessionReason),
            // the program logic hangs on these codes: only the wording, the colour and the order are the institute's
            'student_statuses' => self::def(StudentStatus::class, 'label_en', 'label_ur', 40, add: false, toggle: false, extra: 'color'),
            // A+ .. O-: fixed medical codes
            'blood_groups' => self::def(BloodGroup::class, 'code', null, 3, add: false, edit: false),
        ];
    }

    private static function def(string $model, string $en, ?string $ur, int $max, bool $add = true, bool $edit = true, bool $toggle = true, ?string $extra = null, ?LookupType $type = null): array
    {
        return compact('model', 'type', 'en', 'ur', 'max', 'add', 'edit', 'toggle', 'extra');
    }

    /** Rows of one list for the current institute, in form order. */
    public static function query(string $list): Builder
    {
        $def = self::all()[$list];

        return $def['model']::query()
            ->when($def['type'], fn (Builder $q, LookupType $type) => $q->where('type', $type->value))
            ->orderBy('sort')->orderBy($def['en']);
    }

    /** @return list<string> */
    public static function regions(): array
    {
        return array_column(DistrictRegion::cases(), 'value');
    }
}
