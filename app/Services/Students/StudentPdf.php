<?php

namespace App\Services\Students;

use App\Enums\StudentDocumentKind;
use App\Models\Academic\Enrollment;
use App\Models\Academic\Program;
use App\Models\Lookup\Lookup;
use App\Models\Company;
use App\Models\Student\Student;
use App\Models\Student\StudentDocument;
use App\Services\Pdf\PdfFactory;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

/**
 * Printable A4 admission profile and the small student ID / enrolment card (CR80, 85.6 x 54 mm), both black & white friendly.
 * Rendered with the shared App\Services\Pdf\PdfFactory (bundled fonts, Urdu via Lateef); StudentPdfFactory is the module's own
 * fallback with the same API when the shared factory is not installed.
 */
final class StudentPdf
{
    public const CARD_FORMAT = [85.6, 54];

    private function factory(): object
    {
        return class_exists(PdfFactory::class) ? app(PdfFactory::class) : new StudentPdfFactory;
    }

    public function profile(Student $student, bool $bw = true): string
    {
        $data = $this->data($student);

        return $this->factory()->fromView('students.pdf.profile', $data, 'A4', $bw, 'Admission profile '.$student->admission_no);
    }

    public function card(Student $student): string
    {
        $data = $this->data($student);

        return $this->factory()->fromView('students.pdf.card', $data, 'A4', true, 'Student card '.$student->admission_no, [
            'format' => self::CARD_FORMAT, 'orientation' => 'P', 'default_font_size' => 7,
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0, 'margin_header' => 0, 'margin_footer' => 0,
            'autoPageBreak' => false,
        ]);
    }

