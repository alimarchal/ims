<?php

namespace App\Listeners\Notifications;

use App\Events\Billing\InvoiceRepriced;
use App\Events\Billing\PaymentPosted;
use App\Events\Certificates\CertificateIssued;
use App\Events\Students\StudentAdmitted;
use App\Notifications\ImsNotification;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/**
 * Domain event -> in-app notification. Registered by class-string in NotificationServiceProvider (methods are not named
 * `handle`, so Laravel's listener auto-discovery does not register them twice). A failure here is reported, never thrown.
 */
class CreateNotifications
{
    public function __construct(private readonly Notifier $notifier, private readonly CurrentTenant $tenant) {}

    /** "Payment received" for everyone who works the till or the books of that branch (urgent: bright earcon). */
    public function onPaymentPosted(PaymentPosted $e): void
    {
        Notifier::safely(function () use ($e): void {
            $row = DB::table('payments as p')->join('students as s', 's.id', '=', 'p.student_id')->where('p.id', $e->paymentId)->where('p.company_id', $e->companyId)
                ->select('p.number', 'p.amount', 's.first_name', 's.last_name')->first();

            if ($row === null) {
                return;
            }

            $amount = 'Rs '.number_format((float) $row->amount);
            $who = trim($row->first_name.' '.($row->last_name ?? ''));
            $n = new ImsNotification('urgent', ['en' => 'Payment received', 'ur' => 'ادائیگی موصول ہوئی'], ['en' => "{$amount} from {$who} (receipt {$row->number})", 'ur' => "{$who} سے {$amount} (رسید {$row->number})"],
                '/payments/'.$e->paymentId, 'payments', $e->companyId, $e->branchId, 'payment:'.$e->paymentId);

            // cashiers and accountants (collect or void rights); a user holding both still gets ONE row thanks to the dedupe key
            $this->notifier->toPermission('payments.collect', $e->companyId, $e->branchId, $n);
            $this->notifier->toPermission('payments.void', $e->companyId, $e->branchId, $n);
        });
    }

    public function onStudentAdmitted(StudentAdmitted $e): void
    {
        Notifier::safely(function () use ($e): void {
            $s = DB::table('students')->where('id', $e->studentId)->where('company_id', $e->companyId)->select('first_name', 'last_name')->first();

            if ($s === null) {
                return;
            }

            $who = trim($s->first_name.' '.($s->last_name ?? ''));
            $this->notifier->toPermission('students.update', $e->companyId, $e->branchId, new ImsNotification('success', ['en' => 'New admission', 'ur' => 'نیا داخلہ'],
                ['en' => "{$who} was admitted.", 'ur' => "{$who} کا داخلہ ہو گیا۔"], '/students/'.$e->studentId, 'students', $e->companyId, $e->branchId, 'admitted:'.$e->studentId));
        });
    }

    public function onCertificateIssued(CertificateIssued $e): void
    {
        Notifier::safely(function () use ($e): void {
            $this->notifier->toPermission('certificates.view', $e->companyId, $e->branchId, new ImsNotification('success', ['en' => 'Certificate issued', 'ur' => 'سرٹیفکیٹ جاری ہو گیا'],
                ['en' => 'A certificate was issued and is ready to print.', 'ur' => 'سرٹیفکیٹ جاری ہوا اور پرنٹ کے لیے تیار ہے۔'], '/certificates', 'certificates', $e->companyId, $e->branchId, 'certificate:'.$e->issueId));
        });
    }

    /** One warning per branch and day, however many invoices a fee revision touched. */
    public function onInvoiceRepriced(InvoiceRepriced $e): void
    {
        Notifier::safely(function () use ($e): void {
            $day = now()->toDateString();
            $this->notifier->toPermission('invoices.view', $e->companyId, $e->branchId, new ImsNotification('warning', ['en' => 'Invoice amounts changed', 'ur' => 'انوائس کی رقم تبدیل ہوئی'],
                ['en' => 'Some invoices were repriced (fee revision or edit). Check the invoices list.', 'ur' => 'کچھ انوائس کی رقم دوبارہ طے ہوئی ہے۔ انوائس فہرست دیکھیں۔'], '/invoices', 'invoices', $e->companyId, $e->branchId, "repriced:{$e->branchId}:{$day}"));
        });
    }
}
