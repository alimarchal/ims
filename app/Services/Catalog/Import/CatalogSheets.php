<?php

namespace App\Services\Catalog\Import;

use App\Enums\CourseCategory;
use App\Enums\ProgramKind;
use App\Enums\RoomKind;

/** The four sheets of the catalogue workbook: their keys, column headers and allowed values (one place for template, export and import). */
final class CatalogSheets
{
    public const COURSES = 'courses';

    public const PROGRAMS = 'programs';

    public const PROGRAM_COURSES = 'program_courses';

    public const FEE_RATES = 'fee_rates';

    /** Import order: later sheets refer to codes of earlier ones. */
    public const ORDER = [self::COURSES, self::PROGRAMS, self::PROGRAM_COURSES, self::FEE_RATES];

    public const TITLES = [
        self::COURSES => 'Courses',
        self::PROGRAMS => 'Programs',
        self::PROGRAM_COURSES => 'Program courses',
        self::FEE_RATES => 'Fee rates',
    ];

    /** @return array<string, list<string>> */
    public static function headers(): array
    {
        return [
            self::COURSES => ['code', 'name', 'name_ur', 'credit_hours', 'category', 'duration_value', 'duration_unit', 'hours_per_day', 'room_kind', 'nvqf_level', 'software_version', 'is_active'],
            self::PROGRAMS => ['code', 'name', 'name_ur', 'kind', 'duration_months', 'category', 'billing_mode', 'nvqf_level', 'note', 'is_active'],
            self::PROGRAM_COURSES => ['program_code', 'course_code', 'sequence'],
            self::FEE_RATES => ['fee_type', 'course_code', 'program_code', 'pace_code', 'branch_code', 'amount', 'effective_from', 'effective_to', 'reason'],
        ];
    }

    /** Columns that must be filled on every row. */
    public static function required(string $sheet): array
    {
        return match ($sheet) {
            self::COURSES => ['code', 'name', 'credit_hours'],
            self::PROGRAMS => ['code', 'name', 'kind'],
            self::PROGRAM_COURSES => ['program_code', 'course_code'],
            self::FEE_RATES => ['fee_type', 'amount', 'effective_from'],
        };
    }

    /** The columns that identify a row (create or update). */
    public static function keyColumns(string $sheet): array
    {
        return match ($sheet) {
            self::COURSES, self::PROGRAMS => ['code'],
            self::PROGRAM_COURSES => ['program_code', 'course_code'],
            self::FEE_RATES => ['fee_type', 'course_code', 'program_code', 'pace_code', 'branch_code', 'effective_from'],
        };
    }

    /** @return array<string, list<string>> column => allowed values */
    public static function lists(string $sheet): array
    {
        return match ($sheet) {
            self::COURSES => ['category' => CourseCategory::values(), 'duration_unit' => ['days', 'weeks', 'months'], 'room_kind' => RoomKind::values(), 'is_active' => ['yes', 'no']],
            self::PROGRAMS => ['kind' => ProgramKind::values(), 'category' => CourseCategory::values(), 'billing_mode' => ['per_course', 'single'], 'is_active' => ['yes', 'no']],
            default => [],
        };
    }

    /** Example rows of the downloadable template (clearly sample values). */
    public static function examples(string $sheet): array
    {
        return match ($sheet) {
            self::COURSES => [['SAMPLE-1', 'Sample course name', 'نمونہ کورس', 26, 'office', null, null, null, 'computer_lab', null, 'Microsoft 365', 'yes'],
                ['SAMPLE-2', 'Spoken English (15 days)', null, 15, 'language', 15, 'days', 1, 'english_room', null, null, 'yes']],
            self::PROGRAMS => [['SAMPLE-P', 'Sample certificate', null, 'certificate', 3, 'office', 'per_course', null, 'Optional note', 'yes']],
            self::PROGRAM_COURSES => [['SAMPLE-P', 'SAMPLE-1', 1], ['SAMPLE-P', 'SAMPLE-2', 2]],
            self::FEE_RATES => [['tuition', 'SAMPLE-1', null, null, null, 3500, '2027-01-01', null, 'Sample fee from January'],
                ['registration', null, null, null, null, 2000, '2027-01-01', null, 'All courses, all branches']],
        };
    }
}
