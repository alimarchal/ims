<?php

namespace App\Services\Students\Cards;

use App\Services\Pdf\PdfFactory;

/**
 * HTML (absolutely positioned, in mm) of one face of a student ID card. ISO/IEC 7810 ID-1 (CR80): 85.60 x 53.98 mm.
 * The same HTML is printed by mPDF (single card: offset = bleed, A4 sheet: offset = card position) and shown by the browser as the
 * live preview, so only simple boxes, images and one line of text per box are used; the coloured shapes are one SVG behind them.
 *
 * Designs: classic (colour header and footer), modern (curved colour with the photo on it), minimal (white, fine lines),
 * compact (colour panel with the photo). Black & white: no colour fills, light grey shapes with black lines, black text.
 */
final class CardFace
{
    public const W = 85.6;

    public const H = 53.98;

    private const LINE = 1.22;

    private string $html = '';

    private string $art = '';

    private readonly float $w;

    private readonly float $h;

    private readonly bool $bw;

    /** Brand colour, a darker one, a very light one, text on the brand colour, and the brand colour as text on white. */
    private readonly string $brand;

    private readonly string $dark;

    private readonly string $tint;

    private readonly string $onBrand;

    private readonly string $accent;

    private function __construct(private readonly array $c, private readonly CardSettings $s, private readonly float $ox, private readonly float $oy, private readonly float $bleed)
    {
        [$this->w, $this->h] = self::size($s);
        $this->bw = $s->bw();
        $b = (string) $s->brand_color;
        $this->brand = $this->bw ? '#ffffff' : $b;
        $this->dark = $this->bw ? '#ececec' : self::mix($b, '#000000', 0.28);
        $this->tint = $this->bw ? '#f3f3f3' : self::mix($b, '#ffffff', 0.9);
        $this->onBrand = ! $this->bw && self::contrast($b, '#ffffff') >= 3.5 ? '#ffffff' : '#111111';
        for ($a = $b, $i = 0; self::contrast($a, '#ffffff') < 5 && $i < 12; $i++) {
            $a = self::mix($a, '#000000', 0.12);
        }
        $this->accent = $this->bw ? '#000000' : $a;
    }

    /** @param array<string, mixed> $card from StudentCards::card() */
    public static function render(array $card, CardSettings $s, string $side, float $ox, float $oy, float $bleed = 0): string
    {
        $f = new self($card, $s, $ox, $oy, $bleed);
        $portrait = $s->orientation === 'portrait';
        match (true) {
            $side === 'back' => $f->back($portrait),
            $portrait => $f->portrait(),
            default => match ($s->design) {
                'modern' => $f->modern(),
                'minimal' => $f->minimal(),
                'compact' => $f->compact(),
                default => $f->classic(),
            },
        };

        return $f->background().$f->html;
    }

    /** @return array{0: float, 1: float} */
    public static function size(CardSettings $s): array
    {
        return $s->orientation === 'portrait' ? [self::H, self::W] : [self::W, self::H];
    }

    // ---- fronts -------------------------------------------------------------------------------------------------------------

    private function classic(): void
    {
        $this->rect(0, 0, $this->w, 14.6, $this->brand);
        $this->bw ?: $this->shape('M60 0 L85.6 0 L85.6 14.6 L50 14.6 Z', $this->dark, 0.45);
        $this->rect(0, 14.6, $this->w, 0.7, $this->bw ? '#000000' : $this->dark);
        $this->institute(4, 1.6, $this->w - 8, 11.4, $this->onBrand, ! $this->bw);
        $this->photo(4, 18.4, 21.6);
        $qr = $this->frontQr(65.6, 29.4);
        $this->details(29.4, 17.6, 52.2, 46.4, narrow: $qr ? 34.5 : null);
        $this->rect(0, 48.2, $this->w, 5.78, $this->brand);
        $this->bw && $this->rule(0, 48.2, $this->w);
        $this->text(4, 49.7, 40, 'STUDENT', 6.4, ['bold' => true, 'color' => $this->onBrand, 'spacing' => 1.4]);
        $this->validUntil(35.6, 49.7, 46, 'right', $this->onBrand);
    }

