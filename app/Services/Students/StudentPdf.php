<?php

namespace App\Services\Students;

use App\Enums\StudentDocumentKind;
use App\Models\Academic\Enrollment;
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

        return [
            'student' => $student,
            'detail' => StudentPresenter::detail($student, null),
            'company' => $company,
            'branch' => $student->branch,
            'photo' => $photoPath ? $this->dataUri($photoPath, $photo->mime) : null,
            'logo' => $logo && is_file($logo) ? $this->dataUri($logo, mime_content_type($logo) ?: 'image/png') : null,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr(CardToken::url($student->id))),
            'enrolments' => $enrolments,
            'program' => $current?->program?->name,
            'printed_at' => now(),
        ];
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
