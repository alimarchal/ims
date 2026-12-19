<?php

namespace App\Services\Certificates;

use InvalidArgumentException;

/**
 * Registry of the twelve shipped certificate designs. Pure metadata: the Blade view under
 * resources/views/certificates/templates/{key}.blade.php draws each one.
 *
 * @phpstan-type Template array{key: string, name: string, description: string, orientation: 'landscape'|'portrait', view: string, palette: array<string, string>}
 */
final class CertificateTemplates
{
    public const DEFAULT = 'classic_gold';

    /** @return array<string, Template> keyed by template key (display order) */
    public static function all(): array
    {
        static $all = null;

        return $all ??= self::build();
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return Template */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown certificate template [{$key}].");
    }

    public static function exists(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @return array<string, Template> */
    private static function build(): array
    {
        $def = [
            ['classic_gold', 'Classic Gold Border', 'Traditional cream paper, double gold border with corner filigree.', 'landscape',
                ['paper' => '#fffdf6', 'primary' => '#8a6a1f', 'secondary' => '#c9a227', 'ink' => '#2b2416', 'muted' => '#6b6048', 'tint' => '#f7efd6']],
            ['modern_minimal', 'Modern Minimal', 'Clean white layout, thin accent rule and generous whitespace.', 'landscape',
                ['paper' => '#ffffff', 'primary' => '#111827', 'secondary' => '#2563eb', 'ink' => '#111827', 'muted' => '#6b7280', 'tint' => '#f3f4f6']],
            ['royal_blue', 'Royal Blue', 'Deep navy frame with gold highlights and a formal header band.', 'landscape',
                ['paper' => '#fbfcff', 'primary' => '#14306b', 'secondary' => '#b8962e', 'ink' => '#14213d', 'muted' => '#53607a', 'tint' => '#e8eefb']],
            ['emerald_academic', 'Emerald Academic', 'Green academic style with a side tab and laurel-like rules.', 'landscape',
                ['paper' => '#fbfefc', 'primary' => '#0b5d43', 'secondary' => '#c8a43a', 'ink' => '#10261d', 'muted' => '#4c6b5e', 'tint' => '#e3f3ec']],
            ['diploma_scroll', 'Diploma Scroll', 'Portrait diploma with parchment tone, banded border and watermark.', 'portrait',
                ['paper' => '#fbf5e4', 'primary' => '#5b3a14', 'secondary' => '#a67c2a', 'ink' => '#2a1c0b', 'muted' => '#6e5a3c', 'tint' => '#f0e3c0']],
            ['corporate_slate', 'Corporate Slate', 'Slate sidebar with institute lockup; sober and professional.', 'landscape',
                ['paper' => '#ffffff', 'primary' => '#2f3e4e', 'secondary' => '#e07a1f', 'ink' => '#1c2530', 'muted' => '#667385', 'tint' => '#eef1f4']],
            ['ornate_maroon', 'Ornate Maroon', 'Portrait certificate in maroon and gold with floral corners.', 'portrait',
                ['paper' => '#fffaf5', 'primary' => '#6d1423', 'secondary' => '#b98a2e', 'ink' => '#2d1015', 'muted' => '#7a5560', 'tint' => '#f8e9e6']],
            ['tech_gradient', 'Tech Gradient', 'Contemporary gradient header and QR panel for IT programmes.', 'landscape',
                ['paper' => '#ffffff', 'primary' => '#4338ca', 'secondary' => '#06b6d4', 'ink' => '#0f172a', 'muted' => '#64748b', 'tint' => '#eef2ff']],
            ['monochrome_print', 'Monochrome Print-Safe', 'Pure black and white with fine rules; ideal for office printers.', 'landscape',
                ['paper' => '#ffffff', 'primary' => '#000000', 'secondary' => '#444444', 'ink' => '#000000', 'muted' => '#444444', 'tint' => '#ffffff']],
            ['bilingual_urdu_english', 'Bilingual Urdu-English', 'Side by side Urdu and English wording with Urdu headings.', 'landscape',
                ['paper' => '#fffefa', 'primary' => '#0f4c5c', 'secondary' => '#c27c0e', 'ink' => '#13262b', 'muted' => '#4f6b72', 'tint' => '#e4f0f2']],
            ['achievement_ribbon', 'Achievement Ribbon', 'Celebratory ribbon and medal for top performers.', 'landscape',
                ['paper' => '#fffdf8', 'primary' => '#a31621', 'secondary' => '#d4a017', 'ink' => '#26110f', 'muted' => '#7a5a55', 'tint' => '#fbeceb']],
            ['simple_letterhead', 'Simple Letterhead', 'Portrait letterhead style for plain-paper or pre-printed stock.', 'portrait',
                ['paper' => '#ffffff', 'primary' => '#1f2937', 'secondary' => '#0e7490', 'ink' => '#111827', 'muted' => '#6b7280', 'tint' => '#f8fafc']],
        ];

        $out = [];

        foreach ($def as [$key, $name, $desc, $orientation, $palette]) {
            $out[$key] = ['key' => $key, 'name' => $name, 'description' => $desc, 'orientation' => $orientation,
                'view' => 'certificates.templates.'.$key, 'palette' => $palette];
        }

        return $out;
    }
}
