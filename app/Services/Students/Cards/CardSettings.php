<?php

namespace App\Services\Students\Cards;

use App\Models\Platform\Setting;

/**
 * Student ID card settings (settings table, group `cards`; a branch value overrides the institute value). Every value can also be
 * overridden for one print (query string), see self::with().
 *
 *  cards.design          classic | modern | minimal | compact       (default classic)
 *  cards.color           color | bw                                 (bw = pure black on white, laser friendly)
 *  cards.orientation     landscape | portrait
 *  cards.brand_color     #rrggbb                                    (band / accent colour in colour mode)
 *  cards.logo_position   left | center | right
 *  cards.logo_size       6..16 (mm, logo height)
 *  cards.show_name       bool  show the institute name next to the logo
 *  cards.photo_shape     rect | rounded | circle
 *  cards.grace_days      0..120 days added to the last course end date for VALID UNTIL
 *  cards.bleed           bool  3 mm bleed around single cards (for print shops)
 *  cards.terms           text on the back (one line per rule)
 */
final class CardSettings
{
    public const DESIGNS = ['classic', 'modern', 'minimal', 'compact'];

    public const COLORS = ['color', 'bw'];

    public const ORIENTATIONS = ['landscape', 'portrait'];

    public const LOGO_POSITIONS = ['left', 'center', 'right'];

    public const PHOTO_SHAPES = ['rect', 'rounded', 'circle'];

    public const DEFAULT_TERMS = "This card is the property of the institute and is not transferable.\nCarry it in the institute and show it when asked.\nIf found, please return it to the address below.";

    /** @param array<string, mixed> $values */
    private function __construct(public readonly array $values) {}

    public static function defaults(): array
    {
        return [
            'design' => 'classic', 'color' => 'color', 'orientation' => 'landscape', 'brand_color' => '#1d4ed8', 'logo_position' => 'left',
            'logo_size' => 9, 'show_name' => true, 'photo_shape' => 'rounded', 'grace_days' => 0, 'bleed' => false, 'terms' => self::DEFAULT_TERMS,
        ];
    }

    public static function for(?string $companyId, ?string $branchId): self
    {
        $raw = [];
        foreach (array_keys(self::defaults()) as $k) {
            $raw[$k] = Setting::lookup('cards.'.$k, null, $companyId, $branchId);
        }

        return new self(self::clean($raw));
    }

    /** A copy with print-time overrides (unknown or invalid values are ignored). @param array<string, mixed> $overrides */
    public function with(array $overrides): self
    {
        $o = array_intersect_key($overrides, array_flip(['design', 'color', 'orientation', 'photo_shape', 'bleed']));

        return new self(self::clean($o + $this->values));
    }

    /** Validation rules for the settings form. @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        $in = fn (array $l) => 'in:'.implode(',', $l);

        return [
            'design' => ['required', $in(self::DESIGNS)], 'color' => ['required', $in(self::COLORS)], 'orientation' => ['required', $in(self::ORIENTATIONS)],
            'brand_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'logo_position' => ['required', $in(self::LOGO_POSITIONS)],
            'logo_size' => ['required', 'integer', 'between:6,16'], 'show_name' => ['required', 'boolean'], 'photo_shape' => ['required', $in(self::PHOTO_SHAPES)],
            'grace_days' => ['required', 'integer', 'between:0,120'], 'bleed' => ['required', 'boolean'], 'terms' => ['nullable', 'string', 'max:600'],
        ];
    }

    /** @param array<string, mixed> $raw */
    private static function clean(array $raw): array
    {
        $d = self::defaults();
        $pick = fn (string $k, array $allowed) => in_array($raw[$k] ?? null, $allowed, true) ? $raw[$k] : $d[$k];
        $bool = fn (string $k) => isset($raw[$k]) && $raw[$k] !== null ? filter_var($raw[$k], FILTER_VALIDATE_BOOLEAN) : $d[$k];
        $int = fn (string $k, int $min, int $max) => is_numeric($raw[$k] ?? null) ? max($min, min($max, (int) $raw[$k])) : $d[$k];
        $hex = (string) ($raw['brand_color'] ?? '');

        return [
            'design' => $pick('design', self::DESIGNS), 'color' => $pick('color', self::COLORS), 'orientation' => $pick('orientation', self::ORIENTATIONS),
            'brand_color' => preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtolower($hex) : $d['brand_color'],
            'logo_position' => $pick('logo_position', self::LOGO_POSITIONS), 'logo_size' => $int('logo_size', 6, 16), 'show_name' => $bool('show_name'),
            'photo_shape' => $pick('photo_shape', self::PHOTO_SHAPES), 'grace_days' => $int('grace_days', 0, 120), 'bleed' => $bool('bleed'),
            'terms' => trim((string) ($raw['terms'] ?? '')) !== '' ? mb_substr(trim((string) $raw['terms']), 0, 600) : $d['terms'],
        ];
    }

    public function __get(string $name): mixed
    {
        return $this->values[$name] ?? null;
    }

    public function bw(): bool
    {
        return $this->values['color'] === 'bw';
    }

    /** Ink of bands and accents: the brand colour, or black when printing black & white. */
    public function ink(): string
    {
        return $this->bw() ? '#000000' : $this->values['brand_color'];
    }
}
