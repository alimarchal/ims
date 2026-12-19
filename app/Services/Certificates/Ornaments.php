<?php

namespace App\Services\Certificates;

/** Small generated SVG decorations (data-URI ready). Plain shapes only, so mPDF renders them identically everywhere. */
final class Ornaments
{
    public static function uri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Scalloped rosette seal placeholder with a star: shown where the institute's physical stamp goes. */
    public static function seal(string $outer, string $inner, string $paper = '#ffffff'): string
    {
        $pts = [];
        for ($i = 0; $i < 72; $i++) {
            $r = $i % 2 === 0 ? 48 : 44.5;
            $a = deg2rad($i * 5);
            $pts[] = round(50 + $r * cos($a), 2).','.round(50 + $r * sin($a), 2);
        }
        $star = [];
        for ($i = 0; $i < 10; $i++) {
            $r = $i % 2 === 0 ? 20 : 8.5;
            $a = deg2rad(-90 + $i * 36);
            $star[] = round(50 + $r * cos($a), 2).','.round(50 + $r * sin($a), 2);
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100">'
            .'<polygon points="'.implode(' ', $pts).'" fill="'.$outer.'"/>'
            .'<circle cx="50" cy="50" r="40" fill="'.$paper.'" fill-opacity="0.0" stroke="'.$paper.'" stroke-width="1.2"/>'
            .'<circle cx="50" cy="50" r="35" fill="none" stroke="'.$inner.'" stroke-width="0.8" stroke-dasharray="1.6 1.6"/>'
            .'<polygon points="'.implode(' ', $star).'" fill="'.$paper.'"/>'
            .'</svg>';
    }

    /** Corner ornament; $corner is tl|tr|bl|br. */
    public static function corner(string $c1, string $c2, string $corner = 'tl', string $style = 'filigree'): string
    {
        $flip = match ($corner) {
            'tr' => 'translate(100,0) scale(-1,1)',
            'bl' => 'translate(0,100) scale(1,-1)',
            'br' => 'translate(100,100) scale(-1,-1)',
            default => '',
        };

        $inner = match ($style) {
            'bracket' => '<path d="M4 96 V4 H96" fill="none" stroke="'.$c1.'" stroke-width="3"/>'
                .'<path d="M12 96 V12 H96" fill="none" stroke="'.$c2.'" stroke-width="1"/>',
            'floral' => '<path d="M4 96 V4 H96" fill="none" stroke="'.$c1.'" stroke-width="2.4"/>'
                .'<path d="M12 60 Q12 12 60 12" fill="none" stroke="'.$c2.'" stroke-width="1.4"/>'
                .'<circle cx="12" cy="12" r="7" fill="'.$c1.'"/><circle cx="12" cy="12" r="3" fill="#ffffff"/>'
                .'<circle cx="34" cy="12" r="2.2" fill="'.$c2.'"/><circle cx="12" cy="34" r="2.2" fill="'.$c2.'"/>'
                .'<circle cx="52" cy="12" r="1.6" fill="'.$c1.'"/><circle cx="12" cy="52" r="1.6" fill="'.$c1.'"/>',
            default => '<path d="M4 96 V4 H96" fill="none" stroke="'.$c1.'" stroke-width="2.6"/>'
                .'<path d="M11 96 V11 H96" fill="none" stroke="'.$c2.'" stroke-width="0.9"/>'
                .'<path d="M20 20 Q20 56 56 56 Q56 20 20 20 Z" fill="none" stroke="'.$c1.'" stroke-width="1.2"/>'
                .'<polygon points="11,3 17,11 11,19 5,11" fill="'.$c1.'"/>'
                .'<circle cx="38" cy="38" r="3" fill="'.$c2.'"/>',
        };

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100"><g transform="'.$flip.'">'.$inner.'</g></svg>';
    }

    /** Thin rule with a centred diamond. */
    public static function divider(string $c1, string $c2): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 20" width="400" height="20">'
            .'<line x1="0" y1="10" x2="172" y2="10" stroke="'.$c1.'" stroke-width="1.4"/>'
            .'<line x1="228" y1="10" x2="400" y2="10" stroke="'.$c1.'" stroke-width="1.4"/>'
            .'<polygon points="200,2 210,10 200,18 190,10" fill="'.$c2.'"/>'
            .'<polygon points="178,10 183,6 188,10 183,14" fill="'.$c1.'"/>'
            .'<polygon points="212,10 217,6 222,10 217,14" fill="'.$c1.'"/>'
            .'</svg>';
    }

