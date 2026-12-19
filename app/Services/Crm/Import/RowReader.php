<?php

namespace App\Services\Crm\Import;

use RuntimeException;

/**
 * Streams the rows of an uploaded CSV or XLSX as list<string> (row 1 = header). No third-party package and no network: CSV is plain PHP,
 * XLSX is read with ZipArchive + XMLReader (first worksheet; shared strings, inline strings and numbers; formulas give their cached value).
 */
final class RowReader
{
    public const MAX_ROWS = 20000;

    public static function formatOf(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return match ($ext) {
            'xlsx' => 'xlsx',
            'csv', 'txt', 'tsv' => 'csv',
            default => throw new RuntimeException('unsupported'),
        };
    }

    /** @return \Generator<int, list<string>> key = 1-based row number */
    public static function rows(string $absolutePath, string $format): \Generator
    {
        yield from $format === 'xlsx' ? self::xlsx($absolutePath) : self::csv($absolutePath);
    }

    public static function xlsxAvailable(): bool
    {
        return class_exists(\ZipArchive::class) && class_exists(\XMLReader::class);
    }

    /** @return \Generator<int, list<string>> */
    private static function csv(string $path): \Generator
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        $head = str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head;
        $firstLine = strtok($head, "\r\n") ?: '';
        $delimiter = collect([',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")])->sortDesc()->keys()->first();
        $convert = ! mb_check_encoding($head, 'UTF-8');

        $f = new \SplFileObject($path, 'r');
        $f->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::READ_AHEAD | \SplFileObject::DROP_NEW_LINE);
        $f->setCsvControl((string) $delimiter, '"', '\\');
        $n = 0;

        foreach ($f as $row) {
            if (! is_array($row) || $row === [null]) {
                continue;
            }

            $n++;
            $row = array_map(fn ($v) => trim((string) $v), $row);

            if ($n === 1 && isset($row[0])) {
                $row[0] = ltrim($row[0], "\xEF\xBB\xBF");
            }

            if ($convert) {
                $row = array_map(fn ($v) => mb_convert_encoding($v, 'UTF-8', 'Windows-1252'), $row);
            }

            yield $n => $row;

            if ($n > self::MAX_ROWS + 1) {
                return;
            }
        }
    }

    /** @return \Generator<int, list<string>> */
    private static function xlsx(string $path): \Generator
    {
        if (! self::xlsxAvailable()) {
            throw new RuntimeException('xlsx_unavailable');
        }

        $zip = new \ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('unreadable');
        }

        $strings = [];

        if (($ss = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $x = new \XMLReader;
            $x->XML($ss, null, LIBXML_NONET | LIBXML_COMPACT);
            $more = $x->read();
            while ($more) {
                if ($x->nodeType === \XMLReader::ELEMENT && $x->name === 'si') {
                    $strings[] = trim(self::textOf($x->readOuterXml()));
                    $more = $x->next(); // next() already moved to the following sibling: do not read() again
                } else {
                    $more = $x->read();
                }
            }
            $x->close();
        }

        $sheet = self::firstSheetPath($zip);
        $xml = $zip->getFromName($sheet);
        $zip->close();

        if ($xml === false) {
            throw new RuntimeException('unreadable');
        }

        $r = new \XMLReader;
        $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $n = 0;

        while ($r->read()) {
            if ($r->nodeType !== \XMLReader::ELEMENT || $r->name !== 'row') {
                continue;
            }

            $row = [];
            $rowXml = simplexml_load_string($r->readOuterXml(), 'SimpleXMLElement', LIBXML_NONET);

            if ($rowXml === false) {
                continue;
            }

            foreach ($rowXml->c as $c) {
                $col = self::columnIndex((string) $c['r']);
                $type = (string) $c['t'];
                $v = (string) $c->v;

                if ($type === 's') {
                    $v = $strings[(int) $v] ?? '';
                } elseif ($type === 'inlineStr') {
                    $v = trim(self::textOf($c->is->asXML() ?: ''));
                } elseif ($v !== '' && is_numeric($v)) {
                    // 3001234567 stored as number; 9.23E+11 style floats become whole digits
                    $v = (str_contains($v, 'E') || str_contains($v, 'e')) ? number_format((float) $v, 0, '', '') : $v;
                    $v = str_contains($v, '.') && (float) $v == floor((float) $v) && abs((float) $v) < 1e15 ? (string) (int) $v : $v;
                }

                $row[$col] = trim($v);
            }

            if ($row === []) {
                continue;
            }

            $max = max(array_keys($row));
            $list = [];
            for ($i = 0; $i <= $max; $i++) {
                $list[] = $row[$i] ?? '';
            }

            if (count(array_filter($list, fn ($v) => $v !== '')) === 0) {
                continue;
            }

            $n++;
            yield $n => $list;

            if ($n > self::MAX_ROWS + 1) {
                break;
            }
        }

        $r->close();
    }

    private static function firstSheetPath(\ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($wb !== false && $rels !== false) {
            $w = simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
            $rr = simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
            $first = $w?->sheets->sheet[0] ?? null;
            $rid = $first ? (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';

            if ($rid !== '' && $rr !== false) {
                foreach ($rr->Relationship as $rel) {
                    if ((string) $rel['Id'] === $rid) {
                        $t = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($t, 'xl/') ? $t : 'xl/'.$t;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** Concatenated text of all <t> nodes of an <si> / <is> fragment. */
    private static function textOf(string $fragment): string
    {
        if ($fragment === '') {
            return '';
        }

        $x = simplexml_load_string('<r xmlns:x="x">'.preg_replace('/<\?xml[^>]*\?>/', '', $fragment).'</r>', 'SimpleXMLElement', LIBXML_NONET);

        if ($x === false) {
            return strip_tags($fragment);
        }

        $out = '';
        foreach ($x->xpath('//*[local-name()="t"]') ?: [] as $t) {
            $out .= (string) $t;
        }

        return $out;
    }

    /** "C5" -> 2 */
    private static function columnIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $n = 0;

        foreach (str_split($m[1] ?? 'A') as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
