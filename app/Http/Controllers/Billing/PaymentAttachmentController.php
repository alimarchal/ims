<?php

namespace App\Http\Controllers\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Billing\Payment;
use App\Models\Billing\PaymentAttachment;
use App\Services\Billing\PaymentFiles;
use App\Services\Students\StudentFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Proof files of a receipt. The payment is bound under the tenant scopes, so a file of another branch or institute is a 404. Files are
 * streamed with no-store and nosniff, never through a public URL.
 */
class PaymentAttachmentController extends BillingController
{
    public function store(Request $request, Payment $payment, PaymentFiles $files): JsonResponse|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.PaymentFiles::MAX_KB, 'mimes:'.PaymentFiles::MIMES]]);
        if ($payment->attachments()->count() >= PaymentFiles::MAX_PER_PAYMENT) {
            throw new RuleViolation('attachment_limit', __('This receipt already has :n files.', ['n' => PaymentFiles::MAX_PER_PAYMENT]));
        }
        $a = $files->store($payment, $request->file('file'), $request->user());

        return $request->wantsJson() ? response()->json(['id' => $a->id], 201) : back(303)->with('success', __('File attached.'));
    }

    public function show(Request $request, Payment $payment, string $attachment): StreamedResponse
    {
        $a = PaymentAttachment::query()->where('payment_id', $payment->id)->whereKey($attachment)->firstOrFail();
        $disk = StudentFiles::disk($a->disk);
        abort_unless($disk->exists($a->path), 404);

        return $disk->response($a->path, $payment->number.'-'.substr($a->id, -6).'.'.pathinfo($a->path, PATHINFO_EXTENSION), [
            'Content-Type' => $a->mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }
}
