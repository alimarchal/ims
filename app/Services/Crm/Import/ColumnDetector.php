<?php

namespace App\Services\Crm\Import;

/** Guesses which spreadsheet column holds what, from the header text (English, Roman Urdu and Urdu words). */
final class ColumnDetector
{
    /** target field => header words (lower case, matched as whole words or substrings of the cleaned header) */
    public const FIELDS = [
        'name' => ['name', 'full name', 'student name', 'contact name', 'naam', 'نام', 'student', 'customer'],
        'phone' => ['mobile', 'phone', 'whatsapp', 'cell', 'contact no', 'contact number', 'mobile no', 'mobile number', 'phone number', 'number', 'tel', 'موبائل', 'فون', 'نمبر', 'رابطہ'],
        'email' => ['email', 'e-mail', 'mail', 'ای میل', 'ایمیل'],
        'tags' => ['tag', 'tags', 'group', 'label', 'category', 'course', 'program', 'interest'],
        'consent' => ['consent', 'opt in', 'optin', 'agreed', 'subscribed', 'permission'],
        'notes' => ['note', 'notes', 'remarks', 'comment', 'address', 'city'],
    ];

    /**
     * @param  list<string>  $header
     * @return array<string, ?int> field => column index (null = not found); every column is used at most once
     */
    public static function detect(array $header): array
    {
        $clean = array_map(fn ($h) => mb_strtolower(trim((string) preg_replace('/[_\-.]+/u', ' ', (string) $h))), $header);
        $map = array_fill_keys(array_keys(self::FIELDS), null);
        $used = [];

        // exact header first, then "contains"
        foreach ([true, false] as $exact) {
            foreach (self::FIELDS as $field => $words) {
                if ($map[$field] !== null) {
                    continue;
                }

                foreach ($clean as $i => $h) {
                    if (isset($used[$i]) || $h === '') {
                        continue;
                    }

                    foreach ($words as $w) {
                        if ($exact ? $h === $w : (mb_strlen($w) >= 4 && str_contains($h, $w))) {
                            $map[$field] = $i;
                            $used[$i] = true;

                            continue 3;
                        }
                    }
                }
            }
        }

        return $map;
    }
}
