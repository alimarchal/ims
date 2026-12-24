<?php

namespace App\Providers;

use App\Listeners\Notifications\CreateNotifications;
use App\Models\Lifecycle\LifecycleEvent;
use App\Models\Payroll\PayrollRun;
use App\Services\Notifications\NotificationDigest;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
    /** event class-string => listener method. Unknown (not yet shipped) events are skipped, never fatal. */
    private const MAP = [
        'App\Events\Billing\PaymentPosted' => 'onPaymentPosted',
        'App\Events\Students\StudentAdmitted' => 'onStudentAdmitted',
        'App\Events\Certificates\CertificateIssued' => 'onCertificateIssued',
        'App\Events\Billing\InvoiceRepriced' => 'onInvoiceRepriced',
    ];

    public function register(): void
    {
        $this->app->singleton(NotificationDigest::class);
    }

    public function boot(): void
    {
        foreach (self::MAP as $event => $method) {
            if (class_exists($event)) {
                Event::listen($event, [CreateNotifications::class, $method]);
            }
        }

        // rows other modules write anyway; after commit, so a refused action never alerts anybody
        LifecycleEvent::created(fn (LifecycleEvent $e) => DB::afterCommit(fn () => app(CreateNotifications::class)->onLifecycle($e, auth()->id())));
        PayrollRun::created(fn (PayrollRun $r) => DB::afterCommit(fn () => app(CreateNotifications::class)->onPayrollPrepared($r)));

        // send what was collected: after the response, at the end of a command, after every queue job
        $flush = fn () => $this->app->make(NotificationDigest::class)->flush();
        $this->app->terminating($flush);
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], $flush);
    }
}
