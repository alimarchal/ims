<?php

namespace App\Http\Controllers\Billing;

use App\Models\Student\Student;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\PaymentService;
use App\Services\Billing\StudentLedger;
use App\Services\Pdf\PdfFactory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Student ledger / statement (screen + printable PDF). */
class StatementController extends BillingController
{
    public function show(Request $request, Student $student, StudentLedger $ledger, PaymentService $payments): Response
    {
        return Inertia::render('Billing/Statement', [
            'student' => self::student($student),
            'statement' => $ledger->statement($student),
            'credit' => $payments->credit($student),
            'can' => ['collect' => $request->user()->can('payments.collect'), 'enrol' => $request->user()->can('enrollments.create')],
        ]);
    }

    public function pdf(Request $request, Student $student, BillingDocuments $docs): HttpResponse
    {
        return PdfFactory::inline($docs->statement($student, $request->boolean('bw')), 'statement-'.$student->admission_no.'.pdf');
    }
}