    private function modern(): void
    {
        $this->shape('M60 0 C49 17 70 34 57 53.98 L85.6 53.98 L85.6 0 Z', $this->dark);
        $this->shape('M64 0 C54 17 74 34 62 53.98 L85.6 53.98 L85.6 0 Z', $this->brand);
        $this->bw && $this->stroke('M60 0 C49 17 70 34 57 53.98');
        $this->institute(4, 3.6, 49, 10.4, '#111111', false);
        $this->photo(57.4, 7.6, 24.2);
        $qr = $this->frontQr(39.6, 33.2);
        $this->details(4, 15.8, 50, 46, narrow: $qr ? 34 : null);
        $this->text(62, $this->s->photo_shape === 'circle' ? 34 : 40.2, 20, 'STUDENT', 6.4, ['bold' => true, 'align' => 'center', 'color' => $this->onBrand, 'spacing' => 1.4]);
        $this->validUntil(4, 47.6, 50);
    }

    private function minimal(): void
    {
        $this->rect(0, 0, $this->w, 1.4, $this->bw ? '#000000' : $this->brand);
        $this->institute(4, 3.6, 60, 9.8, '#111111', false);
        $this->text(61.6, 7.2, 20, 'STUDENT', 6, ['bold' => true, 'align' => 'right', 'color' => $this->accent, 'spacing' => 1.4]);
        $this->rule(4, 14.8, $this->w - 8, 0.2);
        $this->photo(59.6, 17.6, 22);
        $qr = $this->frontQr(40.6, 29);
        $this->details(4, 16.4, 52, 45.4, narrow: $qr ? 34.5 : null);
        $this->validUntil(4, 47.8, 52);
    }

    private function compact(): void
    {
        $this->rect(0, 0, 29.6, $this->h, $this->brand);
        $this->bw ? $this->rule(29.6, 0, null, 0.3, $this->h) : $this->shape('M0 36 L29.6 27 L29.6 53.98 L0 53.98 Z', $this->dark, 0.45);
        $circle = $this->s->photo_shape === 'circle';
        $this->photo(3.8, $circle ? 6.6 : 4, 22);
        [$pt] = CardText::fit($this->c['admission_no'], 26, 8.4, 6, 1, true);
        $this->text(1.8, 35.2, 26, $this->c['admission_no'], $pt, ['bold' => true, 'align' => 'center', 'color' => $this->onBrand]);
        $this->text(1.8, 39.2, 26, 'STUDENT', 5.8, ['align' => 'center', 'color' => $this->onBrand, 'spacing' => 1.4]);
        $this->institute(33.4, 3.4, 48.2, 10.4, '#111111', false);
        $this->rule(33.4, 15, 48.2, 0.25);
        $qr = $this->frontQr(65.6, 29.6);
        $this->details(33.4, 16.2, 48.2, 46, admission: false, narrow: $qr ? 31 : null);
        $this->validUntil(33.4, 47.8, 48.2);
    }

