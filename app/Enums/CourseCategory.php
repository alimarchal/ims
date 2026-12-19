<?php

namespace App\Enums;

/** Values of courses.category / programs.category (database CHECK lists the same values). */
enum CourseCategory: string
{
    case Computer = 'computer';
    case Design = 'design';
    case Programming = 'programming';
    case Office = 'office';
    case Language = 'language';
    case ExamPrep = 'exam_prep';
    case Vocational = 'vocational';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Computer => __('Computer / IT'),
            self::Design => __('Graphic design & media'),
            self::Programming => __('Programming & web'),
            self::Office => __('Office & accounting'),
            self::Language => __('Language'),
            self::ExamPrep => __('Exam preparation'),
            self::Vocational => __('Vocational / technical'),
            self::Other => __('Other'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
