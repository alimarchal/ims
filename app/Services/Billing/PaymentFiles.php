<?php

namespace App\Services\Billing;

use App\Models\Billing\Payment;
use App\Models\Billing\PaymentAttachment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proof files of receipts, stored like the students' documents: private disk, random names, only streamed by
 * PaymentAttachmentController after authorisation. Path: payments/{company}/{payment}/{uuid}.{ext}.
 */
class PaymentFiles
{
    public const MAX_KB = 5120;

    public const MIMES = 'jpg,jpeg,png,webp,pdf';

    public const MAX_PER_PAYMENT = 10;

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Payment $payment, UploadedFile $file, ?User $by): PaymentAttachment
    {
        $disk = StudentFiles::diskName();
        $ext = strtolower($file->guessExtension() ?: 'bin');
        $path = 'payments/'.$payment->company_id.'/'.$payment->id.'/'.Str::uuid7().'.'.$ext;
        StudentFiles::disk($disk)->put($path, (string) file_get_contents($file->getRealPath()));

        try {
            return DB::transaction(function () use ($payment, $file, $by, $disk, $path) {
                $a = new PaymentAttachment([
                    'payment_id' => $payment->id, 'disk' => $disk, 'path' => $path,
                    'original_name' => self::name($file->getClientOriginalName()),
                    'mime' => strtolower((string) ($file->getMimeType() ?: 'application/octet-stream')), 'size_bytes' => max(1, (int) $file->getSize()),
                ]);
                $a->company_id = $payment->company_id;
                $a->branch_id = $payment->branch_id;
                $a->uploaded_by = $by?->id;
                $a->save();
                $this->audit->log('payment.attachment_added', $payment, ['number' => $payment->number, 'attachment' => $a->id, 'file' => $a->original_name]);

                return $a;
            });
        } catch (Throwable $e) {
            StudentFiles::disk($disk)->delete($path);   // no row, no file
            throw $e;
        }
    }

    /** The visitor's file name without paths or control characters. */
    private static function name(string $raw): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', ' ', basename($raw)));

        return $name === '' ? 'file' : mb_substr($name, -160);
    }
}