    private function portrait(): void
    {
        $d = $this->s->design;
        $circle = $this->s->photo_shape === 'circle';
        $w = $this->w;
        if ($d === 'modern') {
            $this->shape('M0 0 L53.98 0 L53.98 23 C38 40 18 18 0 38 Z', $this->dark);
            $this->shape('M0 0 L53.98 0 L53.98 20 C38 36 18 15 0 34 Z', $this->brand);
            $this->bw && $this->stroke('M53.98 23 C38 40 18 18 0 38');
        } elseif ($d === 'minimal') {
            $this->rect(0, 0, $w, 1.4, $this->bw ? '#000000' : $this->brand);
            $this->rule(4, 17.6, $w - 8, 0.2);
        } elseif ($d === 'compact') {
            $this->rect(0, 35, $w, $this->h - 35, $this->brand);
            $this->bw ? $this->rule(0, 35, $w, 0.3) : $this->shape('M0 66 L53.98 52 L53.98 85.6 L0 85.6 Z', $this->dark, 0.45);
        } else {
            $this->shape('M0 0 L53.98 0 L53.98 27 C40 34 14 34 0 27 Z', $this->brand);
            $this->bw && $this->stroke('M53.98 27 C40 34 14 34 0 27');
            $this->rect(0, 80, $w, 5.6, $this->brand);
            $this->bw && $this->rule(0, 80, $w);
        }
        $filled = in_array($d, ['classic', 'modern'], true);
        $this->institute(4, $d === 'minimal' ? 3.4 : 3, $w - 8, 13, $filled ? $this->onBrand : '#111111', $filled && ! $this->bw);

        $pw = $circle ? 27 : 23.6;
        $left = $d === 'modern';
        $this->photo($left ? 4 : ($w - $pw) / 2, 19.2, $pw);
        if ($left) {
            $this->text(31, 42.6, 19, 'STUDENT', 6.2, ['bold' => true, 'align' => 'right', 'color' => $this->accent, 'spacing' => 1.4]);
        }
        $ink = $d === 'compact' ? $this->onBrand : null;
        $qr = $this->frontQr(4, 62);
        $this->details(4, 49.4, $w - 8, $d === 'classic' ? 79 : 78.4, $left ? 'left' : 'center', ink: $ink, qr: $qr);
        $foot = $d === 'classic' ? $this->onBrand : $ink;
        $fy = $d === 'classic' ? 81.3 : 80;
        $left || $this->text(4, $fy, 16, 'STUDENT', 6, ['bold' => true, 'color' => $foot ?? $this->accent, 'spacing' => 1]);
        $this->validUntil(4, $fy, $w - 8, $left ? 'left' : 'right', $foot);
    }

    // ---- backs --------------------------------------------------------------------------------------------------------------

    private function back(bool $portrait): void
    {
        $d = $this->s->design;
        $w = $this->w;
        $h = $this->h;
        if ($d === 'modern') {
            $this->shape(sprintf('M0 0 L%1$.2f 0 L%1$.2f 1.6 C%2$.2f 5 %3$.2f 0 0 3.4 Z', $w, $w * 0.66, $w * 0.33), $this->bw ? $this->dark : $this->brand);
        } elseif ($d === 'minimal') {
            $this->rect(0, 0, $w, 1.4, $this->bw ? '#000000' : $this->brand);
        } else {
            $this->rect(0, 0, $w, 2.4, $this->bw ? '#000000' : $this->brand);
            $this->rect(0, $h - 1.6, $w, 1.6, $this->bw ? '#000000' : $this->brand);
        }

        if ($portrait) {
            $y = $this->facts(5.2, $w - 8);
            $y = max($y + 0.8, 27);
            $this->qr(4, $y, 19);
            $this->text(4, $y + 19.2, 19, 'Scan to verify', CardText::MIN, ['align' => 'center']);
            $this->signature(26, $y + 11.4, $w - 30);
            $this->rule(4, $y + 22.8, $w - 8, 0.2);
            $this->returnTo(4, $y + 23.6, $w - 8, $h - 2.6);

            return;
        }
        $y = $this->facts(4.6, 54);
        $this->rule(4, $y + 0.4, 54, 0.2);
        $this->returnTo(4, $y + 1.2, 54, $h - 2.4);
        $this->qr(63.1, 5.4, 18.5);
        $this->text(61.4, 24.2, 21.9, 'Scan to verify', CardText::MIN, ['align' => 'center']);
        $this->signature(61.4, 41.4, 20.9);
    }

    /** Details of the back, in groups that each start on a new row. */
    private function facts(float $y, float $w): float
    {
        $groups = [
            [['CNIC', $this->field('cnic')], ['Blood group', $this->field('blood_group')]],
            [['Emergency contact', $this->field('emergency', 'emergency_name')], ['Emergency phone', $this->field('emergency', 'emergency_phone')]],
            [['Address', $this->field('address', 'student_address'), 2]],
            [['Issued', $this->c['issued']], ['Valid until', $this->c['valid_until']]],
        ];
        foreach ($groups as $rows) {
            $y = $this->rows($rows, 4, $y, $w);
        }

        return $y;
    }

