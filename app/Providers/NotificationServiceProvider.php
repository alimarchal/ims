<?php

namespace App\Providers;

use App\Listeners\Notifications\CreateNotifications;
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

    public function boot(): void
    {
        foreach (self::MAP as $event => $method) {
            if (class_exists($event)) {
                Event::listen($event, [CreateNotifications::class, $method]);
            }
        }
    }
}
