<?php

namespace App\Services\Certificates\Special;

use App\Models\Platform\Setting;
use App\Support\Rbac\PermissionCatalog;

/**
 * Catalogue of special (one-off) certificate types: heading, the sentence printed before the event title (English and Urdu),
 * the serial series and the optional fields. An institute chooses which optional fields a type shows
 * (setting `certificates.special_fields.{type}`); the issue form follows it and only those are printed.
 */
final class SpecialTypes
{
    /** optional fields: key => [label en, label ur] */
    public const FIELDS = [
        'dates' => ['Dates', 'تاریخیں'],
        'venue' => ['Venue', 'مقام'],
        'hours' => ['Duration (hours)', 'دورانیہ (گھنٹے)'],
        'position' => ['Position / award', 'پوزیشن / اعزاز'],
        'organisation' => ['Father or organisation', 'والد / ادارہ'],
        'cnic' => ['CNIC', 'شناختی کارڈ نمبر'],
        'remarks' => ['Remarks', 'ریمارکس'],
    ];

    /** @var array<string, array{title: array{0: string, 1: string}, phrase: array{0: string, 1: string}, series: string, fields: list<string>, template: string}> */
    private const TYPES = [
        'training' => ['title' => ['Certificate of Training', 'سندِ تربیت'], 'phrase' => ['has successfully completed the training on', 'نے مندرجہ ذیل تربیتی کورس کامیابی سے مکمل کیا'], 'series' => 'cert_training', 'fields' => ['dates', 'venue', 'hours', 'organisation', 'cnic', 'remarks'], 'template' => 'classic_gold'],
        'workshop' => ['title' => ['Certificate of Workshop Participation', 'سندِ شرکتِ ورکشاپ'], 'phrase' => ['has participated in the workshop on', 'نے مندرجہ ذیل ورکشاپ میں شرکت کی'], 'series' => 'cert_workshop', 'fields' => ['dates', 'venue', 'hours', 'organisation'], 'template' => 'modern_minimal'],
        'seminar' => ['title' => ['Certificate of Seminar Attendance', 'سندِ شرکتِ سیمینار'], 'phrase' => ['has attended the seminar on', 'نے مندرجہ ذیل سیمینار میں شرکت کی'], 'series' => 'cert_seminar', 'fields' => ['dates', 'venue', 'organisation'], 'template' => 'modern_minimal'],
        'internship' => ['title' => ['Certificate of Internship', 'سندِ انٹرن شپ'], 'phrase' => ['has successfully completed an internship in', 'نے مندرجہ ذیل شعبے میں انٹرن شپ کامیابی سے مکمل کی'], 'series' => 'cert_internship', 'fields' => ['dates', 'venue', 'hours', 'organisation', 'cnic', 'remarks'], 'template' => 'corporate_slate'],
        'participation' => ['title' => ['Certificate of Participation', 'سندِ شرکت'], 'phrase' => ['has participated in', 'نے مندرجہ ذیل میں شرکت کی'], 'series' => 'cert_participation', 'fields' => ['dates', 'venue', 'organisation'], 'template' => 'royal_blue'],
        'achievement' => ['title' => ['Certificate of Achievement', 'سندِ کامیابی'], 'phrase' => ['is awarded this certificate for outstanding achievement in', 'شاندار کامیابی کے اعتراف میں'], 'series' => 'cert_achievement', 'fields' => ['dates', 'position', 'organisation', 'remarks'], 'template' => 'achievement_ribbon'],
        'appreciation' => ['title' => ['Certificate of Appreciation', 'سندِ تحسین'], 'phrase' => ['is presented in appreciation of valuable services and contribution to', 'قیمتی خدمات اور تعاون کے اعتراف میں'], 'series' => 'cert_appreciation', 'fields' => ['dates', 'organisation', 'remarks'], 'template' => 'ornate_maroon'],
        'winner' => ['title' => ['Certificate of Merit - Competition Winner', 'سندِ امتیاز - مقابلے کے فاتح'], 'phrase' => ['has been declared the winner of', 'کو مندرجہ ذیل مقابلے میں کامیاب قرار دیا گیا'], 'series' => 'cert_winner', 'fields' => ['dates', 'venue', 'position', 'organisation', 'remarks'], 'template' => 'emerald_academic'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::TYPES);
    }

    public static function exists(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function series(string $type): string
    {
        return self::TYPES[$type]['series'];
    }

    public static function title(string $type, string $locale): string
    {
        return self::TYPES[$type]['title'][$locale === 'ur' ? 1 : 0];
    }

    public static function phrase(string $type, string $locale): string
    {
        return self::TYPES[$type]['phrase'][$locale === 'ur' ? 1 : 0];
    }

    public static function defaultTemplate(string $type): string
    {
        return self::TYPES[$type]['template'];
    }

    /** Fields shown for a type: the institute's choice, else the type's default set. @return list<string> */
    public static function fields(string $type): array
    {
        $saved = Setting::lookup('certificates.special_fields.'.$type);

        if (is_array($saved)) {
            return array_values(array_intersect(array_keys(self::FIELDS), array_map('strval', $saved)));
        }

        return self::TYPES[$type]['fields'];
    }

    /** @return list<array{key: string, title: string, fields: list<string>, template: string, serial_prefix: string}> */
    public static function catalog(): array
    {
        $out = [];

        foreach (self::TYPES as $k => $t) {
            $cfg = PermissionCatalog::numberingTypes()[$t['series']] ?? [];
            $out[] = ['key' => $k, 'title' => self::title($k, app()->getLocale()), 'fields' => self::fields($k), 'template' => $t['template'], 'serial_prefix' => preg_replace('/\{.*$/', '', (string) ($cfg['prefix'] ?? ''))];
        }

        return $out;
    }
}
