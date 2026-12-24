<?php

namespace App\Http\Controllers\Billing;

use App\Services\Billing\BillingDocuments;
use App\Services\Billing\PaymentService;
use App\Services\Billing\StudentLedger;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\StudentAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Student ledger / statement (screen + printable PDF). */
class StatementController extends BillingController
{
    public function show(Request $request, string $student, StudentLedger $ledger, PaymentService $payments): Response
    {
        $student = StudentAccess::billed($student);

        return Inertia::render('Billing/Statement', [
            'student' => self::student($student),
            'statement' => $ledger->statement($student),
            'credit' => $payments->credit($student),
            'can' => ['collect' => $request->user()->can('payments.collect'), 'enrol' => $request->user()->can('enrollments.create')],
        ]);
    }

    public function pdf(Request $request, string $student, BillingDocuments $docs): HttpResponse
    {
        $student = StudentAccess::billed($student);

        return PdfFactory::inline($docs->statement($student, $request->boolean('bw'), PdfFactory::paper($request->query('format'))), 'statement-'.$student->admission_no.'.pdf');
    }
}