    private function returnTo(float $x, float $y, float $w, float $max): void
    {
        $y = $this->text($x, $y, $w, 'If found, please return to', CardText::MIN, ['color' => $this->muted()]);
        $y = $this->para($x, $y, $w, $this->c['institute'], 6.6, 5.8, 2, ['bold' => true]);
        $y = $this->para($x, $y, $w, implode(' · ', array_filter([$this->c['address'], $this->c['phone']])), 5.8, CardText::MIN, 2) + 0.7;
        $step = CardText::MIN * CardText::MM * self::LINE;
        foreach (array_filter(array_map('trim', preg_split('/\R/', (string) $this->s->terms) ?: [])) as $rule) {
            $lines = CardText::wrap($rule, $w - 1.8, CardText::MIN);
            // a rule is printed whole or not at all
            if ($y + count($lines) * $step > $max) {
                break;
            }
            $this->text($x, $y, 1.6, '•', CardText::MIN);
            foreach ($lines as $l) {
                $y = $this->text($x + 1.8, $y, $w - 1.8, $l, CardText::MIN);
            }
        }
    }

    private function signature(float $x, float $y, float $w): void
    {
        $signer = $this->c['signer'];
        if ($signer && $signer['image']) {
            [$iw, $ih] = $this->contain($signer['ratio'], $w - 2, 9);
            $this->img($x + ($w - $iw) / 2, $y - $ih - 0.2, $iw, $ih, $signer['image']);
        }
        $this->rule($x, $y, $w, 0.2, null, '#000000');
        if ($signer) {
            $y = $this->para($x, $y + 0.4, $w, $signer['name'], 6, CardText::MIN, 1, ['bold' => true, 'align' => 'center']);
        }
        $this->para($x, $y + ($signer ? 0 : 0.6), $w, ($signer['title'] ?? '') ?: 'Authorised signature', CardText::MIN, CardText::MIN, 1, ['align' => 'center']);
    }

    // ---- blocks -------------------------------------------------------------------------------------------------------------

    /** Name, programme and the front fields, centred in the height between $y0 and $y1; the type gets smaller until everything fits. */
    private function details(float $x, float $y0, float $w, float $y1, string $align = 'left', bool $admission = true, ?string $ink = null, ?float $narrow = null, bool $qr = false): void
    {
        $rows = [
            ['Admission no.', $admission ? $this->c['admission_no'] : null], [$this->c['guardian_label'], $this->field('guardian')], ['Branch', $this->field('branch')],
        ];
        $flow = function (float $y, float $k) use ($x, $w, $y1, $align, $ink, $narrow, $qr, &$rows): float {
            $y = $this->para($x, $y, $w, $this->c['name'], 11.5 * $k, 7, 2, ['bold' => true, 'align' => $align, 'color' => $ink ?? $this->accent]);
            if ($program = $this->field('program')) {
                $y = $this->para($x, $y + 0.2, $narrow ?? $w, $program, 7.4 * $k, CardText::MIN, $narrow ? 3 : 2, ['align' => $align, 'color' => $ink ?? '#111111']);
            }
            // portrait front without a back: the QR (from y 62) stands beside the fields
            if ($qr) {
                $end = $this->rows($rows, $x + 19, 62, $w - 19, 'left', $ink, $k);

                return $y > 61.6 ? $y1 + 1 : $end;
            }

            return $this->rows($rows, $x, $y + 0.9 * $k, $narrow ?? $w, $align, $ink, $k);
        };
        $html = $this->html;
        // very long texts on a card printed on one side: as a last step the branch is left out, nothing may overlap
        foreach ([1, 0.94, 0.88, 0.82, 0.76, 0.75] as $k) {
            $this->html = $html;
            $rows = $k === 0.75 ? array_slice($rows, 0, 2) : $rows;
            $end = $flow($y0, $k);
            if ($end <= $y1) {
                break;
            }
        }
        if (! $qr && $end < $y1) {
            $this->html = $html;
            $flow($y0 + ($y1 - $end) / 2, $k);
        }
    }

