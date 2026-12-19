<?php

namespace App\Listeners\Messaging;

use App\Events\Billing\PaymentPosted;
use App\Models\Billing\Payment;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\RuleDefaults;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** PaymentPosted -> "payment received" message with the receipt (PDF attached to e-mail when the billing module stored one). */
class SendReceiptMessage
{
    public function __construct(private readonly Messenger $messenger, private readonly CurrentTenant $tenant) {}

    public function handle(PaymentPosted $event): void
    {
        try {
            $channels = RuleDefaults::channelsFor($event->companyId, 'payment_received', $event->branchId);

            if ($channels === []) {
                return;
            }

            $this->tenant->runAs($event->companyId, null, function () use ($event, $channels): void {
                $payment = Payment::query()->with('student')->find($event->paymentId);

                if ($payment === null || $payment->student === null || $payment->status->value !== 'posted') {
                    return;
                }

                $balance = (float) DB::table('invoices')->forCompany($event->companyId)->where('student_id', $payment->student_id)
                    ->whereIn('status', ['issued', 'partial'])->sum('balance');
                $pdf = 'receipts/'.$payment->id.'.pdf';

                $this->messenger->queue('payment_received', $payment->student, [
                    'amount' => 'Rs '.number_format((float) $payment->amount), 'receipt_no' => $payment->number, 'balance' => 'Rs '.number_format($balance),
                    'receipt_link' => '', '_dedupe' => 'payment_received:'.$payment->id, '_extra' => ['payment_id' => $payment->id],
                ], $channels, Storage::disk('local')->exists($pdf) ? $pdf : null);
            });
        } catch (\Throwable $e) {
            report($e); // messaging must never break billing
        }
    }
}
