<?php

namespace App\Services\Crm\Import;

use App\Services\Crm\Phone;

/** Turns one spreadsheet row into a clean contact candidate or a list of problems (messages are translation keys resolved by the UI / __()). */
final class RowParser
{
    public const YES = ['yes', 'y', 'true', '1', 'agreed', 'ok', 'haan', 'han', 'جی', 'ہاں', 'opt in', 'subscribed', 'x'];

    /**
     * @param  list<string>  $row
     * @param  array<string, ?int>  $map  field => column index
     * @return array{name: string, phone: ?string, email: ?string, tags: list<string>, consent: ?bool, notes: ?string, errors: list<string>, blank: bool}
     */
    public static function parse(array $row, array $map): array
    {
        $cell = fn (string $f): string => isset($map[$f]) && $map[$f] !== null ? trim((string) ($row[$map[$f]] ?? '')) : '';
        $errors = [];
        $rawPhone = $cell('phone');
        $rawEmail = $cell('email');
        $blank = count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0;

        $phone = null;

        if ($rawPhone !== '') {
            // a cell may hold two numbers ("0300-1111111 / 0321-2222222"): take the first valid one
            foreach (preg_split('/[\/,;|\n]+|\s{2,}/u', $rawPhone) ?: [] as $piece) {
                $phone = Phone::normalize($piece);

                if ($phone !== null) {
                    break;
                }
            }

            if ($phone === null) {
                $errors[] = 'bad_phone';
            }
        }

        $email = null;

        if ($rawEmail !== '') {
            $email = Phone::email($rawEmail);

            if ($email === null) {
                $errors[] = 'bad_email';
            }
        }

        if ($phone === null && $email === null && $errors === []) {
            $errors[] = 'no_contact';
        }

        $name = trim(mb_substr((string) preg_replace('/\s+/u', ' ', $cell('name')), 0, 120));
        $tags = collect(preg_split('/[,;|]+/u', $cell('tags')) ?: [])->map(fn ($t) => self::tag($t))->filter()->unique()->values()->all();
        $consentRaw = mb_strtolower($cell('consent'));

        return [
            'name' => $name !== '' ? $name : ($phone ?? $email ?? ''), 'phone' => $phone, 'email' => $email, 'tags' => $tags,
            'consent' => ($map['consent'] ?? null) === null ? null : in_array($consentRaw, self::YES, true),
            'notes' => $cell('notes') !== '' ? mb_substr($cell('notes'), 0, 500) : null, 'errors' => $errors, 'blank' => $blank,
        ];
    }

    public static function tag(string $t): string
    {
        return mb_substr(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $t))), 0, 40);
    }
}