    /**
     * Label over value; two short fields share one row, a long value takes the full width. Empty fields are left out.
     *
     * @param  list<array{0: string, 1: ?string, 2?: int}>  $rows
     */
    private function rows(array $rows, float $x, float $y, float $w, string $align = 'left', ?string $ink = null, float $k = 1): float
    {
        $rows = array_values(array_filter($rows, fn ($r) => $r[1] !== null && $r[1] !== ''));
        $half = ($w - 2) / 2;
        $short = fn (?array $r) => $r !== null && ! isset($r[2]) && CardText::width($r[1], 6.6, true) <= $half && CardText::width($r[0], CardText::MIN) <= $half;
        $cell = function (array $r, float $cx, float $cy, float $cw) use ($align, $ink, $k): float {
            $long = isset($r[2]);
            $cy = $this->text($cx, $cy, $cw, $r[0], CardText::MIN, ['align' => $align, 'color' => $ink ?? $this->muted()]);
            $lines = $r[2] ?? (CardText::width($r[1], CardText::MIN, true) > $cw ? 2 : 1);

            return $this->para($cx, $cy - 0.15, $cw, $r[1], ($long ? 6.2 : 7.2) * $k, CardText::MIN, $lines, ['bold' => ! $long, 'align' => $align, 'color' => $ink ?? '#111111']);
        };
        for ($i = 0; $i < count($rows); $i++) {
            if ($short($rows[$i]) && $short($rows[$i + 1] ?? null)) {
                $end = max($cell($rows[$i], $x, $y, $half), $cell($rows[$i + 1], $x + $half + 2, $y, $half));
                $i++;
            } else {
                $end = $cell($rows[$i], $x, $y, $w);
            }
            $y = $end + 0.4 * $k;
        }

        return $y;
    }

    /** Logo + institute name honouring position, size and show-name; without a logo the name is always printed. */
    private function institute(float $x, float $y, float $w, float $h, string $color, bool $tile): void
    {
        $pos = $this->s->logo_position;
        $logo = $this->c['logo'];
        $name = $this->s->show_name || ! $logo;
        $stack = $logo && $name && $pos === 'center' && $this->s->orientation === 'portrait';
        $pad = $tile ? 0.7 : 0;
        [$lw, $lh] = $logo ? $this->contain($this->c['logo_ratio'], $name && ! $stack ? $w * 0.4 : $w, min((float) $this->s->logo_size, $stack ? $h * 0.55 : $h) - 2 * $pad) : [0, 0];
        [$bw, $bh] = $logo ? [$lw + 2 * $pad, $lh + 2 * $pad] : [0, 0];
        $gap = $logo && $name && ! $stack ? 2 : 0;
        $tw = $stack ? $w : $w - $bw - $gap;
        [$pt, $lines] = $name ? CardText::fit($this->c['institute'], $tw, $stack ? 7.6 : 9.2, 6, 2, true) : [0, []];
        $lh1 = $pt * CardText::MM * 1.16;
        $th = count($lines) * $lh1;
        $used = $name ? min($tw, max(array_map(fn ($l) => CardText::width($l, $pt, true), $lines))) : 0;

        // left edge of the logo and of the text for each position
        $group = $bw + $gap + $used;
        [$lx, $tx, $align] = match (true) {
            $stack => [$x + ($w - $bw) / 2, $x, 'center'],
            $pos === 'right' => [$x + $w - $bw, $x, 'right'],
            $pos === 'center' => [$x + ($w - $group) / 2, $x + ($w - $group) / 2 + $bw + $gap, 'left'],
            default => [$x, $x + $bw + $gap, 'left'],
        };
        if ($pos === 'center' && ! $stack) {
            $tw = $used + 0.5;
        }
        $top = $stack ? $y + ($h - $bh - 0.6 - $th) / 2 : $y + ($h - $bh) / 2;
        if ($logo) {
            $tile && $this->round($lx, $top, $bw, $bh, 1, '#ffffff');
            $this->img($lx + $pad, $top + $pad, $lw, $lh, $logo);
        }
        $ty = $stack ? $top + $bh + 0.6 : $y + ($h - $th) / 2;
        foreach ($lines as $l) {
            $this->text($tx, $ty, $tw, $l, $pt, ['bold' => true, 'color' => $color, 'align' => $align]);
            $ty += $lh1;
        }
    }

