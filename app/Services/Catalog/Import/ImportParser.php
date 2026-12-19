<?php

namespace App\Services\Catalog\Import;

use App\Exceptions\RuleViolation;
use RuntimeException;
use Throwable;

/** Reads an uploaded .xlsx / .csv into `sheet key => list of rows (assoc by normalised header, plus _row)` and the header list per sheet. */
final class ImportParser
{
    public const MAX_ROWS = 3000;

    /**
     * @return array{sheets: array<string, list<array<string, mixed>>>, headers: array<string, list<string>>, warnings: list<string>}
     */
    public function parse(string $path, string $extension, ?string $csvType = null): array
    {
        try {
            $raw = in_array(strtolower($extension), ['csv', 'txt'], true) ? ['__csv' => Xlsx::readCsv($path)] : Xlsx::read($path);
        } catch (RuleViolation $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RuleViolation('import_unreadable', __('This file could not be read. Use the template (.xlsx) or a UTF-8 .csv file.'), ['detail' => $e instanceof RuntimeException ? $e->getMessage() : null]);
        }

        $sheets = [];
        $headersOut = [];
        $warnings = [];
        $known = CatalogSheets::headers();

        foreach ($raw as $name => $rows) {
            $rows = array_values($rows);
            if ($rows === []) {
                continue;
            }
            $headers = array_map(fn ($h) => self::norm((string) $h), $rows[0]);
            $key = $name === '__csv' ? ($csvType ?: $this->detect($headers)) : $this->sheetKey($name);
            if ($key === null || ! isset($known[$key])) {
                if ($name !== '__csv' && ! in_array(self::norm($name), ['instructions', 'readme', 'help'], true)) {
                    $warnings[] = __('Sheet ":name" is not part of the catalogue template and was ignored.', ['name' => $name]);
                }
                if ($name === '__csv') {
                    throw new RuleViolation('import_csv_type', __('Could not tell which table this CSV file contains. Choose the table (courses, programs, program courses or fee rates) and try again.'));
                }

                continue;
            }

            foreach ($headers as $h) {
                if ($h !== '' && ! in_array($h, $known[$key], true)) {
                    $warnings[] = __('Column ":col" in :sheet is not known and was ignored.', ['col' => $h, 'sheet' => CatalogSheets::TITLES[$key]]);
                }
            }
            $data = [];
            foreach (array_slice($rows, 1, null, true) as $i => $cells) {
                $row = ['_row' => $i + 1];
                $filled = false;
                foreach ($headers as $c => $h) {
                    if ($h === '' || ! in_array($h, $known[$key], true)) {
                        continue;
                    }
                    $v = $cells[$c] ?? null;
                    $v = is_string($v) ? trim($v) : $v;
                    $v = $v === '' ? null : $v;
                    $row[$h] = $v;
                    $filled = $filled || $v !== null;
                }
                if ($filled) {
                    $data[] = $row;
                }
            }
            if (count($data) > self::MAX_ROWS) {
                throw new RuleViolation('import_too_large', __('A sheet may hold at most :n rows. Split the file.', ['n' => self::MAX_ROWS]));
            }
            $sheets[$key] = $data;
            $headersOut[$key] = array_values(array_filter($headers, fn ($h) => in_array($h, $known[$key], true)));
        }

        if ($sheets === []) {
            throw new RuleViolation('import_empty', __('No catalogue data was found. Download the template, fill it in and upload it again.'));
        }

        return ['sheets' => $sheets, 'headers' => $headersOut, 'warnings' => $warnings];
    }

    private function sheetKey(string $name): ?string
    {
        $n = self::norm($name);
        foreach (CatalogSheets::TITLES as $key => $title) {
            if ($n === $key || $n === self::norm($title)) {
                return $key;
            }
        }

        return null;
    }

    /** @param list<string> $headers */
    private function detect(array $headers): ?string
    {
        foreach (CatalogSheets::ORDER as $key) {
            if (array_diff(CatalogSheets::required($key), $headers) === []) {
                return $key;
            }
        }

        return null;
    }

    public static function norm(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($s))) ?? '', '_');
    }
}
