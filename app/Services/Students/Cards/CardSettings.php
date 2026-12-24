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
 *  cards.brand_color     #rrggbb                                    (default: the accent colour of the printed documents)
 *  cards.logo_position   left | center | right
 *  cards.logo_size       6..16 (mm, logo height)
 *  cards.show_name       bool  show the institute name next to the logo
 *  cards.photo_shape     rect | rounded | circle
 *  cards.grace_days      0..120 days added to the last course end date for VALID UNTIL
 *  cards.bleed           bool  3 mm bleed around single cards (for print shops)
 *  cards.terms           text on the back (one line per rule)
 *  cards.back            bool  print the back side; without it the QR code is on the front
 *  cards.fields          list  which details are printed (see FRONT_FIELDS / BACK_FIELDS)
 *  cards.signer          0..3  0 = empty line to sign by hand, 1..3 = signatory of the certificate settings (name + signature)
 */
final class CardSettings
{
    public const DESIGNS = ['classic', 'modern', 'minimal', 'compact'];

    public const COLORS = ['color', 'bw'];

    public const ORIENTATIONS = ['landscape', 'portrait'];

    public const LOGO_POSITIONS = ['left', 'center', 'right'];

    public const PHOTO_SHAPES = ['rect', 'rounded', 'circle'];

    public const FRONT_FIELDS = ['program', 'guardian', 'branch'];

    public const BACK_FIELDS = ['cnic', 'blood_group', 'emergency', 'address'];

    public const DEFAULT_TERMS = "This card is the property of the institute and is not transferable.\nCarry it in the institute and show it when asked.";

    /** @param array<string, mixed> $values */
    private function __construct(public readonly array $values) {}

    public static function defaults(): array
    {
        return [
            'design' => 'classic', 'color' => 'color', 'orientation' => 'landscape', 'brand_color' => '#1d4ed8', 'logo_position' => 'left',
            'logo_size' => 9, 'show_name' => true, 'photo_shape' => 'rounded', 'grace_days' => 0, 'bleed' => false, 'terms' => self::DEFAULT_TERMS,
            'back' => true, 'fields' => [...self::FRONT_FIELDS, ...self::BACK_FIELDS], 'signer' => 0,
        ];
    }

    public static function for(?string $companyId, ?string $branchId): self
    {
        $raw = [];
        foreach (array_keys(self::defaults()) as $k) {
            $raw[$k] = Setting::lookup('cards.'.$k, null, $companyId, $branchId);
        }
        $raw['brand_color'] ??= Setting::lookup('billing.document_accent', null, $companyId, $branchId);

        return new self(self::clean($raw));
    }

    /** Unsaved form values (live preview). @param array<string, mixed> $values */
    public static function from(array $values): self
    {
        return new self(self::clean($values));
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
            'back' => ['required', 'boolean'], 'fields' => ['present', 'array'], 'fields.*' => [$in([...self::FRONT_FIELDS, ...self::BACK_FIELDS])],
            'signer' => ['required', 'integer', 'between:0,3'],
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
            'back' => $bool('back'), 'signer' => $int('signer', 0, 3),
            'fields' => is_array($raw['fields'] ?? null) ? array_values(array_intersect($d['fields'], $raw['fields'])) : $d['fields'],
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

    /** Is this detail printed? */
    public function shows(string $field): bool
    {
        return in_array($field, $this->values['fields'], true);
    }
}
