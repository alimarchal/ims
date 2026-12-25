<?php

namespace App\Services\Students\Cards;

use App\Enums\StudentDocumentKind;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Student\Student;
use App\Services\Certificates\AssetPrep;
use App\Services\Certificates\CertificateSettings;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\CardToken;
use App\Services\Students\ContactNormalizer;
use App\Services\Students\StudentFiles;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Student ID cards (ISO/IEC 7810 ID-1, 85.60 x 53.98 mm): one card (front + back page, optional 3 mm bleed) or A4 sheets with crop
 * marks (landscape cards: 10 per sheet, 2 x 5; portrait cards: 9 per sheet, 3 x 3), fronts on one page and the backs on the next,
 * mirrored for long-edge duplex printing. The colour runs 1 mm over the cut line, so a small shift leaves no white edge.
 *
 * VALID UNTIL = the last end date of the student's course runs (all active / frozen / completed enrolments, so concurrent programmes
 * count) + `cards.grace_days`; without any enrolment, one year after admission. The QR opens the public check page /s/{token}
 * (initials, programme, valid-until, status only).
 */
final class StudentCards
{
    public const SHEET_MAX = 200;

    private const NO_PII_STATUSES = ['dropped', 'expelled', 'transferred'];

    /** @var array<string, array<string, mixed>> per company+branch header data */
    private array $heads = [];

    /** @return array{until: ?CarbonImmutable, status: string} status: valid | expired | inactive */
    public static function validity(Student $s, int $graceDays): array
    {
        $end = DB::table('enrollment_items as ei')->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->where('e.company_id', $s->company_id)->where('e.student_id', $s->id)
            ->whereIn('e.status', ['active', 'frozen', 'completed'])->where('ei.status', '<>', 'skipped')->max('ei.ends_on');
        $until = $end ? CarbonImmutable::parse($end)->addDays($graceDays) : $s->admitted_on->toImmutable()->addYear();
        $code = $s->relationLoaded('status') ? $s->status?->code : DB::table('student_statuses')->where('id', $s->status_id)->value('code');
        $status = $s->deleted_at !== null || in_array($code, self::NO_PII_STATUSES, true) ? 'inactive'
            : ($until->endOfDay()->isPast() ? 'expired' : 'valid');

        return ['until' => $until, 'status' => $status];
    }

    /** Everything a card face prints. @return array<string, mixed> */
    public function card(Student $s, CardSettings $set): array
    {
        $s->loadMissing(['branch:id,name,code,address,city,phone', 'bloodGroup:id,code', 'status:id,code', 'studentGuardians.guardian.contactPoints', 'documents']);
        $head = $this->head($s->company_id, $s->branch_id, $set->bw());
        $v = self::validity($s, (int) $set->grace_days);
        $programs = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->where('e.company_id', $s->company_id)
            ->where('e.student_id', $s->id)->whereIn('e.status', ['active', 'frozen'])->orderBy('e.enrolled_on')->pluck('p.name')->unique()->values();
        $programs = $programs->isEmpty() ? DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->where('e.company_id', $s->company_id)
            ->where('e.student_id', $s->id)->orderByDesc('e.enrolled_on')->limit(1)->pluck('p.name') : $programs;
        $emergency = $s->studentGuardians->sortByDesc(fn ($g) => [$g->is_emergency, $g->is_primary])->first();
        $ephone = $emergency?->guardian?->contactPoints->first(fn ($c) => $c->kind->value === 'mobile');
        $elder = $s->studentGuardians->sortByDesc(fn ($g) => [$g->relationship->value === 'father', $g->relationship->value === 'husband', $g->is_primary])->first();
        $relation = $elder?->relationship->value;
        $photo = $s->documents->first(fn ($d) => $d->kind === StudentDocumentKind::Photo->value);
        $path = $photo ? StudentFiles::absolutePath($photo) : null;

        return [
            'name' => $s->full_name, 'initials' => self::initials($s->first_name, $s->last_name), 'admission_no' => $s->admission_no, 'program' => $programs->implode(' + ') ?: null,
            'blood_group' => $s->bloodGroup?->code,
            'guardian' => $elder?->guardian?->name, 'guardian_label' => match ($relation) {
                'father' => "Father's name", 'husband' => "Husband's name", default => 'Guardian'
            },
            'cnic' => $s->cnic_formatted, 'student_address' => $s->address,
            'emergency_name' => $emergency?->guardian?->name, 'emergency_phone' => $ephone ? ContactNormalizer::display($ephone->value) : null,
            'issued' => now()->format('d M Y'), 'valid_until' => $v['until']?->format('d M Y'), 'status' => $v['status'],
            'photo' => $path ? self::photo($path, $set->photo_shape, $set->bw()) : null,
            'qr' => self::qr(self::publicUrl($s->id)),
            'signer' => $this->signer((int) $set->signer, $set->bw()),
        ] + $head;
    }

