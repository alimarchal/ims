<?php

namespace App\Services\Certificates;

use DateTimeInterface;

/**
 * View model handed to every certificate Blade template as `$t`. It owns escaping, locale-aware labels, fonts,
 * colour palette (incl. the black & white variant) and the embedded images, so templates stay purely presentational.
 */
final class CertificateContext
{
    public const SERIF = 'certserif';

    public const SANS = 'certsans';

    public const URDU = 'certurdu';

    public const NASKH = 'amiri';

    /** @var array<string, array{0: string, 1: string}> key => [english, urdu] */
    private const LABELS = [
        'title.completion' => ['Certificate of Completion', 'سندِ تکمیل'],
        'title.achievement' => ['Certificate of Achievement', 'سندِ کامیابی'],
        'title.diploma' => ['Diploma', 'ڈپلومہ'],
        'title.excellence' => ['Certificate of Excellence', 'سندِ امتیاز'],
        'certify' => ['This is to certify that', 'تصدیق کی جاتی ہے کہ'],
        'child_of' => ['Son / Daughter of', 'ولد / بنتِ'],
        'admission_no' => ['Admission No.', 'داخلہ نمبر'],
        'cnic' => ['CNIC', 'شناختی کارڈ نمبر'],
        'completed' => ['has successfully completed the programme', 'نے مندرجہ ذیل پروگرام کامیابی کے ساتھ مکمل کیا'],
        'recognition' => ['in recognition of outstanding performance and dedication in', 'شاندار کارکردگی اور لگن کے اعتراف میں، پروگرام'],
        'programme' => ['Programme', 'پروگرام'],
        'duration' => ['Duration', 'دورانیہ'],
        'period' => ['Period', 'مدت'],
        'to' => ['to', 'تا'],
        'grade' => ['Grade', 'گریڈ'],
        'percentage' => ['Percentage', 'فیصد'],
        'courses' => ['Courses covered', 'پڑھائے گئے مضامین'],
        'hours' => ['hrs', 'گھنٹے'],
        'more' => ['more', 'مزید'],
        'issued_on' => ['Date of issue', 'تاریخِ اجراء'],
        'serial' => ['Serial No.', 'سیریل نمبر'],
        'code' => ['Verification code', 'تصدیقی کوڈ'],
        'verify' => ['Verify this certificate: scan the QR code or visit', 'اس سند کی تصدیق کے لیے QR کوڈ اسکین کریں یا ملاحظہ کریں'],
        'tamper' => ['Any alteration or erasure invalidates this certificate.', 'کسی بھی قسم کی ردوبدل یا کانٹ چھانٹ سے یہ سند کالعدم ہو جائے گی۔'],
        'seal' => ['Official seal', 'سرکاری مہر'],
        'signatory' => ['Authorised signatory', 'مجاز دستخط کنندہ'],
        'issued_by' => ['Issued by', 'جاری کنندہ'],
        'branch' => ['Campus', 'کیمپس'],
        'tel' => ['Tel', 'فون'],
    ];

    /** @var array<string, string> */
    private array $palette;

    private string $qrDataUri = '';

    public function __construct(
        public readonly CertificateData $d,
        public readonly string $templateKey,
        public readonly bool $bw,
        array $palette,
    ) {
        // text colour for use on dark primary areas (headers, side bars): primary mixed 82% towards white
        $palette['lightMuted'] ??= self::mix($palette['primary'], '#ffffff', 0.82);
        $this->palette = $bw ? self::grayscale($palette) : $palette;
    }

    // -- text ------------------------------------------------------------------------------------------------------

