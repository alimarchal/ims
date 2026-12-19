<?php

namespace App\Services\Certificates;

/**
 * Print-quality image preparation (GD). Logos, seals and signatures are re-encoded losslessly (PNG, alpha kept) and are never
 * downscaled below 1600 px on the long side; photos are cropped to the slot's aspect ratio (face-safe: biased to the upper part
 * of the picture where a face sits), optionally masked to a circle, converted to grey for black and white prints and encoded at
 * JPEG quality 95 (rectangles) or PNG (circles). Results are data URIs, so the PDF embeds the pixels as they are.
 */
final class AssetPrep
{
    public const MAX_SIDE = 1600;

    /** @var array<string, ?string> */
    private static array $cache = [];

    public static function available(): bool
    {
        return extension_loaded('gd');
    }

    /** Logo, seal or signature: lossless, alpha kept, optionally grey. */
    public static function flat(?string $path, bool $grey = false): ?string
    {
        if (! self::readable($path)) {
            return null;
        }

        $key = 'f|'.$path.'|'.filemtime($path).'|'.(int) $grey;

        return self::$cache[$key] ??= self::flatBuild($path, $grey);
    }

    /**
     * Photo cropped to $ratio (width / height).
     *
     * @param  'circle'|'rect'  $shape
     */
    public static function photo(?string $path, float $ratio, string $shape = 'rect', bool $grey = false, int $targetW = 700): ?string
    {
        if (! self::readable($path)) {
            return null;
        }

        $key = 'p|'.$path.'|'.filemtime($path).'|'.round($ratio, 3).$shape.(int) $grey.$targetW;

        return self::$cache[$key] ??= self::photoBuild($path, $ratio, $shape, $grey, $targetW);
    }

    private static function readable(?string $path): bool
    {
        return $path !== null && $path !== '' && ! str_contains($path, '://') && is_file($path) && is_readable($path) && filesize($path) <= 12_000_000;
    }

    private static function load(string $path): ?\GdImage
    {
        if (! self::available()) {
            return null;
        }

        $raw = @file_get_contents($path);

        if ($raw === false || str_starts_with(ltrim($raw), '<')) {
            return null; // not a raster (SVG is handled by the caller as-is)
        }

        $img = @imagecreatefromstring($raw);

        return $img instanceof \GdImage ? $img : null;
    }

    private static function flatBuild(string $path, bool $grey): ?string
    {
        $raw = (string) file_get_contents($path);

        if (str_starts_with(ltrim($raw), '<')) {
            return 'data:image/svg+xml;base64,'.base64_encode($raw);
        }

        $img = self::load($path);

        if ($img === null) {
            return CertificateContext::imageUri($path);
        }

        $img = self::limit($img, self::MAX_SIDE);
        imagealphablending($img, false);
        imagesavealpha($img, true);

        if ($grey) {
            imagefilter($img, IMG_FILTER_GRAYSCALE);
        }

        return self::png($img);
    }

    private static function photoBuild(string $path, float $ratio, string $shape, bool $grey, int $targetW): ?string
    {
        $src = self::load($path);

        if ($src === null) {
            return CertificateContext::imageUri($path);
        }

        $ratio = $shape === 'circle' ? 1.0 : max(0.4, min(2.0, $ratio));
        $w = imagesx($src);
        $h = imagesy($src);
        // largest crop of the wanted ratio; vertically anchored at ~22% from the top (head and shoulders), centred horizontally
        $cw = $w;
        $ch = (int) round($w / $ratio);

        if ($ch > $h) {
            $ch = $h;
            $cw = (int) round($h * $ratio);
        }

        $cx = (int) max(0, round(($w - $cw) / 2));
        $cy = (int) max(0, min($h - $ch, round(($h - $ch) * 0.22)));

        $outW = min($targetW, $cw); // never upscale
        $outH = (int) round($outW / $ratio);
        $dst = imagecreatetruecolor($outW, $outH);
        imagealphablending($dst, true);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $outW, $outH, $cw, $ch);

        if ($grey) {
            imagefilter($dst, IMG_FILTER_GRAYSCALE);
            imagefilter($dst, IMG_FILTER_CONTRAST, -8);
        }

        if ($shape === 'circle') {
            $dst = self::circle($dst);

            return self::png($dst);
        }

        ob_start();
        imagejpeg($dst, null, 95);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Transparent corners outside the inscribed circle (4x supersampled mask for a clean edge). */
    private static function circle(\GdImage $sq): \GdImage
    {
        $n = imagesx($sq);
        $out = imagecreatetruecolor($n, $n);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $clear = imagecolorallocatealpha($out, 255, 255, 255, 127);
        imagefill($out, 0, 0, $clear);
        $c = ($n - 1) / 2;
        $r = $n / 2;

        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $d = hypot($x - $c, $y - $c);

                if ($d <= $r - 1) {
                    imagesetpixel($out, $x, $y, imagecolorat($sq, $x, $y) & 0xFFFFFF);
                } elseif ($d < $r) {
                    $a = (int) round(127 - 127 * ($r - $d)); // 1px anti-aliased rim
                    imagesetpixel($out, $x, $y, (imagecolorat($sq, $x, $y) & 0xFFFFFF) | (max(0, min(127, $a)) << 24));
                }
            }
        }

        return $out;
    }

    private static function limit(\GdImage $img, int $max): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);

        if (max($w, $h) <= $max) {
            return $img;
        }

        $s = $max / max($w, $h);
        $dst = imagecreatetruecolor((int) round($w * $s), (int) round($h * $s));
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $img, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);

        return $dst;
    }

    private static function png(\GdImage $img): string
    {
        imagesavealpha($img, true);
        ob_start();
        imagepng($img, null, 6);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Neutral head-and-shoulders silhouette used by the live preview when no real photo exists. */
    public static function samplePhoto(): string
    {
        $dir = sys_get_temp_dir().'/ims-cert-assets';
        @mkdir($dir, 0775, true);
        $file = $dir.'/sample-photo.png';

        if (! is_file($file) && self::available()) {
            $w = 600;
            $h = 750;
            $im = imagecreatetruecolor($w, $h);
            imagefill($im, 0, 0, imagecolorallocate($im, 206, 220, 232));
            imagefilledellipse($im, 300, 330, 640, 640, imagecolorallocate($im, 70, 90, 120)); // shoulders
            imagefilledrectangle($im, 0, 600, $w, $h, imagecolorallocate($im, 206, 220, 232));
            imagefilledellipse($im, 300, 290, 230, 290, imagecolorallocate($im, 224, 186, 160)); // face
            imagefilledellipse($im, 300, 200, 250, 150, imagecolorallocate($im, 40, 30, 28)); // hair
            imagepng($im, $file);
        }

        return $file;
    }
}
