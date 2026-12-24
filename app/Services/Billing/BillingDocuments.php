<?php

namespace App\Services\Billing;

use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Services\Certificates\CertificateQr;
use App\Services\Enrollment\ItemSlots;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\PdfFactory;
use Throwable;

/**
 * Printable billing documents (mPDF through PdfFactory): invoice (A4), receipt (A4 or 80 mm thermal), enrolment schedule (A4),
 * student statement (A4), day book (A4). Every document carries the institute header (logo, name, branch address and phone),
 * a QR with the document facts and the amount in words (English + Urdu). $bw = black-and-white friendly (no tinted fills).
 */
class BillingDocuments
{
    public function __construct(private readonly PdfFactory $pdf, private readonly StudentLedger $ledger, private readonly PaymentService $payments) {}

    /** @var array<string, array<string, mixed>> branding per branch: a batch of hundreds reads it once */
    private array $brands = [];

    public function invoice(Invoice $invoice, bool $bw = false, string $format = PdfFactory::A4): string
    {
        $data = $this->invoiceData($invoice);
        if ($format === PdfFactory::RECEIPT_80MM) {
            return $this->pdf->batch([$this->pdf->html('billing.pdf.invoice-80mm', $data, $format, true)], $format, 'Invoice '.($invoice->number ?? ''));
        }

        return $this->pdf->fromView('billing.pdf.invoice', $data, PdfFactory::A4, $bw, 'Invoice '.($invoice->number ?? ''), $this->docConfig($data, 'invoice '.($invoice->number ?? '')));
    }

    /**
     * Invoices and receipts, in the given order, as one black-and-white PDF (A4 pages, or one 80 mm slip per document).
     *
     * @param  iterable<Invoice|Payment>  $documents
     */
    public function batch(iterable $documents, string $format, string $title): string
    {
        $roll = $format === PdfFactory::RECEIPT_80MM;
        $html = [];
        foreach ($documents as $doc) {
            $html[] = $doc instanceof Invoice
                ? $this->pdf->html($roll ? 'billing.pdf.invoice-80mm' : 'billing.pdf.invoice', $this->invoiceData($doc), $format, true)
                : $this->pdf->html($roll ? 'billing.pdf.receipt-80mm' : 'billing.pdf.receipt', $this->receiptData($doc), $format, true);
        }

        return $this->pdf->batch($html, $format, $title);
    }

    /** @return array<string, mixed> */
    private function invoiceData(Invoice $invoice): array
    {
        $invoice->loadMissing(['lines.feeType:id,name,kind', 'lines.enrollmentDiscount.scheme:id,name', 'student:id,admission_no,first_name,last_name,branch_id', 'enrollment.program:id,code,name',
            'allocations.payment:id,number,received_on,method,status']);

        return $this->common($invoice->branch_id, $invoice->student) + [
            'invoice' => $invoice,
            'words_en' => AmountInWords::english((string) $invoice->total),
            'words_ur' => AmountInWords::urdu((string) $invoice->total),
            'qr' => $this->qr('INV '.($invoice->number ?? 'SCHEDULED').' | '.$invoice->student->admission_no.' | Rs '.$invoice->total.' | due '.$invoice->due_date->toDateString()),
        ];
    }

    public function receipt(Payment $payment, string $format = PdfFactory::A4, bool $bw = false): string
    {
        $data = $this->receiptData($payment);
        if ($format === PdfFactory::RECEIPT_80MM) {
            return $this->pdf->batch([$this->pdf->html('billing.pdf.receipt-80mm', $data, $format, true)], $format, 'Receipt '.$payment->number);
        }

        return $this->pdf->fromView('billing.pdf.receipt', $data, $format, $bw, 'Receipt '.$payment->number, $format === PdfFactory::A4 ? $this->docConfig($data, 'receipt '.$payment->number) : []);
    }

    /** @return array<string, mixed> */
    private function receiptData(Payment $payment): array
    {
        $payment->loadMissing(['student:id,admission_no,first_name,last_name,branch_id', 'receiver:id,name', 'allocations.invoice:id,number,due_date,total,balance,status,discount_total',
            'allocations.invoice.lines:id,invoice_id,description,sort']);

        return $this->common($payment->branch_id, $payment->student) + [
            'payment' => $payment,
            'credit_left' => $this->payments->unallocated($payment),
            'student_balance' => (string) Invoice::query()->where('student_id', $payment->student_id)->outstanding()->sum('balance'),
            'words_en' => AmountInWords::english((string) $payment->amount),
            'words_ur' => AmountInWords::urdu((string) $payment->amount),
            'qr' => $this->qr('RCT '.$payment->number.' | '.$payment->student->admission_no.' | Rs '.$payment->amount.' | '.$payment->received_on->toDateString().' | '.$payment->status->value),
        ];
    }