    public static function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function isArabicScript(string $s): bool
    {
        return preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $s) === 1;
    }

    public function locale(): string
    {
        return $this->d->locale;
    }

    public function isRtl(): bool
    {
        return $this->d->locale === 'ur';
    }

    public function dir(): string
    {
        return $this->isRtl() ? 'rtl' : 'ltr';
    }

    /** Escaped user text; Arabic-script runs are wrapped so they use the Urdu face. */
    public function v(?string $s, string $urFont = self::URDU): string
    {
        $s = trim((string) $s);

        if ($s === '') {
            return '';
        }

        $esc = self::e($s);

        if (self::isArabicScript($s)) {
            return '<span class="ur" dir="rtl" style="font-family:'.$urFont.'; font-size:125%;">'.$esc.'</span>';
        }

        return $this->d->locale === 'ur' ? '<span dir="ltr">'.$esc.'</span>' : $esc;
    }

    /** Plain left-to-right value (dates, numbers, codes) that must not be reordered inside RTL text. */
    public function ltr(?string $s): string
    {
        return $this->d->locale === 'ur' ? '<span dir="ltr">'.self::e($s).'</span>' : self::e($s);
    }

    public function en(string $key): string
    {
        return self::e(self::LABELS[$key][0]);
    }

    public function ur(string $key, string $font = self::URDU): string
    {
        return '<span dir="rtl" style="font-family:'.$font.'; font-size:125%;">'.self::e(self::LABELS[$key][1]).'</span>';
    }

    /**
     * Label in the document locale. `bilingual` renders English then Urdu (stacked unless $inline).
     *
     * @param  float  $urScale  size of the Urdu line relative to the English one
     */
    public function l(string $key, bool $inline = false, float $urScale = 1.0): string
    {
        $en = $this->en($key);
        $ur = $this->ur($key);

        return match ($this->d->locale) {
            'ur' => $ur,
            'bilingual' => $inline
                ? $en.' &nbsp;/&nbsp; '.$ur
                : $en.'<br><span style="font-size:'.round($urScale * 100).'%;line-height:1.5;">'.$ur.'</span>',
            default => $en,
        };
    }

    public function titleKey(): string
    {
        return match (true) {
            str_contains($this->templateKey, 'achievement') => 'title.achievement',
            str_contains($this->templateKey, 'diploma') => 'title.diploma',
            default => 'title.completion',
        };
    }

    public function title(?string $key = null): string
    {
        if ($this->d->titleOverride !== null && $this->d->titleOverride !== '') {
            return $this->v($this->d->titleOverride);
        }

        return $this->l($key ?? $this->titleKey());
    }

    /** Name of the holder in the document locale (bilingual: English, then Urdu line if provided). */
    public function holder(): string
    {
        $d = $this->d;
        $en = $this->v($d->holderName);

        return match ($d->locale) {
            'ur' => $this->v($d->holderNameUr ?: $d->holderName),
            'bilingual' => $d->holderNameUr ? $en.'<br><span style="font-size:70%;line-height:1.5;">'.$this->v($d->holderNameUr).'</span>' : $en,
            default => $en,
        };
    }

    public function father(): string
    {
        $d = $this->d;

        return $this->d->locale === 'ur' ? $this->v($d->fatherNameUr ?: $d->fatherName) : $this->v($d->fatherName);
    }

    public function programme(): string
    {
        $d = $this->d;

        return match ($d->locale) {
            'ur' => $this->v($d->programNameUr ?: $d->programName),
            'bilingual' => $d->programNameUr ? $this->v($d->programName).'<br><span style="font-size:75%;line-height:1.5;">'.$this->v($d->programNameUr).'</span>' : $this->v($d->programName),
            default => $this->v($d->programName),
        };
    }

    public function institute(): string
    {
        $d = $this->d;

        return match ($d->locale) {
            'ur' => $this->v($d->instituteNameUr ?: $d->instituteName),
            'bilingual' => $d->instituteNameUr ? $this->v($d->instituteName).'<br><span style="font-size:60%;line-height:1.5;font-weight:normal;">'.$this->v($d->instituteNameUr).'</span>' : $this->v($d->instituteName),
            default => $this->v($d->instituteName),
        };
    }

    /** Font-size (pt) shrunk for long text so it never wraps past its box. */
    public function fit(string $text, float $base, int $comfortable, float $min = 0.45): float
    {
        $len = mb_strlen($text);

        if ($len <= $comfortable) {
            return $base;
        }

        return round(max($base * $min, $base * $comfortable / $len * 1.08), 1);
    }

    public function date(?DateTimeInterface $d): string
    {
        return $d?->format('d M Y') ?? '';
    }

    public function period(): string
    {
        $a = $this->date($this->d->startDate);
        $b = $this->date($this->d->endDate);

        return $a !== '' && $b !== '' ? "{$a} — {$b}" : ($a ?: $b);
    }

    /** @return array{0: list<array{name: string, hours: string, grade: string}>, 1: int} shown courses and number hidden */
    public function courses(int $max = 18): array
    {
        $out = [];

        foreach ($this->d->courses as $c) {
            $name = trim((string) ($c['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $out[] = ['name' => $name, 'hours' => (string) ($c['hours'] ?? ''), 'grade' => (string) ($c['grade'] ?? '')];
        }

        $hidden = max(0, count($out) - $max);

        return [array_slice($out, 0, $max), $hidden];
    }

    public function microtext(): string
    {
        $unit = 'IMS-'.$this->d->serialNo.'-'.$this->d->verifyCode.'-'.$this->d->fingerprint();

        return self::e(trim(str_repeat($unit.' · ', 4)));
    }

    // -- colours ---------------------------------------------------------------------------------------------------

    public function c(string $name): string
    {
        return $this->palette[$name] ?? '#000000';
    }

    /** Fill colour: tinted fills disappear in the B/W variant (saves toner, prints cleanly). */
    public function fill(string $name): string
    {
        return $this->bw ? '#ffffff' : $this->c($name);
    }

    private static function mix(string $a, string $b, float $t): string
    {
        $a = ltrim($a, '#');
        $b = ltrim($b, '#');
        $out = '#';

        foreach ([0, 2, 4] as $i) {
            $out .= sprintf('%02x', (int) round(hexdec(substr($a, $i, 2)) * (1 - $t) + hexdec(substr($b, $i, 2)) * $t));
        }

        return $out;
    }

    /** @param  array<string, string>  $p */
    private static function grayscale(array $p): array
    {
        $out = [];

        foreach ($p as $k => $hex) {
            $hex = ltrim($hex, '#');
            if (strlen($hex) === 3) {
                $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            }
            $lum = (0.299 * hexdec(substr($hex, 0, 2)) + 0.587 * hexdec(substr($hex, 2, 2)) + 0.114 * hexdec(substr($hex, 4, 2)));
            // keep ink dark, accents mid-grey, tints pure white
            $v = match (true) {
                $lum > 215 => 255,
                $lum > 150 => 120,
                default => (int) min(70, $lum * 0.5),
            };
            $out[$k] = sprintf('#%02x%02x%02x', $v, $v, $v);
        }

        return $out;
    }

    // -- images ----------------------------------------------------------------------------------------------------

    /** Local image file -> data URI (never fetches remote URLs). Null when missing/invalid/too large. */
    public static function imageUri(?string $path): ?string
    {
        if ($path === null || $path === '' || str_contains($path, '://') || ! is_file($path) || ! is_readable($path) || filesize($path) > 3_000_000) {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'gif' => 'image/gif', default => null,
        };

        return $mime ? 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    public function setQr(string $svg): void
    {
        $this->qrDataUri = 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function qr(): string
    {
        return $this->qrDataUri;
    }

    public function logo(): ?string
    {
        return self::imageUri($this->d->logoPath);
    }

    public function photo(): ?string
    {
        return self::imageUri($this->d->photoPath);
    }

    /** @return list<array{name: string, title: string, image: ?string}> */
    public function signers(int $max = 3): array
    {
        $out = [];

        foreach (array_slice($this->d->signers, 0, $max) as $s) {
            $out[] = ['name' => (string) ($s['name'] ?? ''), 'title' => (string) ($s['title'] ?? ''), 'image' => self::imageUri($s['image'] ?? null)];
        }

        return $out;
    }

    public function initials(): string
    {
        $words = preg_split('/[\s&]+/u', trim($this->d->instituteName)) ?: [];
        $i = '';

        foreach ($words as $w) {
            if ($w !== '' && ! self::isArabicScript($w) && mb_strlen($i) < 3) {
                $i .= mb_strtoupper(mb_substr($w, 0, 1));
            }
        }

        return $i !== '' ? $i : 'IMS';
    }

    /** Absolutely positioned image (mm). mPDF only honours position on a wrapper div, not on the img itself. */
    public function abs(string $src, float|int $l, float|int $t, float|int $w, float|int $h): string
    {
        return '<div style="position:absolute; left:'.$l.'mm; top:'.$t.'mm; width:'.$w.'mm; height:'.$h.'mm;"><img src="'.$src.'" style="width:'.$w.'mm; height:'.$h.'mm;" /></div>';
    }

    /** Absolutely positioned filled/bordered rectangle (mm); $style is extra CSS. */
    public function box(float|int $l, float|int $t, float|int $w, float|int $h, string $style = ''): string
    {
        return '<div style="position:absolute; left:'.$l.'mm; top:'.$t.'mm; width:'.$w.'mm; height:'.$h.'mm; '.$style.'"></div>';
    }

    /** CSS background for a gradient strip; collapses to a solid dark grey in the B/W variant. */
    public function gradient(string $from, string $to, string $dir = 'to right'): string
    {
        return $this->bw
            ? 'background-color:'.$this->c('primary').';'
            : 'background-color:'.$from.'; background: linear-gradient('.$dir.', '.$from.', '.$to.');';
    }

    public function img(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
