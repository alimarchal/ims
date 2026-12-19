<?php

namespace App\Services\Catalog\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal pure-PHP .xlsx writer and reader (ext-zip + SimpleXML; no spreadsheet package is installed).
 * Writes inline strings, a bold header row, frozen header, column widths and optional list validations.
 * Reads shared / inline strings and numbers of the first rows of every sheet. Formulas are NOT evaluated (cached value is read).
 */
final class Xlsx
{
    public const MAX_UNZIPPED_BYTES = 40_000_000;

    /**
     * @param  array<string, array{headers: list<string>, rows: list<list<scalar|null>>, widths?: list<int>, lists?: array<int, string>, note?: string}>  $sheets
     */
    public static function write(array $sheets, string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the workbook file.');
        }

        $names = array_keys($sheets);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .implode('', array_map(fn ($i) => '<Override PartName="/xl/worksheets/sheet'.($i + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>', array_keys($names))).'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .implode('', array_map(fn ($i, $n) => '<sheet name="'.self::esc(self::sheetName($n)).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>', array_keys($names), $names)).'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .implode('', array_map(fn ($i) => '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($i + 1).'.xml"/>', array_keys($names)))
            .'<Relationship Id="rId'.(count($names) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>');

        foreach (array_values($sheets) as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', self::sheetXml($sheet));
        }
        $zip->close();
    }

    /** @return array<string, list<list<string|null>>> sheet name => rows (cell strings, null = empty) */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This is not a valid .xlsx file.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        if ($zip->numFiles > 200 || $total > self::MAX_UNZIPPED_BYTES) {
            throw new RuntimeException('The workbook is too large to import.');
        }

        $xml = fn (string $name) => ($raw = $zip->getFromName($name)) === false ? null : simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOWARNING);
        $workbook = $xml('xl/workbook.xml') ?? throw new RuntimeException('This is not a valid .xlsx file.');
        $workbook->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $targets = [];
        if ($rels = $xml('xl/_rels/workbook.xml.rels')) {
            foreach ($rels->Relationship as $r) {
                $targets[(string) $r['Id']] = 'xl/'.ltrim((string) $r['Target'], '/');
            }
        }

        $shared = [];
        if ($ss = $xml('xl/sharedStrings.xml')) {
            foreach ($ss->si as $si) {
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $shared[] = $text;
            }
        }

        $out = [];
        foreach ($workbook->sheets->sheet as $sheet) {
            $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $doc = isset($targets[$rid]) ? $xml(str_replace('xl//', 'xl/', $targets[$rid])) : null;
            if ($doc === null) {
                continue;
            }
            $rows = [];
            foreach ($doc->sheetData->row ?? [] as $row) {
                $line = [];
                $maxCol = -1;
                foreach ($row->c as $c) {
                    $col = self::colIndex((string) $c['r']);
                    $type = (string) $c['t'];
                    $value = match ($type) {
                        's' => $shared[(int) $c->v] ?? null,
                        'inlineStr' => (string) ($c->is->t ?? ''),
                        'b' => ((string) $c->v) === '1' ? 'TRUE' : 'FALSE',
                        default => isset($c->v) ? (string) $c->v : null,
                    };
                    $line[$col] = $value === '' ? null : $value;
                    $maxCol = max($maxCol, $col);
                }
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[] = $line[$i] ?? null;
                }
                $rows[(int) $row['r']] = $dense;
            }
            $out[(string) $sheet['name']] = $rows;
        }
        $zip->close();

        return $out;
    }

    /** @return list<list<string|null>> */
    public static function readCsv(string $path): array
    {
        $raw = file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', (string) $raw);
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($raw, "\n") ?: '';
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);
        $rows = [];
        while (($r = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows[] = array_map(fn ($v) => $v === null || $v === '' ? null : $v, $r);
        }
        fclose($stream);

        return $rows;
    }

    /** CSV text (UTF-8 with BOM so Excel opens Urdu correctly). */
    public static function csv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($stream, array_map([self::class, 'safe'], $r), ',', '"', '');
        }
        rewind($stream);

        return "\xEF\xBB\xBF".stream_get_contents($stream);
    }

    /** Spreadsheet formula injection guard: a text cell that starts with = + - @ is stored with a leading apostrophe-free space. */
    public static function safe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0]) ? ' '.$v : $v;
    }

    private static function sheetXml(array $sheet): string
    {
        $headers = $sheet['headers'];
        $rows = $sheet['rows'];
        $cols = count($headers);
        $widths = $sheet['widths'] ?? [];
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        for ($c = 0; $c < $cols; $c++) {
            $x .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.($widths[$c] ?? max(12, min(40, mb_strlen($headers[$c]) + 4))).'" customWidth="1"/>';
        }
        $x .= '</cols><sheetData><row r="1">';
        foreach ($headers as $c => $h) {
            $x .= '<c r="'.self::colName($c).'1" s="1" t="inlineStr"><is><t>'.self::esc($h).'</t></is></c>';
        }
        $x .= '</row>';
        foreach ($rows as $r => $row) {
            $n = $r + 2;
            $x .= '<row r="'.$n.'">';
            foreach ($row as $c => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $ref = self::colName($c).$n;
                $x .= is_int($v) || is_float($v)
                    ? '<c r="'.$ref.'"><v>'.$v.'</v></c>'
                    : '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::esc((string) self::safe($v)).'</t></is></c>';
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if (! empty($sheet['lists'])) {
            $last = max(count($rows) + 200, 500);
            $x .= '<dataValidations count="'.count($sheet['lists']).'">';
            foreach ($sheet['lists'] as $c => $list) {
                $col = self::colName($c);
                $x .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="'.$col.'2:'.$col.$last.'"><formula1>"'.self::esc($list).'"</formula1></dataValidation>';
            }
            $x .= '</dataValidations>';
        }

        return $x.'</worksheet>';
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sheetName(string $n): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $n) ?? 'Sheet', 0, 31);
    }

    private static function colName(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function colIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', $ref, $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