    /** Repeating diamond/guilloche-like band for borders (1000 x 24 units). */
    public static function band(string $c1, string $c2): string
    {
        $s = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 24" width="1000" height="24">'
            .'<rect x="0" y="0" width="1000" height="3" fill="'.$c1.'"/><rect x="0" y="21" width="1000" height="3" fill="'.$c1.'"/>';
        for ($i = 0; $i < 50; $i++) {
            $x = 10 + $i * 20;
            $s .= '<polygon points="'.$x.',12 '.($x + 8).',5 '.($x + 16).',12 '.($x + 8).',19" fill="'.($i % 2 ? $c2 : $c1).'"/>';
        }

        return $s.'</svg>';
    }

    /** Achievement medal: ribbon tails + disc with star. */
    public static function medal(string $c1, string $c2): string
    {
        $star = [];
        for ($i = 0; $i < 10; $i++) {
            $r = $i % 2 === 0 ? 17 : 7.5;
            $a = deg2rad(-90 + $i * 36);
            $star[] = round(50 + $r * cos($a), 2).','.round(62 + $r * sin($a), 2);
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 130" width="100" height="130">'
            .'<polygon points="28,0 50,40 40,60 14,18" fill="'.$c2.'"/><polygon points="72,0 50,40 60,60 86,18" fill="'.$c1.'"/>'
            .'<circle cx="50" cy="75" r="30" fill="'.$c1.'"/><circle cx="50" cy="75" r="25" fill="none" stroke="#ffffff" stroke-width="1.5"/>'
            .'<polygon points="'.implode(' ', array_map(fn ($p) => explode(',', $p)[0].','.(explode(',', $p)[1] + 13), $star)).'" fill="#ffffff"/>'
            .'</svg>';
    }

    /** Large faint watermark ring used behind the text of some designs. */
    public static function watermark(string $color): string
    {
        $s = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" width="200" height="200">';
        foreach ([95, 80, 66, 52] as $i => $r) {
            $s .= '<circle cx="100" cy="100" r="'.$r.'" fill="none" stroke="'.$color.'" stroke-width="'.($i === 0 ? 3 : 1).'"'.($i === 2 ? ' stroke-dasharray="3 3"' : '').'/>';
        }
        $star = [];
        for ($i = 0; $i < 16; $i++) {
            $r = $i % 2 === 0 ? 46 : 18;
            $a = deg2rad(-90 + $i * 22.5);
            $star[] = round(100 + $r * cos($a), 2).','.round(100 + $r * sin($a), 2);
        }

        return $s.'<polygon points="'.implode(' ', $star).'" fill="none" stroke="'.$color.'" stroke-width="1.2"/></svg>';
    }

    /** Solid vertical ribbon banner with a V-cut bottom (achievement template). */
    public static function ribbon(string $c1): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 160" width="100" height="160">'
            .'<polygon points="0,0 100,0 100,160 50,130 0,160" fill="'.$c1.'"/></svg>';
    }

    /**
     * Guilloche-style security ring (units = mm, viewBox = $w x $h): interlaced sine bands along the four edges of a rectangle, about
     * 3 mm wide, pure vector hairlines (0.09-0.11 mm). Hard to reproduce on a photocopy because the hairlines merge into a grey tone.
     */
    public static function guilloche(float $w, float $h, string $c1, string $c2, float $band = 3.0): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'">';
        $waves = [[0.0, 2.6, $c1, 0.11], [M_PI, 2.6, $c1, 0.11], [M_PI / 2, 1.7, $c2, 0.09], [-M_PI / 2, 1.7, $c2, 0.09]];
        $edges = [
            [0.0, $band / 2, $w, true],
            [0.0, $h - $band / 2, $w, true],
            [$band / 2, 0.0, $h, false],
            [$w - $band / 2, 0.0, $h, false],
        ];

        foreach ($edges as [$x0, $y0, $len, $horizontal]) {
            foreach ($waves as [$phase, $period, $color, $sw]) {
                $pts = [];
                $steps = (int) ceil($len / 0.35);

                for ($i = 0; $i <= $steps; $i++) {
                    $u = $len * $i / $steps;
                    $off = sin($u / $period * 2 * M_PI + $phase) * ($band / 2 - 0.12);
                    $pts[] = $horizontal ? round($x0 + $u, 2).','.round($y0 + $off, 2) : round($x0 + $off, 2).','.round($y0 + $u, 2);
                }

                $svg .= '<polyline points="'.implode(' ', $pts).'" fill="none" stroke="'.$color.'" stroke-width="'.$sw.'" stroke-linejoin="round"/>';
            }
        }

        $svg .= '<rect x="0.05" y="0.05" width="'.($w - 0.1).'" height="'.($h - 0.1).'" fill="none" stroke="'.$c2.'" stroke-width="0.12"/>'
            .'<rect x="'.$band.'" y="'.$band.'" width="'.($w - 2 * $band).'" height="'.($h - 2 * $band).'" fill="none" stroke="'.$c2.'" stroke-width="0.12"/>';

        return $svg.'</svg>';
    }
}
