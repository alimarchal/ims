<?php

namespace App\Services\Students\Cards;

use Illuminate\Support\Str;

/**
 * HTML (absolutely positioned, in mm) of one face of a student ID card for mPDF. ISO/IEC 7810 ID-1: 85.60 x 53.98 mm.
 * Works for a single card page (offset = bleed) and for A4 sheets (offset = card position on the sheet).
 *
 * Designs: classic (brand band on top), modern (side bar, photo right), minimal (no fills, hairlines), compact (photo column on
 * the left). Black & white mode turns every fill to white and every accent to black, so laser prints stay crisp.
 */
final class CardFace
{
    public const W = 85.6;

    public const H = 53.98;

    private string $html = '';

    private function __construct(private readonly array $c, private readonly CardSettings $s, private readonly float $ox, private readonly float $oy, private readonly float $bleed) {}

    /** @param array<string, mixed> $card from StudentCards::card() */
    public static function render(array $card, CardSettings $s, string $side, float $ox, float $oy, float $bleed = 0): string
    {
        $f = new self($card, $s, $ox, $oy, $bleed);
        $portrait = $s->orientation === 'portrait';
        match (true) {
            $side === 'back' && $portrait => $f->backPortrait(),
            $side === 'back' => $f->back(),
            $portrait => $f->frontPortrait(),
            default => match ($s->design) {
                'modern' => $f->modern(),
                'minimal' => $f->minimal(),
                'compact' => $f->compact(),
                default => $f->classic(),
            },
        };

        return $f->html;
    }

    public static function size(CardSettings $s): array
    {
        return $s->orientation === 'portrait' ? [self::H, self::W] : [self::W, self::H];
    }

    // ---- primitives -------------------------------------------------------------------------------------------------------

    private function box(float $x, float $y, float $w, ?float $h, string $style, string $inner = ''): void
    {
        $this->html .= sprintf('<div style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm;%s %s">%s</div>',
            $this->ox + $x, $this->oy + $y, $w, $h !== null ? sprintf(' height: %.2fmm;', $h) : '', $style, $inner);
    }

    /** A filled rectangle that runs into the bleed on the edges it touches. */
    private function fill(float $x, float $y, float $w, float $h, string $color): void
    {
        [$cw, $ch] = self::size($this->s);
        $b = $this->bleed;
        $x0 = $x <= 0 ? $x - $b : $x;
        $y0 = $y <= 0 ? $y - $b : $y;
        $x1 = $x + $w >= $cw ? $x + $w + $b : $x + $w;
        $y1 = $y + $h >= $ch ? $y + $h + $b : $y + $h;
        $this->box($x0, $y0, $x1 - $x0, $y1 - $y0, 'background-color: '.$color.';');
    }

    private function text(float $x, float $y, float $w, string $text, float $pt, string $extra = ''): void
    {
        $this->box($x, $y, $w, null, sprintf('font-size: %.1fpt; line-height: 1.15;%s', $pt, $extra ? ' '.$extra : ''), e($text));
    }

    private function img(float $x, float $y, float $w, float $h, ?string $src, string $placeholder = ''): void
    {
        if ($src) {
            $this->html .= sprintf('<div style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm; height: %.2fmm;"><img src="%s" style="width: %.2fmm; height: %.2fmm;" /></div>',
                $this->ox + $x, $this->oy + $y, $w, $h, $src, $w, $h);
        } elseif ($placeholder !== '') {
            $this->box($x, $y, $w, $h, 'border: 0.2mm solid #000; text-align: center; font-size: 5pt; color: #555;', '<br />'.e($placeholder));
        }
    }

    private function photo(float $x, float $y, float $w): void
    {
        $circle = $this->s->photo_shape === 'circle';
        $h = $circle ? $w : $w * 1.25;
        $this->img($x, $y, $w, $h, $this->c['photo'], 'PHOTO');
    }

    private function qr(float $x, float $y, float $size): void
    {
        $this->img($x, $y, $size, $size, $this->c['qr']);
    }

