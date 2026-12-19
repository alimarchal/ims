<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Accounting\AccountingBridge;
use App\Services\Accounting\AccountingScope;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\PdfFactory;
use App\Services\Reporting\BusinessSummary;
use App\Services\Reports\Report;
use App\Services\Reports\ReportRegistry;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Overview > Business reports: the owner's decision page (profit, money, expenses, branches, fees) + links to every statement / report. */
class BusinessController extends Controller
{
    /** Registry reports that help decisions, in the order shown. */
    private const ANALYSIS = ['collection-efficiency', 'course-profitability', 'enrolment-trend', 'defaulters', 'fee-collection', 'discounts', 'slot-occupancy', 'branch-comparison', 'admissions', 'strength'];

    private const STATEMENTS = ['income-statement', 'balance-sheet', 'trial-balance', 'cash-book', 'bank-book', 'receivables', 'general-ledger'];

    public function index(Request $request, AccountingBridge $books): Response
    {
        $summary = $this->summary($request, $books);
        $user = $request->user();
        $registry = ReportRegistry::visibleTo($user);

        return Inertia::render('Reporting/Business', [
            'data' => $summary->build(),
            'selection' => $summary->scope->consolidated ? 'all' : $summary->scope->branchIds[0],
            'branches' => AccountingScope::options($user),
            'can_consolidate' => AccountingScope::canConsolidate($user),
            'statements' => $user->can('accounting.reports.view') ? self::STATEMENTS : [],
            'analysis' => collect(self::ANALYSIS)->filter(fn ($k) => isset($registry[$k]))
                ->map(fn ($k) => ['key' => $k, 'title' => $registry[$k]->title(), 'description' => $registry[$k]->description()])->values(),
        ]);
    }

    public function pdf(Request $request, AccountingBridge $books, PdfFactory $pdf): HttpResponse
    {
        $summary = $this->summary($request, $books);
        $data = $summary->build();
        $tenant = app(CurrentTenant::class);
        $branch = $summary->scope->consolidated ? __('All branches') : (string) DB::table('branches')->where('id', $summary->scope->branchIds[0])->value('name');

        $bytes = $pdf->fromView('reporting.business-pdf', ['d' => $data, 'company' => Company::query()->find($tenant->companyId()), 'branch' => $branch,
            'printedBy' => $request->user()->name], PdfFactory::A4, true, __('Business summary'));
        app(AuditLogger::class)->log('report.printed', null, ['report' => 'business', 'period' => $data['period']]);

        return PdfFactory::inline($bytes, 'business-'.$data['period']['from'].'-'.$data['period']['to'].'.pdf');
    }

    private function summary(Request $request, AccountingBridge $books): BusinessSummary
    {
        $branch = $request->query('branch');
        $scope = AccountingScope::forUser($request->user(), is_string($branch) ? $branch : null);

        return new BusinessSummary($request->user(), $scope, $request->only(['preset', 'from', 'to']), $books);
    }
}