    /** An invented student for the live preview of the settings. $kind: photo | plain (no photo, long names) | urdu. @return array<string, mixed> */
    public function sample(CardSettings $set, string $kind, string $companyId, string $branchId): array
    {
        $photo = $kind === 'photo' ? self::photo(AssetPrep::samplePhoto(), $set->photo_shape, $set->bw()) : null;
        $person = match ($kind) {
            'plain' => ['name' => 'Muhammad Abdul Rehman Siddiqui Chaudhry', 'initials' => 'MC', 'guardian' => 'Muhammad Ibrahim Siddiqui Chaudhry',
                'program' => 'Advanced Diploma in Software Engineering and Web Application Development', 'emergency_name' => 'Muhammad Ibrahim Siddiqui'],
            'urdu' => ['name' => 'عائشہ خان', 'initials' => self::initials('عائشہ', 'خان'), 'guardian' => 'محمد اسلم خان', 'program' => 'ڈپلومہ ان انفارمیشن ٹیکنالوجی', 'emergency_name' => 'محمد اسلم خان'],
            default => ['name' => 'Ayesha Khan', 'initials' => 'AK', 'guardian' => 'Muhammad Aslam Khan', 'program' => 'Diploma in Information Technology', 'emergency_name' => 'Muhammad Aslam Khan'],
        };

        return $person + ['guardian_label' => "Father's name", 'admission_no' => 'HO-26-00042', 'blood_group' => 'B+', 'cnic' => '00000-0000000-0',
            'student_address' => $kind === 'urdu' ? 'مکان نمبر 12، گلی 4، مین بازار' : 'House 12, Street 4, Main Bazaar', 'emergency_phone' => '0300-0000000', 'issued' => now()->format('d M Y'),
            'valid_until' => now()->addYear()->format('d M Y'), 'status' => 'valid', 'photo' => $photo, 'qr' => self::qr(url('/s/sample')), 'signer' => $this->signer((int) $set->signer, $set->bw()),
        ] + $this->head($companyId, $branchId, $set->bw());
    }

    /** First letters of the name for a card without a photo; Urdu letters stay apart so they do not join. */
    private static function initials(?string ...$names): string
    {
        $letters = collect($names)->map(fn ($n) => mb_strtoupper(mb_substr(trim((string) $n), 0, 1)))->filter();

        return $letters->implode(CardText::urdu($letters->implode('')) ? ' ' : '');
    }

    /** Signatory $n of the certificate settings (name, title, signature image). @return array{name: string, title: string, image: ?string, ratio: float}|null */
    private function signer(int $n, bool $gray): ?array
    {
        $s = $n > 0 ? ((new CertificateSettings)->signers()[$n - 1] ?? null) : null;
        if ($s === null) {
            return null;
        }
        [$image, $ratio] = self::image(CertificateSettings::resolve($s['image']), $gray);

        return ['name' => $s['name'], 'title' => $s['title'], 'image' => $image, 'ratio' => $ratio];
    }

    /** Image file (gray for black & white cards) as a data URI with its width / height ratio. @return array{0: ?string, 1: float} */
    private static function image(?string $file, bool $gray): array
    {
        $size = $file && is_file($file) ? @getimagesize($file) : false;

        return $size ? [AssetPrep::flat($file, $gray), $size[0] / max(1, $size[1])] : [null, 1.0];
    }

