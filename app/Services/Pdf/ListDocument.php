<?php

namespace App\Services\Pdf;

use Illuminate\Support\Carbon;

/**
 * Any table as a printed document: A4 (portrait or landscape, picked from the width of the text) or a compact 80 mm slip with
 * one block per row. Used by every list screen, by the reports and by slips of documents that are A4 tables.
 *
 * $doc: title, lang ('en'|'ur'), period?, details? (list of lines), note?, signs?, currency?, wide? (landscape unless turned), pairs? (list of [label, value]),
 *       sections: list of {heading?, columns: list of {header, align?: 'end'}, rows: list of lists of text, totals?: list of text}
 * A cell is plain text; a line break starts the smaller second line.
 */
final class ListDocument
{
    /** Rows of one document. Beyond this a file (CSV) is the right tool; the document says that it is cut. */
    public const MAX_ROWS = 3000;

    /** On the roll every row is a block of a few lines: 300 rows are already several metres of paper. */
    public const MAX_ROLL_ROWS = 300;

    /** Characters of 8.5 pt text that fit across the paper. */
    private const PORTRAIT_CHARS = 112;

    private const LANDSCAPE_CHARS = 168;

    public function __construct(private readonly PdfFactory $pdf) {}

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $letterhead  Letterhead::data()
     * @param  string  $format  '80mm' or anything else for A4
     * @param  string  $orient  auto | portrait | landscape (A4 only)
     */
    public function render(array $doc, array $letterhead, string $format = 'a4', string $orient = 'auto', bool $bw = false): string
    {
        // a few thousand rows take about 300 MB and ten seconds
        if (($m = ini_get('memory_limit')) !== '-1' && ini_parse_quantity($m) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
        if (! app()->runningUnitTests()) {
            set_time_limit(180);
        }
        $roll = $format === PdfFactory::RECEIPT_80MM;
        $rtl = ($doc['lang'] ?? 'en') === 'ur';
        [$sections, $cut] = $this->cut($doc['sections'], $roll ? self::MAX_ROLL_ROWS : self::MAX_ROWS);
        $notes = array_filter([$doc['note'] ?? null, $cut ? __('Only the first :n rows are printed. Use a filter for a shorter list, or CSV for all rows.', ['n' => number_format($cut)], $rtl ? 'ur' : 'en') : null]);
        $data = $letterhead + $doc + ['rtl' => $rtl, 'notes' => $notes, 'tr' => fn (string $s, array $r = []) => __($s, $r, $rtl ? 'ur' : 'en')];
        $data['sections'] = $sections;

        if ($roll) {
            return $this->slips([$data], $doc['title']);
        }
        $widest = max([0, ...array_map(fn (array $s) => array_sum(self::widths($s)), $sections)]);
        $landscape = $orient === 'landscape' || ($orient !== 'portrait' && (! empty($doc['wide']) || $widest > self::PORTRAIT_CHARS));
        $fill = $widest / ($landscape ? self::LANDSCAPE_CHARS : self::PORTRAIT_CHARS);
        $data += ['font' => match (true) {
            $fill > 1.5 => 7, $fill > 1.15 => 7.7, default => 8.5
        }];
        $data['sections'] = array_map(fn (array $s) => $s + ['widths' => self::percent(self::widths($s))], $sections);

        return $this->pdf->fromView('print.list', $data, $landscape ? PdfFactory::A4_LANDSCAPE : PdfFactory::A4, $bw, $doc['title']);
    }

    /** One 80 mm slip per document, the printer cuts after each. @param list<array<string, mixed>> $docs document + letterhead */
    public function slips(array $docs, string $title): string
    {
        $format = PdfFactory::RECEIPT_80MM;

        return $this->pdf->batch(array_map(fn (array $d) => $this->pdf->html('print.slip', $d + ['rtl' => false, 'notes' => [], 'pairs' => [], 'tr' => fn (string $s, array $r = []) => __($s, $r, ($d['rtl'] ?? false) ? 'ur' : 'en')], $format, true), $docs), $format, $title);
    }

    /**
     * A section from typed report columns ({key, text, type, align?}) and associative rows.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $totals
     * @return array<string, mixed>
     */
    public static function section(array $columns, array $rows, array $totals = [], string $totalLabel = 'Total'): array
    {
        $text = fn (array $c, mixed $v) => $v === null || $v === '' ? '' : match ($c['type'] ?? 'text') {
            'money' => Figure::money($v, $c['decimals'] ?? 0),
            'number' => is_numeric($v) ? number_format((float) $v, (float) $v == (int) $v ? 0 : 1) : (string) $v,
            'percent' => $v.'%',
            'date' => Carbon::parse($v)->format('d-M-Y'),
            default => (string) $v,
        };

        return [
            'columns' => array_map(fn (array $c) => ['header' => $c['text'], 'money' => ($c['type'] ?? '') === 'money',
                'align' => in_array($c['type'] ?? '', ['money', 'number', 'percent'], true) || ($c['align'] ?? '') === 'end' ? 'end' : null], $columns),
            'rows' => array_map(fn (array $r) => array_map(fn (array $c) => $text($c, $r[$c['key']] ?? null), $columns), $rows),
            'totals' => $totals === [] ? null : array_map(fn (int $i, array $c) => $i === 0 ? $totalLabel : (isset($totals[$c['key']]) ? $text($c, $totals[$c['key']]) : ''), array_keys($columns), $columns),
        ];
    }

    /**
     * Urdu words get the Urdu font, the rest keeps the Latin one. In an Urdu document each phone number, date or English name is held
     * left to right, otherwise "0316-2585747" would come out as "2585747-0316"; an arrow between Urdu words or dates turns with the reading.
     */
    public static function text(?string $text, bool $rtl = false): string
    {
        $lines = array_map(function (string $line) use ($rtl): string {
            $out = '';
            foreach (preg_split('/(\p{Arabic}+(?:[\s،۔]+\p{Arabic}+)*)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $part) {
                $out .= match (true) {
                    $i % 2 === 1 => '<span class="ur">'.e($part).'</span>',
                    ! $rtl || trim($part) === '' => e($part),
                    default => implode('', array_map(self::latin(...), preg_split('/( [–·|] |(?<=^-\d{4}) → (?=\d{1,2}-$))/u', $part, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [])),
                };
            }

            return $out;
        }, explode("\n", (string) $text));
        $first = array_shift($lines);

        return $first.($lines === [] ? '' : '<div class="second">'.implode('<br>', $lines).'</div>');
    }

    /** Left-to-right words inside an Urdu line; the punctuation around them follows the Urdu. */
    private static function latin(string $part): string
    {
        if (preg_match('/^([^\p{L}\d+(]*)(.+?)([^\p{L}\d)%]*)$/us', $part, $m) !== 1 || preg_match('/[\p{L}\d]/u', $m[2]) !== 1) {
            return e(str_replace('→', '←', $part));
        }

        // "Ali Khan", "Rs 3,000" and "187" cannot be turned around; marking them would only cost time in a list of thousands
        $safe = preg_match('/^(\p{L}[^()→]*[\p{L}\d]|\p{L}|\d+)$/u', $m[2]) === 1;

        return e(str_replace('→', '←', $m[1])).($safe ? e($m[2]) : '<bdo dir="ltr">'.e($m[2]).'</bdo>').e(str_replace('→', '←', $m[3]));
    }

    public static function isUrdu(?string $text): bool
    {
        return preg_match('/\p{Arabic}/u', (string) $text) === 1;
    }

    /** @param list<array<string, mixed>> $sections @return array{0: list<array<string, mixed>>, 1: int} the sections and, when cut, how many rows are left */
    private function cut(array $sections, int $max): array
    {
        $left = $max;
        $all = 0;
        foreach ($sections as &$s) {
            $all += count($s['rows']);
            $s['rows'] = array_slice($s['rows'], 0, $left);
            $left -= count($s['rows']);
        }

        return [$sections, $all > $max ? $max : 0];
    }

    /** Characters each column wants: nine rows out of ten fit on one line, long text wraps between words. @param array<string, mixed> $section @return list<int> */
    private static function widths(array $section): array
    {
        $sample = array_slice($section['rows'], 0, 400);
        $out = [];
        foreach ($section['columns'] as $i => $c) {
            $len = array_map(fn (array $r) => max(array_map(mb_strlen(...), explode("\n", (string) ($r[$i] ?? '')))), $sample);
            sort($len);
            $body = $len === [] ? 0 : $len[(int) floor((count($len) - 1) * 0.9)];
            $words = max([0, ...array_map(mb_strlen(...), preg_split('/\s+/u', (string) $c['header']) ?: [])]);
            $total = mb_strlen((string) ($section['totals'][$i] ?? ''));
            // a column that is empty in most rows still needs room for its longest word (a date must not break)
            $longest = max([0, ...array_map(fn (array $r) => max(array_map(mb_strlen(...), preg_split('/\s+/u', (string) ($r[$i] ?? '')) ?: [''])), $sample)]);
            $out[] = 2 + max(4, $words, min(16, $longest), min(40, $body), min(16, $total));
        }

        return $out;
    }

    /** @param list<int> $widths @return list<float> */
    private static function percent(array $widths): array
    {
        $sum = max(1, array_sum($widths));

        return array_map(fn (int $w) => round($w * 100 / $sum, 2), $widths);
    }
}