    /** Logo + institute name honouring logo position / size / show-name, centred vertically in the given area. */
    private function brand(float $x, float $y, float $w, float $h, string $color): void
    {
        $size = min((float) $this->s->logo_size, $h);
        $logo = $this->c['logo'] ? sprintf('<img src="%s" style="height: %.1fmm; vertical-align: middle;" />', $this->c['logo'], $size) : '';
        $pt = $size >= 10 ? 7.2 : 7.8;
        $label = Str::limit($this->c['institute'], 60);
        $name = $this->s->show_name ? sprintf('<span style="font-size: %.1fpt; font-weight: bold; color: %s; vertical-align: middle;">%s%s</span>',
            $pt, $color, $logo !== '' ? '&nbsp;' : '', e($label)) : '';
        $textW = $w - ($logo !== '' ? $size * 1.6 : 0);
        $lines = $name === '' ? 0 : max(1, (int) ceil(mb_strlen($label) * $pt * 0.2 / max(10, $textW)));
        $content = max($logo !== '' ? $size : 0, $lines * $pt * 0.42);
        $align = ['left' => 'left', 'center' => 'center', 'right' => 'right'][$this->s->logo_position];
        $this->box($x, $y + max(0, ($h - $content) / 2), $w, null, 'text-align: '.$align.'; line-height: 1.1;', $logo.$name);
    }

    /** Characters that fit on one line of $w mm at $pt (bold sans, conservative). */
    private static function fit(float $w, float $pt): int
    {
        return max(8, (int) floor($w / ($pt * 0.205)));
    }

    private function field(float $x, float $y, float $w, string $label, string $value, float $pt = 7.2, bool $bold = true, string $color = '#000'): float
    {
        $this->text($x, $y, $w, Str::upper($label), 4.6, 'color: #444; letter-spacing: 0.2pt;');
        $this->text($x, $y + 1.9, $w, Str::limit($value, self::fit($w, $pt) - 1), $pt, ($bold ? 'font-weight: bold; ' : '').'color: '.$color.';');

        return $y + 1.9 + $pt * 0.42 + 0.9;
    }

    private function validity(float $x, float $y, float $w, string $align = 'left'): void
    {
        $this->box($x, $y, $w, null, 'font-size: 5.2pt; line-height: 1.2; text-align: '.$align.';',
            'Issued <b>'.e($this->c['issued']).'</b> &nbsp; Valid until <b style="font-size: 6.2pt;">'.e($this->c['valid_until'] ?? '—').'</b>');
    }

    // ---- landscape fronts ---------------------------------------------------------------------------------------------------

    private function classic(): void
    {
        $ink = $this->s->ink();
        $bw = $this->s->bw();
        if ($bw) {
            $this->box(0, 12.2, self::W, 0.01, 'border-top: 0.35mm solid #000;');
        } else {
            $this->fill(0, 0, self::W, 12.2, $ink);
        }
        $this->brand(3.2, 1.5, 62, 9.2, $bw ? '#000' : '#fff');
        if ($this->s->logo_position !== 'right') {
            $this->text(63, 4.3, 19.5, 'STUDENT ID', 5.6, 'text-align: right; font-weight: bold; letter-spacing: 0.8pt; color: '.($bw ? '#000' : '#fff').';');
        }
        $this->photo(3.4, 15, 19.5);
        $y = $this->field(25.5, 14.6, 38, 'Name', $this->c['name'], 8.2);
        $y = $this->field(25.5, $y, 38, 'Admission no.', $this->c['admission_no'], 7.2, true, $ink);
        $y = $this->field(25.5, $y, 38, 'Programme', $this->c['program'] ?? '—', 6.6);
        $this->field(25.5, $y, 38, 'Branch', $this->c['branch'], 6.4, false);
        $this->qr(66.6, 14.8, 15.4);
        $this->text(64.5, 30.8, 19.5, $this->c['blood_group'] ? 'Blood '.$this->c['blood_group'] : '', 5.4, 'text-align: center; font-weight: bold;');
        $this->box(3.4, 45.8, self::W - 6.8, 0.01, 'border-top: 0.25mm solid '.($bw ? '#000' : $ink).';');
        $this->validity(3.4, 46.7, 52);
        $this->text(55, 46.9, 27.2, $this->c['phone'], 5.2, 'text-align: right;');
        if (! $bw) {
            $this->fill(0, self::H - 1.6, self::W, 1.6, $ink);
        }
    }

    private function modern(): void
    {
        $ink = $this->s->ink();
        $this->fill(0, 0, 6.5, self::H, $ink);
        $this->text(0.2, 20, 6, 'ID', 9, 'font-weight: bold; color: #fff; text-align: center;');
        $this->brand(9.5, 2.2, 50, 8.5, '#000');
        $this->box(9.5, 11.6, 50, 0.01, 'border-top: 0.25mm solid '.$ink.';');
        $this->text(9.5, 13.4, 50, Str::limit($this->c['name'], self::fit(50, 10.2)), 10.2, 'font-weight: bold; color: '.$ink.';');
        $y = $this->field(9.5, 19.6, 50, 'Admission no.', $this->c['admission_no'], 7.4);
        $y = $this->field(9.5, $y, 50, 'Programme', $this->c['program'] ?? '—', 6.6);
        $this->field(9.5, $y, 50, 'Branch', $this->c['branch'].($this->c['blood_group'] ? ' · Blood '.$this->c['blood_group'] : ''), 6.4, false);
        $this->photo(62.5, 3, 20);
        $this->qr(71.2, 40.6, 11.6);
        $this->validity(9.5, 47.4, 58);
    }