    public static function publicUrl(string $studentId): string
    {
        return url('/s/'.CardToken::make($studentId));
    }

    /** One card: front page, then the back page if it is switched on, at card size (plus bleed). */
    public function single(Student $s, CardSettings $set): string
    {
        [$w, $h] = CardFace::size($set);
        $b = $set->bleed ? 3.0 : 0.0;
        $card = $this->card($s, $set);
        $pages = array_map(fn ($side) => CardFace::render($card, $set, $side, $b, $b, $b), $set->back ? ['front', 'back'] : ['front']);

        return $this->pdf($pages, [$w + 2 * $b, $h + 2 * $b], 'Student card '.$s->admission_no, $set);
    }

    /** A4 sheets with crop marks. @param Collection<int, Student> $students */
    public function sheet(Collection $students, CardSettings $set): string
    {
        return $this->pdf($this->sheetPages($students, $set) ?: [''], 'A4', 'Student cards', $set);
    }

    /** HTML of the sheet pages: fronts, their backs, next fronts, ... @param Collection<int, Student> $students @return list<string> */
    public function sheetPages(Collection $students, CardSettings $set): array
    {
        $portrait = $set->orientation === 'portrait';
        [$w, $h] = CardFace::size($set);
        [$cols, $rows, $gap] = $portrait ? [3, 3, 3.0] : [2, 5, 3.0];
        $left = (210 - ($cols * $w + ($cols - 1) * $gap)) / 2;
        $top = (297 - ($rows * $h + ($rows - 1) * $gap)) / 2;
        $cards = $students->map(fn (Student $s) => $this->card($s, $set))->values();
        $pages = [];
        foreach ($cards->chunk($cols * $rows) as $chunk) {
            $front = $back = '';
            foreach ($chunk->values() as $i => $c) {
                [$r, $col] = [intdiv($i, $cols), $i % $cols];
                $y = $top + $r * ($h + $gap);
                $front .= CardFace::render($c, $set, 'front', $left + $col * ($w + $gap), $y, 1);
                // long-edge duplex: the back of column c sits in column (cols - 1 - c)
                $back .= CardFace::render($c, $set, 'back', $left + ($cols - 1 - $col) * ($w + $gap), $y, 1);
            }
            $marks = $this->cropMarks($cols, $rows, $w, $h, $gap, $left, $top, (bool) $set->back);
            $pages[] = $marks.$front;
            if ($set->back) {
                $pages[] = $marks.$back;
            }
        }

        return $pages;
    }

    private function cropMarks(int $cols, int $rows, float $w, float $h, float $gap, float $left, float $top, bool $duplex): string
    {
        $out = '';
        $line = fn (float $x, float $y, float $lw, float $lh) => sprintf('<div style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm; height: %.2fmm; %s"></div>',
            $x, $y, $lw, $lh, $lw < 0.1 ? 'border-left: 0.15mm solid #000;' : 'border-top: 0.15mm solid #000;');
        $bottom = $top + $rows * $h + ($rows - 1) * $gap;
        $right = $left + $cols * $w + ($cols - 1) * $gap;
        for ($c = 0; $c < $cols; $c++) {
            foreach ([$left + $c * ($w + $gap), $left + $c * ($w + $gap) + $w] as $x) {
                $out .= $line($x, max(0.5, $top - 7), 0.01, 5).$line($x, $bottom + 2, 0.01, 5);
            }
        }
        for ($r = 0; $r < $rows; $r++) {
            foreach ([$top + $r * ($h + $gap), $top + $r * ($h + $gap) + $h] as $y) {
                $out .= $line(max(0.5, $left - 7), $y, 5, 0.01).$line($right + 2, $y, 5, 0.01);
            }
        }

        return $out.sprintf('<div style="position: absolute; left: %.2fmm; top: %.2fmm; width: %.2fmm; font-size: 5.5pt; color: #55555a; text-align: center;">%s</div>',
            $left + 2, $bottom + ($cols === 3 ? 8 : 2.6), ($cols === 3 ? $right - $left : $w) - 4, e('Print at 100 % (actual size)'.($duplex ? ', on both sides, flip on the long edge' : '').'. Cut along the marks.'));
    }

