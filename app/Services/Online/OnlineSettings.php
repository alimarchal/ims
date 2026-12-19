<?php

namespace App\Services\Online;

use App\Models\Platform\Setting;

/**
 * Per-branch configuration of the public pages (setting `online.config`, branch scope). Everything is OFF until staff switch a page on.
 * Missing keys fall back to defaults(), so new options never break saved branches.
 */
final class OnlineSettings
{
    public const KEY = 'online.config';

    public const FIELDS = ['father_name', 'cnic', 'email', 'city', 'program', 'slot', 'coupon', 'photo'];

    public const TEMPLATES = ['registered', 'approved', 'rejected', 'booked', 'rescheduled', 'cancelled'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'register' => false,
            'book' => false,
            'courses' => false,
            'show_fees' => false,
            'fields' => ['father_name' => true, 'cnic' => false, 'email' => true, 'city' => true, 'program' => true, 'slot' => true, 'coupon' => true, 'photo' => false],
            'purposes' => ['counselling', 'demo_class', 'admission', 'test'],
            // PHP weekday (0 = Sunday) => [open, close]; a missing day is closed. Holidays / weekly off days of the calendar always close the day.
            'hours' => ['1' => ['09:00', '17:00'], '2' => ['09:00', '17:00'], '3' => ['09:00', '17:00'], '4' => ['09:00', '17:00'], '5' => ['09:00', '12:30'], '6' => ['09:00', '14:00']],
            'slot_minutes' => 30,
            'slot_capacity' => 2,
            'days_ahead' => 14,
            'min_notice_hours' => 2,
            'daily_registrations' => 100,
            'daily_bookings' => 40,
            'remind_before_minutes' => 1440,
            'auto_reply' => true,
            'notify_staff' => true,
            'templates' => [
                'registered' => [
                    'en' => 'Dear {name}, we received your registration at {institute} ({branch}). Reference {reference}. Status: {link}',
                    'ur' => 'محترم {name}، {institute} ({branch}) میں آپ کی رجسٹریشن موصول ہو گئی۔ حوالہ نمبر {reference}۔ اسٹیٹس: {link}',
                ],
                'approved' => [
                    'en' => 'Dear {name}, your registration {reference} at {institute} is approved. Please visit {branch} to complete admission.',
                    'ur' => 'محترم {name}، {institute} میں آپ کی رجسٹریشن {reference} منظور ہو گئی۔ داخلہ مکمل کرنے کے لیے {branch} تشریف لائیں۔',
                ],
                'rejected' => [
                    'en' => 'Dear {name}, we could not accept registration {reference} at {institute}. Please call {phone} for help.',
                    'ur' => 'محترم {name}، {institute} میں رجسٹریشن {reference} قبول نہیں ہو سکی۔ مدد کے لیے {phone} پر رابطہ کریں۔',
                ],
                'booked' => [
                    'en' => 'Dear {name}, your visit at {institute} ({branch}) is booked for {date} at {time}. Reference {reference}. Change or cancel: {link}',
                    'ur' => 'محترم {name}، {institute} ({branch}) میں آپ کی ملاقات {date} کو {time} بجے طے ہے۔ حوالہ {reference}۔ تبدیلی یا منسوخی: {link}',
                ],
                'rescheduled' => [
                    'en' => 'Dear {name}, your visit {reference} is moved to {date} at {time}. {link}',
                    'ur' => 'محترم {name}، آپ کی ملاقات {reference} اب {date} کو {time} بجے ہے۔ {link}',
                ],
                'cancelled' => [
                    'en' => 'Dear {name}, your visit {reference} at {institute} is cancelled. Book again any time.',
                    'ur' => 'محترم {name}، {institute} میں آپ کی ملاقات {reference} منسوخ ہو گئی۔ جب چاہیں دوبارہ بک کریں۔',
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function for(string $companyId, string $branchId): array
    {
        $saved = Setting::lookup(self::KEY, [], $companyId, $branchId);

        return self::merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    /** @param  array<string, mixed>  $config  validated (see SettingsController) */
    public static function save(string $companyId, string $branchId, array $config): void
    {
        Setting::put(self::KEY, self::merge(self::defaults(), $config), 'online', $branchId, $companyId);
    }

    public static function enabled(string $companyId, string $branchId, string $page): bool
    {
        return in_array($page, ['register', 'book', 'courses'], true) && (bool) (self::for($companyId, $branchId)[$page] ?? false);
    }

    /**
     * Defaults overwritten by saved values: associative arrays merge one level deep (fields, templates per key), lists are replaced.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            if (! array_key_exists($key, $base)) {
                continue; // unknown keys are dropped
            }

            if ($key === 'hours') {
                $base[$key] = is_array($value) ? $value : $base[$key];
            } elseif (is_array($base[$key]) && ! array_is_list($base[$key]) && is_array($value)) {
                foreach ($value as $k => $v) {
                    if (array_key_exists($k, $base[$key])) {
                        $base[$key][$k] = is_array($base[$key][$k]) && is_array($v) ? array_replace($base[$key][$k], array_intersect_key($v, $base[$key][$k])) : $v;
                    }
                }
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
