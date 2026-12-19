<?php

namespace App\Services\Certificates\Special;

/**
 * Pasted list or CSV of recipients: one person per line, `Name, Father or organisation, CNIC` (comma, semicolon, tab or | as
 * separator; quotes allowed). A first line that looks like a header (starts with "name") is skipped. At most 300 lines.
 */
final class RecipientList
{
    public const MAX = 300;

    /** @return list<array{name: string, father: ?string, cnic: ?string}> */
    public static function parse(string $text): array
    {
        $out = [];

        foreach (preg_split('/\R/u', trim($text)) ?: [] as $i => $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $cells = array_map('trim', str_getcsv($line, str_contains($line, "\t") ? "\t" : (substr_count($line, ';') > substr_count($line, ',') ? ';' : (str_contains($line, '|') && ! str_contains($line, ',') ? '|' : ','))));

            if ($i === 0 && preg_match('/^(name|full name|student|recipient)$/i', $cells[0] ?? '')) {
                continue;
            }

            if (($cells[0] ?? '') === '') {
                continue;
            }

            $out[] = ['name' => mb_substr($cells[0], 0, 80), 'father' => ($cells[1] ?? '') !== '' ? mb_substr($cells[1], 0, 80) : null, 'cnic' => ($cells[2] ?? '') !== '' ? mb_substr($cells[2], 0, 15) : null];

            if (count($out) >= self::MAX) {
                break;
            }
        }

        return $out;
    }
}