    /** @param list<string> $pages @param string|array{0: float, 1: float} $format */
    private function pdf(array $pages, string|array $format, string $title, CardSettings $set): string
    {
        $html = '<html><head><style>body { font-family: '.PdfFactory::FONT_SANS.'; color: #000; margin: 0; }</style></head><body>'
            .implode('<pagebreak />', $pages).'</body></html>';
        $config = ['margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0, 'margin_header' => 0, 'margin_footer' => 0, 'autoPageBreak' => false];
        $config += ['mirrorMargins' => ! is_array($format) && $set->back, 'meta' => ['actual_size' => true]];
        $config += is_array($format) ? ['format' => $format, 'orientation' => 'P', 'default_font_size' => 7] : ['format' => 'A4', 'orientation' => 'P'];

        return app(PdfFactory::class)->fromHtml($html, 'A4', $config, $title);
    }

    /** @return array{institute: string, branch: string, address: string, phone: string, logo: ?string, logo_ratio: float} */
    private function head(string $companyId, string $branchId, bool $gray): array
    {
        return $this->heads[$companyId.'|'.$branchId.'|'.(int) $gray] ??= (function () use ($companyId, $branchId, $gray) {
            $company = Company::query()->find($companyId);
            $branch = Branch::query()->withoutGlobalScopes()->find($branchId);
            [$logo, $ratio] = self::image($company?->logo_path ? storage_path('app/public/'.$company->logo_path) : null, $gray);

            return [
                'institute' => (string) ($company?->name ?? ''), 'branch' => (string) $branch?->name,
                'address' => trim(implode(', ', array_filter([$branch?->address, $branch?->city]))),
                'phone' => (string) ($branch?->phone ?: $company?->phone ?: ''),
                'logo' => $logo, 'logo_ratio' => $ratio,
            ];
        })();
    }

    private static function qr(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd)))
            ->writeString($text, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::M());

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Photo cut to the card frame: 4:5 (rect / rounded corners) or a circle; transparent outside the shape; grayscale for B/W. */
    public static function photo(string $path, string $shape, bool $gray): ?string
    {
        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($path)) : false;
        if ($src === false) {
            return null;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $ratio = $shape === 'circle' ? 1.0 : 0.8;
        [$cw, $ch] = $w / $h > $ratio ? [(int) round($h * $ratio), $h] : [$w, (int) round($w / $ratio)];
        [$x, $y] = [intdiv($w - $cw, 2), (int) max(0, min($h - $ch, round(($h - $ch) * 0.3)))];
        [$ow, $oh] = $shape === 'circle' ? [400, 400] : [400, 500];
        $dst = imagecreatetruecolor($ow, $oh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $ow, $oh, $cw, $ch);
        if ($gray) {
            imagefilter($dst, IMG_FILTER_GRAYSCALE);
        }
        if ($shape !== 'rect') {
            $clear = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            $r = $shape === 'circle' ? $ow / 2 : 44;
            for ($py = 0; $py < $oh; $py++) {
                for ($px = 0; $px < $ow; $px++) {
                    $dx = $shape === 'circle' ? $px - $ow / 2 + 0.5 : ($px < $r ? $r - $px : ($px >= $ow - $r ? $px - ($ow - $r) + 1 : 0));
                    $dy = $shape === 'circle' ? $py - $oh / 2 + 0.5 : ($py < $r ? $r - $py : ($py >= $oh - $r ? $py - ($oh - $r) + 1 : 0));
                    if (($shape === 'circle' || ($dx > 0 && $dy > 0)) && $dx * $dx + $dy * $dy > $r * $r) {
                        imagesetpixel($dst, $px, $py, $clear);
                    }
                }
            }
        }
        ob_start();
        imagepng($dst, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