    private function minimal(): void
    {
        $this->box(0.6, 0.6, self::W - 1.2, self::H - 1.2, 'border: 0.2mm solid #000;');
        $this->brand(3, 2.2, self::W - 6, 8, '#000');
        $this->box(3, 11.2, self::W - 6, 0.01, 'border-top: 0.2mm solid #000;');
        $this->photo(3.4, 14, 18);
        $y = $this->field(24.2, 13.6, 40, 'Name', $this->c['name'], 8);
        $y = $this->field(24.2, $y, 40, 'Admission no.', $this->c['admission_no'], 7.2);
        $y = $this->field(24.2, $y, 40, 'Programme', $this->c['program'] ?? '—', 6.6);
        $this->field(24.2, $y, 40, 'Branch', $this->c['branch'], 6.4, false);
        $this->qr(67.8, 14, 14.4);
        $this->text(64.5, 29.2, 20.5, 'STUDENT', 5.4, 'text-align: center; letter-spacing: 1pt; font-weight: bold;');
        $this->validity(3.4, 47.2, 79, 'left');
    }

    private function compact(): void
    {
        $ink = $this->s->ink();
        $bw = $this->s->bw();
        if ($bw) {
            $this->box(26, 2, 0.01, self::H - 4, 'border-left: 0.3mm solid #000;');
        } else {
            $this->fill(0, 0, 26, self::H, $ink);
        }
        $this->photo(3, 3.5, 20);
        $this->text(1, 30.2, 24, $this->c['admission_no'], 7.4, 'text-align: center; font-weight: bold; color: '.($bw ? '#000' : '#fff').';');
        $this->text(1, 34, 24, $this->c['blood_group'] ? 'Blood '.$this->c['blood_group'] : '', 5.6, 'text-align: center; color: '.($bw ? '#000' : '#fff').';');
        $this->qr(5.5, 38.2, 15);
        $this->brand(29, 2.2, 53.6, 8, '#000');
        $this->box(29, 11.2, 53.6, 0.01, 'border-top: 0.25mm solid '.$ink.';');
        $y = $this->field(29, 13.2, 53, 'Name', $this->c['name'], 9);
        $y = $this->field(29, $y, 53, 'Programme', $this->c['program'] ?? '—', 6.8);
        $y = $this->field(29, $y, 53, 'Branch', $this->c['branch'], 6.4, false);
        $this->field(29, $y, 53, 'Guardian', $this->c['guardian'] ?? '—', 6.4, false);
        $this->validity(29, 47.6, 53.6);
    }

    // ---- portrait front ------------------------------------------------------------------------------------------------------

    private function frontPortrait(): void
    {
        [$w, $h] = [self::H, self::W];
        $ink = $this->s->ink();
        $bw = $this->s->bw() || $this->s->design === 'minimal';
        $band = $this->s->design !== 'minimal' && ! $this->s->bw();
        if ($this->s->design === 'minimal') {
            $this->box(0.6, 0.6, $w - 1.2, $h - 1.2, 'border: 0.2mm solid #000;');
        }
        if ($band && $this->s->design === 'modern') {
            $this->fill(0, 0, 4, $h, $ink);
        } elseif ($band) {
            $this->fill(0, 0, $w, 15.5, $ink);
        } else {
            $this->box(3, 15.5, $w - 6, 0.01, 'border-top: 0.3mm solid #000;');
        }
        $onBand = $band && $this->s->design !== 'modern';
        $this->brand(3.5, 2, $w - 7, 11.5, $onBand ? '#fff' : '#000');
        $pw = $this->s->photo_shape === 'circle' ? 24 : 23;
        $this->photo(($w - $pw) / 2, 18.5, $pw);
        $top = 18.5 + ($this->s->photo_shape === 'circle' ? $pw : $pw * 1.25) + 2;
        $this->text(3, $top, $w - 6, Str::limit($this->c['name'], self::fit($w - 6, 9.2)), 9.2, 'font-weight: bold; text-align: center; color: '.($bw ? '#000' : $ink).';');
        $this->text(3, $top + 5, $w - 6, $this->c['admission_no'], 7.6, 'font-weight: bold; text-align: center;');
        $this->text(3, $top + 9, $w - 6, Str::limit($this->c['program'] ?? '', self::fit($w - 6, 6.4)), 6.4, 'text-align: center;');
        $this->text(3, $top + 12.4, $w - 6, $this->c['branch'].($this->c['blood_group'] ? ' · Blood '.$this->c['blood_group'] : ''), 5.6, 'text-align: center; color: #333;');
        $this->qr(3.5, $h - 17.5, 14);
        $this->box(19.5, $h - 15.8, $w - 23, null, 'font-size: 5.4pt; line-height: 1.35;',
            'STUDENT ID<br />Issued <b>'.e($this->c['issued']).'</b><br />Valid until <b style="font-size: 6.6pt;">'.e($this->c['valid_until'] ?? '—').'</b>');
        if ($band && $this->s->design !== 'modern') {
            $this->fill(0, $h - 1.6, $w, 1.6, $ink);
        }
    }