    /** Photo in its frame, or the initials when there is no photo. */
    private function photo(float $x, float $y, float $w): void
    {
        $shape = $this->s->photo_shape;
        $h = $shape === 'circle' ? $w : $w * 1.25;
        $m = 0.7;
        $r = ['circle' => $w / 2, 'rounded' => $w * 0.11, 'rect' => 0][$shape];
        $line = $this->bw ? '#000000' : $this->brand;
        $this->round($x - $m, $y - $m, $w + 2 * $m, $h + 2 * $m, $r ? $r + $m : 0, '#ffffff', $line);
        if ($this->c['photo']) {
            $this->img($x, $y, $w, $h, $this->c['photo']);

            return;
        }
        $this->round($x, $y, $w, $h, $r, $this->tint);
        $pt = $w * 1.05;
        $this->text($x, $y + $h / 2 - $pt * CardText::MM * self::LINE / 2, $w, $this->c['initials'], $pt, ['bold' => true, 'align' => 'center', 'color' => $this->accent]);
    }

    /** The QR is on the back; a card printed on one side carries it on the front. */
    private function frontQr(float $x, float $y): bool
    {
        if ($this->s->back) {
            return false;
        }
        $this->qr($x, $y, 16);

        return true;
    }

    private function qr(float $x, float $y, float $size): void
    {
        $this->rect($x, $y, $size, $size, '#ffffff');
        $this->img($x, $y, $size, $size, $this->c['qr']);
    }

    private function validUntil(float $x, float $y, float $w, string $align = 'left', ?string $color = null): void
    {
        if ($this->c['valid_until']) {
            $this->text($x, $y, $w, 'Valid until '.$this->c['valid_until'], 6.6, ['bold' => true, 'align' => $align, 'color' => $color ?? '#111111']);
        }
    }

    // ---- primitives ---------------------------------------------------------------------------------------------------------

    /** The value of a field, or null when the institute switched it off. */
    private function field(string $field, ?string $key = null): ?string
    {
        return $this->s->shows($field) ? $this->c[$key ?? $field] : null;
    }

    private function muted(): string
    {
        return $this->bw ? '#000000' : '#55555a';
    }

    /** One line; returns the y below it. @param array{bold?: bool, color?: string, align?: string, spacing?: float} $o */
    private function text(float $x, float $y, float $w, string $text, float $pt, array $o = []): float
    {
        $urdu = CardText::urdu($text);
        $line = $pt * CardText::MM * self::LINE;
        $this->html .= sprintf('<div%s style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm; white-space: nowrap; font-family: %s; font-size: %.2fpt; line-height: %.2fmm; text-align: %s; color: %s;%s%s">%s</div>',
            $urdu ? ' dir="rtl"' : '', $this->ox + $x, $this->oy + $y, $w, $urdu ? PdfFactory::FONT_URDU : PdfFactory::FONT_SANS, $urdu ? $pt * 1.3 : $pt, $line,
            $o['align'] ?? 'left', $o['color'] ?? '#111111', ($o['bold'] ?? false) ? ' font-weight: bold;' : '',
            isset($o['spacing']) ? sprintf(' letter-spacing: %.1fpt;', $o['spacing']) : '', e($text));

        return $y + $line;
    }

    /** Text that shrinks from $max to $min and wraps to $lines lines; returns the y below it. */
    private function para(float $x, float $y, float $w, string $text, float $max, float $min, int $lines, array $o = []): float
    {
        [$pt, $out] = CardText::fit($text, $w, $max, $min, $lines, $o['bold'] ?? false);
        foreach ($out as $l) {
            $y = $this->text($x, $y, $w, $l, $pt, $o);
        }

        return $y;
    }

