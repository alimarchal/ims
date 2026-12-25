<?php

namespace App\Listeners\Notifications;

use App\Events\Billing\InvoiceRepriced;
use App\Events\Billing\PaymentPosted;
use App\Events\Certificates\CertificateIssued;
use App\Events\Students\StudentAdmitted;
use App\Models\Lifecycle\LifecycleEvent;
use App\Models\Payroll\PayrollRun;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Notifications\NotificationDigest;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/**
 * Domain event -> in-app notification. Registered by class-string in NotificationServiceProvider (methods are not named
 * `handle`, so Laravel's listener auto-discovery does not register them twice). A failure here is reported, never thrown.
 */
class CreateNotifications
{
    public function __construct(private readonly Notifier $notifier, private readonly CurrentTenant $tenant, private readonly NotificationDigest $digest) {}

    /** student status => [level, English, Urdu] */
    private const STATUS = [
        'active' => ['success', 'active again', 'دوبارہ فعال'],
        'frozen' => ['warning', 'frozen', 'منجمد'],
        'inactive' => ['warning', 'inactive', 'غیر فعال'],
        'dropped' => ['warning', 'dropped', 'چھوڑ دیا'],
        'completed' => ['success', 'completed', 'مکمل'],
        'transferred' => ['info', 'transferred', 'منتقل'],
        'expelled' => ['warning', 'expelled', 'خارج'],
    ];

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

    /**
     * New enrolment, or a changed STUDENT status, from the history row every path writes (dialog, bulk action, nightly completion). Collected
     * in the digest: a bulk change is one summary. Admission has its own alert; enrolment-level rows repeat the student-level one.
     */
    public function onLifecycle(LifecycleEvent $e, int|string|null $actorId): void
    {
        Notifier::safely(function () use ($e, $actorId): void {
            $enrolled = $e->event === 'enrolled';
            if (! $enrolled && ($e->enrollment_id !== null || $e->from_status === null || $e->to_status === null)) {
                return;
            }

            $s = DB::table('students')->where('id', $e->student_id)->where('company_id', $e->company_id)->first(['first_name', 'last_name']);
            if ($s === null) {
                return;
            }

            $who = trim($s->first_name.' '.($s->last_name ?? ''));
            [$company, $branch] = [(string) $e->company_id, $e->branch_id === null ? null : (string) $e->branch_id];
            $permission = $enrolled ? 'enrollments.view' : 'lifecycle.manage';
            $send = fn (ImsNotification $n) => $this->notifier->toUsers(
                $this->notifier->recipients($permission, $company, $branch)->reject(fn (User $u) => $actorId !== null && $u->id === (int) $actorId), $n);

            if ($enrolled) {
                $title = ['en' => 'New enrolment', 'ur' => 'نیا اندراج'];
                $program = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->where('e.id', $e->enrollment_id)->value('p.name');
                $this->digest->add("enrolled:{$company}:{$branch}", (string) $e->enrollment_id,
                    new ImsNotification('success', $title, ['en' => "{$who} was enrolled in {$program}.", 'ur' => "{$who} کا {$program} میں اندراج ہو گیا۔"],
                        '/enrollments/'.$e->enrollment_id, 'students', $company, $branch, 'enrolled:'.$e->enrollment_id),
                    $send,
                    fn (int $n) => new ImsNotification('success', $title, ['en' => "{$n} students were enrolled.", 'ur' => "{$n} طلبہ کا اندراج ہو گیا۔"],
                        '/enrollments', 'students', $company, $branch, 'enrolled:many:'.$e->id));

                return;
            }

            $statusId = DB::table('student_statuses')->where('company_id', $company)->where('code', $e->to_status)->value('id');
            [$level, $en, $ur] = self::STATUS[$e->to_status] ?? ['info', str_replace('_', ' ', $e->to_status), $e->to_status];
            $title = ['en' => 'Student status changed', 'ur' => 'طالب علم کی حیثیت بدل گئی'];
            $this->digest->add("status:{$company}:{$branch}:{$e->to_status}", (string) $e->student_id,
                new ImsNotification($level, $title, ['en' => "{$who} is now {$en}.", 'ur' => "{$who} کی نئی حیثیت: {$ur}۔"],
                    '/students/'.$e->student_id, 'students', $company, $branch, 'status:'.$e->id),
                $send,
                fn (int $n) => new ImsNotification($level, $title, ['en' => "{$n} students are now {$en}.", 'ur' => "{$n} طلبہ کی نئی حیثیت: {$ur}۔"],
                    '/students?filter[status]='.$statusId, 'students', $company, $branch, 'status:many:'.$e->id));
        });
    }

    /** A prepared (draft) payroll waits for somebody who may approve it. */
    public function onPayrollPrepared(PayrollRun $r): void
    {
        Notifier::safely(function () use ($r): void {
            if (($r->status ?? 'draft') !== 'draft') {
                return;
            }
            $this->notifier->toPermission('payroll.approve', $r->company_id, $r->branch_id, new ImsNotification('urgent',
                ['en' => 'Payroll waits for approval', 'ur' => 'تنخواہیں منظوری کی منتظر'],
                ['en' => "Payroll {$r->title()} is ready to be checked and approved.", 'ur' => "{$r->title(true)} کی تنخواہیں جانچ اور منظوری کے لیے تیار ہیں۔"],
                '/payroll/runs/'.$r->id, 'payroll', $r->company_id, $r->branch_id, 'payroll-draft:'.$r->id));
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