    /** @return array<string, mixed> */
    private function data(Student $student): array
    {
        $student->loadMissing(StudentPresenter::relations());
        $company = Company::query()->find($student->company_id);
        $photo = $student->documents->first(fn (StudentDocument $d) => $d->kind === StudentDocumentKind::Photo);
        $photoPath = StudentFiles::absolutePath($photo);
        $enrolments = Enrollment::allBranches()->where('student_id', $student->id)
            ->with(['program:id,code,name', 'pacePlan:id,name'])->orderByDesc('enrolled_on')->limit(8)->get();
        $current = $enrolments->first(fn (Enrollment $e) => in_array($e->status->value, ['active', 'frozen'], true)) ?? $enrolments->first();
        $logo = $company?->logo_path ? storage_path('app/public/'.$company->logo_path) : null;
        $applied = $student->appliedPrograms->pluck('program_id')->all() ?: $enrolments->pluck('program_id')->filter()->unique()->values()->all();

        return [
            'student' => $student,
            'detail' => StudentPresenter::detail($student, null),
            'company' => $company,
            'branch' => $student->branch,
            'photo' => $photoPath ? $this->passportPhoto($photoPath, $photo->mime) : null,
            'logo' => $logo && is_file($logo) ? $this->dataUri($logo, mime_content_type($logo) ?: 'image/png') : null,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr(CardToken::url($student->id))),
            'enrolments' => $enrolments,
            'program' => $current?->program?->name,
            'printed_at' => now(),
            // legacy form: every option is printed with a tick box, the chosen one ticked
            'choices' => [
                'Admission type' => $this->choices('admission_type', $student->admission_type_id),
                'Certification required' => $this->choices('certification_required', $student->certification_required_id),
                'Computer knowledge' => $this->choices('computer_knowledge', $student->computer_knowledge_id),
            ],
            'programs' => Program::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $applied ?: ['00000000-0000-0000-0000-000000000000']))
                ->orderBy('name')->limit(40)->get(['id', 'name'])->map(fn ($p) => ['name' => $p->name, 'on' => in_array($p->id, $applied, true)])->all(),
            'fees' => $this->fees($student),
            'terms' => self::terms($student->company_id, $student->branch_id),
        ];
    }

    public const DEFAULT_TERMS = [
        'Fee once paid is not refundable or transferable, except as stated in the institute refund policy.',
        'Monthly fee is due on the date shown in the fee schedule; a late fine applies after the due date.',
        'Regular attendance is required; the institute may cancel the admission after continuous absence without notice.',
        'The certificate is issued only after all courses are passed and all dues are cleared.',
        'The student card must be carried in the institute and returned when the admission ends.',
        'Mobile phones must be silent in class; damage to institute property will be charged.',
        'The institute may change class timings, teachers or rooms when needed; students will be informed in advance.',
    ];

    /** Terms printed on page 2 (setting `students.admission_terms`, a list of lines; branch overrides institute). @return list<string> */
    public static function terms(?string $companyId, ?string $branchId): array
    {
        $v = \App\Models\Platform\Setting::lookup('students.admission_terms', null, $companyId, $branchId);
        $list = is_array($v) ? array_values(array_filter(array_map(fn ($x) => trim((string) $x), $v))) : [];

        return $list ?: self::DEFAULT_TERMS;
    }

    /** @return list<array{label: string, on: bool}> */
    private function choices(string $type, ?string $chosen): array
    {
        return Lookup::query()->where('type', $type)->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $chosen))->ordered()->get(['id', 'label_en'])
            ->map(fn ($l) => ['label' => $l->label_en, 'on' => $l->id === $chosen])->all();
    }

    /** Fee schedule (page 2): every non-void invoice of the student with its time slot and course. @return list<array<string, mixed>> */
    private function fees(Student $student): array
    {
        return DB::table('invoices as i')->where('i.company_id', $student->company_id)->where('i.student_id', $student->id)->where('i.status', '<>', 'void')
            ->orderBy('i.due_date')->orderBy('i.number')->limit(60)
            ->get(['i.id', 'i.number', 'i.issue_date', 'i.due_date', 'i.status', 'i.subtotal', 'i.discount_total', 'i.fine_total', 'i.total', 'i.paid_amount', 'i.balance'])
            ->map(function ($i) {
                $lines = DB::table('invoice_lines as l')->leftJoin('enrollment_items as ei', 'ei.id', '=', 'l.enrollment_item_id')
                    ->leftJoin('time_slots as ts', 'ts.id', '=', 'ei.slot_id')->where('l.invoice_id', $i->id)->orderBy('l.sort')
                    ->get(['l.description', DB::raw("to_char(ts.starts_at, 'HH24:MI') as t_from"), DB::raw("to_char(ts.starts_at + coalesce(ei.slot_count, 1) * (ts.ends_at - ts.starts_at), 'HH24:MI') as t_to")]);
                $slot = $lines->firstWhere('t_from', '!=', null);

                return ['number' => $i->number, 'time' => $slot ? $slot->t_from.'-'.$slot->t_to : '', 'what' => $lines->pluck('description')->unique()->implode(', '),
                    'issue' => $i->issue_date, 'due' => $i->due_date, 'status' => $i->status, 'amount' => (float) $i->subtotal, 'discount' => (float) $i->discount_total,
                    'fine' => (float) $i->fine_total, 'total' => (float) $i->total, 'paid' => (float) $i->paid_amount, 'balance' => (float) $i->balance];
            })->all();
    }

    /**
     * Passport photo for laser printing: centre-cropped to 35 x 45 mm (7:9), grayscale, 300 dpi (413 x 531 px), JPEG.
     * Falls back to the original bytes when GD cannot read the file.
     */
    private function passportPhoto(string $path, string $mime): string
    {
        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($path)) : false;
        if ($src === false) {
            return $this->dataUri($path, $mime);
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $ratio = 35 / 45;
        [$cw, $ch] = $w / $h > $ratio ? [(int) round($h * $ratio), $h] : [$w, (int) round($w / $ratio)];
        // faces sit in the upper part of a portrait: crop from 10% below the top instead of the exact centre
        [$x, $y] = [intdiv($w - $cw, 2), (int) max(0, min($h - $ch, round(($h - $ch) * 0.3)))];
        $dst = imagecreatetruecolor(413, 531);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $x, $y, 413, 531, $cw, $ch);
        imagefilter($dst, IMG_FILTER_GRAYSCALE);
        imagefilter($dst, IMG_FILTER_CONTRAST, -8);
        ob_start();
        imagejpeg($dst, null, 90);
        $bytes = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return 'data:image/jpeg;base64,'.base64_encode($bytes);
    }

    private function dataUri(string $path, string $mime): string
    {
        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }

    private function qr(string $text): string
    {
        $style = new RendererStyle(200, 1);

        return (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))
            ->writeString($text, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::M());
    }
}