    private function img(float $x, float $y, float $w, float $h, string $src): void
    {
        $this->html .= sprintf('<div style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm; height: %.2fmm;"><img src="%s" alt="" style="width: %.2fmm; height: %.2fmm;" /></div>',
            $this->ox + $x, $this->oy + $y, $w, $h, $src, $w, $h);
    }

    /** Horizontal line, or a vertical one of $h mm. */
    private function rule(float $x, float $y, ?float $w, float $weight = 0.3, ?float $h = null, ?string $color = null): void
    {
        $this->rect($x, $y, $w ?? $weight, $h ?? $weight, $color ?? ($this->bw ? '#000000' : $this->accent));
    }

    /** A filled rectangle that runs into the bleed on the edges it touches. */
    private function rect(float $x, float $y, float $w, float $h, string $color): void
    {
        $b = $this->bleed;
        $x0 = $x <= 0 ? $x - $b : $x;
        $y0 = $y <= 0 ? $y - $b : $y;
        $x1 = $x + $w >= $this->w - 0.01 ? $x + $w + $b : $x + $w;
        $y1 = $y + $h >= $this->h - 0.01 ? $y + $h + $b : $y + $h;
        $this->art .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s"/>', $x0 + $b, $y0 + $b, $x1 - $x0, $y1 - $y0, $color);
    }

    private function round(float $x, float $y, float $w, float $h, float $r, string $fill, ?string $line = null): void
    {
        $this->art .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" rx="%.2f" ry="%.2f" fill="%s"%s/>', $x + $this->bleed, $y + $this->bleed, $w, $h, $r, $r, $fill,
            $line ? sprintf(' stroke="%s" stroke-width="0.25"', $line) : '');
    }

    /** A filled path in card mm; points on the card edge are moved into the bleed. */
    private function shape(string $path, string $color, float $opacity = 1): void
    {
        $this->art .= sprintf('<path d="%s" fill="%s"%s/>', $this->path($path), $color, $opacity < 1 ? sprintf(' fill-opacity="%.2f"', $opacity) : '');
    }

    private function stroke(string $path): void
    {
        $this->art .= sprintf('<path d="%s" fill="none" stroke="#000000" stroke-width="0.3"/>', $this->path($path));
    }

    private function path(string $path): string
    {
        $b = $this->bleed;

        return (string) preg_replace_callback('/(-?[\d.]+) (-?[\d.]+)/', function ($m) use ($b) {
            $at = fn (float $v, float $max) => $v <= 0 ? 0 : ($v >= $max - 0.01 ? $max + 2 * $b : $v + $b);

            return sprintf('%.2f %.2f', $at((float) $m[1], $this->w), $at((float) $m[2], $this->h));
        }, $path);
    }

    private function background(): string
    {
        $b = $this->bleed;
        [$w, $h] = [$this->w + 2 * $b, $this->h + 2 * $b];
        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%1$.2fmm" height="%2$.2fmm" viewBox="0 0 %1$.2f %2$.2f">%3$s</svg>', $w, $h, $this->art);

        return sprintf('<div style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm; height: %.2fmm;"><img src="data:image/svg+xml;base64,%s" alt="" style="width: %.2fmm; height: %.2fmm;" /></div>',
            $this->ox - $b, $this->oy - $b, $w, $h, base64_encode($svg), $w, $h);
    }

    /** Largest size with this width / height ratio inside the box. @return array{0: float, 1: float} */
    private function contain(float $ratio, float $w, float $h): array
    {
        return $ratio > $w / $h ? [$w, $w / $ratio] : [$h * $ratio, $h];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private static function mix(string $a, string $b, float $share): string
    {
        return '#'.implode('', array_map(fn ($x, $y) => sprintf('%02x', (int) round($x + ($y - $x) * $share)), self::rgb($a), self::rgb($b)));
    }

    /** WCAG contrast ratio. */
    private static function contrast(string $a, string $b): float
    {
        $l = fn (string $hex) => array_sum(array_map(fn ($v, $k) => $k * (($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4), self::rgb($hex), [0.2126, 0.7152, 0.0722]));
        [$x, $y] = [$l($a), $l($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