    public function schedule(Enrollment $enrollment, bool $bw = false): string
    {
        $enrollment->loadMissing(['student:id,admission_no,first_name,last_name,branch_id', 'program:id,code,name,name_ur', 'pacePlan:id,code,name',
            'items' => fn ($q) => $q->with(['course:id,code,name', 'room:id,name', 'teacher:id,name']), 'discounts.scheme:id,name',
            'invoices' => fn ($q) => $q->with('lines:id,invoice_id,description,unit_amount,qty,discount_amount,sort')->orderBy('due_date')->orderBy('issue_date')]);
        $data = $this->common($enrollment->branch_id, $enrollment->student) + [
            'enrollment' => $enrollment,
            'hours' => app(ItemSlots::class),
            'qr' => $this->qr('ENR '.$enrollment->student->admission_no.' | '.$enrollment->program->code.' | '.$enrollment->joining_date->toDateString()),
        ];

        return $this->pdf->fromView('billing.pdf.schedule', $data, PdfFactory::A4, $bw, 'Schedule '.$enrollment->student->admission_no, $this->docConfig($data, 'schedule '.$enrollment->student->admission_no));
    }

    public function statement(Student $student, bool $bw = false): string
    {
        $data = $this->common($student->branch_id, $student) + [
            'statement' => $this->ledger->statement($student),
            'qr' => $this->qr('STMT '.$student->admission_no.' | '.now()->toDateString()),
        ];
        $balance = abs((float) $data['statement']['totals']['balance']);
        $data += ['words_en' => $balance > 0 ? AmountInWords::english(number_format($balance, 2, '.', '')) : '', 'words_ur' => $balance > 0 ? AmountInWords::urdu(number_format($balance, 2, '.', '')) : ''];

        return $this->pdf->fromView('billing.pdf.statement', $data, PdfFactory::A4, $bw, 'Statement '.$student->admission_no, $this->docConfig($data, 'statement '.$student->admission_no));
    }

    /** @param array<string, mixed> $day CashBook::day() */
    public function dayBook(string $branchId, array $day, bool $bw = false): string
    {
        $data = $this->common($branchId, null) + ['day' => $day, 'qr' => null];

        return $this->pdf->fromView('billing.pdf.daybook', $data, PdfFactory::A4, $bw, 'Day book '.$day['date']);
    }

    /** Institute branding (logo, accent, registration line, footer note) for other modules' printed documents. @return array<string, mixed> */
    public function branded(string $branchId, ?Student $student = null): array
    {
        return $this->common($branchId, $student) + ['qr' => null];
    }

    /** Render a branded A4 view as PDF/A with the standard footer and metadata. @param array<string, mixed> $data */
    public function renderBranded(string $view, array $data, bool $bw, string $title): string
    {
        return $this->pdf->fromView($view, $data, PdfFactory::A4, $bw, $title, $this->docConfig($data, $title));
    }

    /** @return array<string, mixed> */
    private function common(string $branchId, ?Student $student): array
    {
        $phone = null;
        if ($student !== null) {
            $phone = ContactPoint::query()->where('student_id', $student->id)->where('kind', 'mobile')->orderByDesc('is_primary')->value('value');
        }

        return ['student' => $student, 'student_phone' => $phone, 'printed_at' => now()->format('d-M-Y H:i')] + ($this->brands[$branchId] ??= $this->brand($branchId));
    }

    /** @return array<string, mixed> */
    private function brand(string $branchId): array
    {
        $branch = Branch::withoutGlobalScopes()->find($branchId);
        $company = $branch ? Company::query()->find($branch->company_id) : null;

        return [
            'company' => $company,
            'branch' => $branch,
            'logo' => Letterhead::logo($company),
            // branding from settings: accent colour (screen/colour prints only), registration line and a footer note
            'accent' => $this->accent($company),
            'registration' => trim((string) Setting::lookup('certificates.registration_text', '', $company?->id, $branch?->id)) ?: null,
            'footer_note' => trim((string) Setting::lookup('billing.document_footer', '', $company?->id, $branch?->id)) ?: null,
        ];
    }

    /** PDF metadata (title is set by the caller) and the PDF/A-1b flag: archive-grade, fonts embedded. @param array<string, mixed> $data @return array<string, mixed> */
    private function docConfig(array $data, string $subject): array
    {
        return ['PDFA' => true, 'PDFAauto' => true, 'meta' => [
            'author' => (string) ($data['company']?->name ?? config('app.name')),
            'subject' => $subject,
            'keywords' => 'billing, '.$subject,
        ]];
    }

    private function accent(?Company $company): string
    {
        $c = (string) Setting::lookup('billing.document_accent', '', $company?->id);

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $c) === 1 ? $c : '#1f3a5f';
    }

    private function qr(string $text): ?string
    {
        $text = preg_replace('/[^\x20-\x7E]/', '?', $text);
        try {
            return 'data:image/svg+xml;base64,'.base64_encode(CertificateQr::svg(mb_substr($text, 0, 300)));
        } catch (Throwable) {
            return null;
        }
    }
}