    // ---- backs --------------------------------------------------------------------------------------------------------------

    private function terms(): string
    {
        return collect(preg_split('/\R/', (string) $this->s->terms))->map(fn ($l) => trim($l))->filter()->take(5)
            ->map(fn ($l) => '&bull; '.e(Str::limit($l, 110)))->implode('<br />');
    }

    private function back(): void
    {
        $ink = $this->s->ink();
        if (! $this->s->bw()) {
            $this->fill(0, 0, self::W, 2.2, $ink);
        }
        $this->text(3.4, 4, 60, 'TERMS OF USE', 5.6, 'font-weight: bold; letter-spacing: 0.6pt;');
        $this->box(3.4, 7, 60, 17, 'font-size: 5.1pt; line-height: 1.28;', $this->terms());
        $this->qr(66.4, 4, 16);
        $this->text(64, 20.4, 21, 'Scan to verify', 4.8, 'text-align: center;');
        $this->box(3.4, 25.2, 79, 0.01, 'border-top: 0.2mm solid #000;');
        $this->text(3.4, 26.4, 44, 'IN EMERGENCY CONTACT', 4.8, 'color: #444; letter-spacing: 0.3pt;');
        $this->text(3.4, 28.6, 44, Str::limit(($this->c['emergency_name'] ?? '').' '.($this->c['emergency_phone'] ?? ''), 46), 6.8, 'font-weight: bold;');
        $this->text(3.4, 33.2, 44, 'IF FOUND, PLEASE RETURN TO', 4.8, 'color: #444; letter-spacing: 0.3pt;');
        $this->box(3.4, 35.4, 50, null, 'font-size: 5.4pt; line-height: 1.25;',
            '<b>'.e(Str::limit($this->c['institute'], 60)).'</b><br />'.e(Str::limit($this->c['address'], 90)).'<br />'.e($this->c['phone']));
        $this->box(58, 45.8, 24.2, 0.01, 'border-top: 0.25mm solid #000;');
        $this->text(58, 46.5, 24.2, 'Authorised signature', 4.8, 'text-align: center;');
    }

    private function backPortrait(): void
    {
        [$w, $h] = [self::H, self::W];
        if (! $this->s->bw() && $this->s->design !== 'minimal') {
            $this->fill(0, 0, $w, 2.2, $this->s->ink());
        }
        $this->text(3.5, 4.5, $w - 7, 'TERMS OF USE', 5.6, 'font-weight: bold; letter-spacing: 0.6pt;');
        $this->box(3.5, 7.8, $w - 7, 24, 'font-size: 5.1pt; line-height: 1.3;', $this->terms());
        $this->text(3.5, 33, $w - 7, 'IN EMERGENCY CONTACT', 4.8, 'color: #444;');
        $this->text(3.5, 35.3, $w - 7, Str::limit(($this->c['emergency_name'] ?? '').' '.($this->c['emergency_phone'] ?? ''), 40), 6.6, 'font-weight: bold;');
        $this->text(3.5, 40.5, $w - 7, 'IF FOUND, PLEASE RETURN TO', 4.8, 'color: #444;');
        $this->box(3.5, 42.8, $w - 7, null, 'font-size: 5.3pt; line-height: 1.25;',
            '<b>'.e(Str::limit($this->c['institute'], 60)).'</b><br />'.e(Str::limit($this->c['address'], 90)).'<br />'.e($this->c['phone']));
        $this->qr(($w - 18) / 2, 57, 18);
        $this->box(10, $h - 8.5, $w - 20, 0.01, 'border-top: 0.25mm solid #000;');
        $this->text(10, $h - 7.8, $w - 20, 'Authorised signature', 4.8, 'text-align: center;');
    }
}
