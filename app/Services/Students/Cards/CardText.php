<?php

namespace App\Services\Students\Cards;

use App\Services\Pdf\PdfFactory;

/** Real text widths of the card fonts, so a long name is made smaller or wrapped before it is printed, never cut or overlapping. */
final class CardText
{
    public const MM = 0.352778; // one point in mm

    /** Smallest type on a card: still readable in print. */
    public const MIN = 5.5;

    /** @var array<string, float> */
    private static array $widths = [];

    public static function urdu(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }

    /** Width in mm of one line at $pt. */
    public static function width(string $text, float $pt, bool $bold = false): float
    {
        $urdu = self::urdu($text);
        $font = PdfFactory::fontDir().'/'.($urdu ? ($bold ? 'lateef-bold.ttf' : 'lateef-regular.ttf') : ($bold ? 'NotoSans-Bold.ttf' : 'NotoSans-Regular.ttf'));
        $em = self::$widths[$font.$text] ??= function_exists('imagettfbbox') && ($b = @imagettfbbox(100, 0, $font, $text)) !== false
            ? ($b[2] - $b[0]) * 0.75 / 100
            : mb_strlen($text) * 0.64;

        return $em * $pt * ($urdu ? 1.3 : 1) * self::MM * 1.03;
    }

    /**
     * The largest size between $max and $min at which $text fits into $lines lines of $w mm; at $min the rest ends with "…".
     *
     * @return array{0: float, 1: list<string>} size and lines
     */
    public static function fit(string $text, float $w, float $max, float $min = self::MIN, int $lines = 1, bool $bold = false): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        for ($pt = $max; $pt > $min; $pt -= 0.25) {
            $out = self::wrap($text, $w, $pt, $bold);
            if (count($out) <= $lines && max(array_map(fn ($l) => self::width($l, $pt, $bold), $out)) <= $w) {
                return [$pt, $out];
            }
        }
        $out = self::wrap($text, $w, $min, $bold);
        $rest = implode(' ', array_slice($out, $lines - 1));
        $out = array_slice($out, 0, $lines - 1);

        return [$min, [...$out, self::shorten($rest, $w, $min, $bold)]];
    }

    /** @return list<string> */
    public static function wrap(string $text, float $w, float $pt, bool $bold = false): array
    {
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $last = array_key_last($lines);
            $try = trim($lines[$last].' '.$word);
            if ($lines[$last] === '' || self::width($try, $pt, $bold) <= $w) {
                $lines[$last] = $try;
            } else {
                $lines[] = $word;
            }
        }

        return $lines;
    }

    private static function shorten(string $text, float $w, float $pt, bool $bold): string
    {
        if (self::width($text, $pt, $bold) <= $w) {
            return $text;
        }
        while ($text !== '' && self::width($text.'…', $pt, $bold) > $w) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'…';
    }
}
