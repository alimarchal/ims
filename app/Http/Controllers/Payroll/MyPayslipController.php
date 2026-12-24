<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunLine;
use App\Services\Payroll\PayrollDocuments;
use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** A teacher's own payslips (approved payrolls only), whatever branch paid them. Someone else's payslip = 404. */
class MyPayslipController extends PayrollController
{
    public function index(Request $request): Response
    {
        $companyId = (string) $this->tenant()->companyId();
        $profileIds = DB::table('payroll_profiles')->where('company_id', $companyId)->where('user_id', $request->user()->id)->pluck('id');
        $rows = DB::table('payroll_run_lines as l')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')->join('branches as b', 'b.id', '=', 'r.branch_id')
            ->where('l.company_id', $companyId)->whereIn('l.profile_id', $profileIds)->whereIn('r.status', ['posted', 'paid'])
            ->orderByDesc('r.starts_on')->limit(36)
            ->get(['l.id', 'r.number', 'r.starts_on', 'r.ends_on', 'b.name as branch', 'l.earnings', 'l.deductions', 'l.retention', 'l.recovery', 'l.net', 'l.paid_on', 'l.paid_method']);
        $security = DB::table('payroll_security_entries')->where('company_id', $companyId)->whereIn('profile_id', $profileIds)
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'retain' THEN amount ELSE -amount END), 0) AS held")->value('held');

        return Inertia::render('Payroll/My', [
            'payslips' => $rows->map(fn ($r) => (array) $r)->all(),
            'has_profile' => $profileIds->isNotEmpty(),
            'security_held' => (string) $security,
        ]);
    }

    public function pdf(Request $request, string $line, PayrollDocuments $docs): HttpResponse
    {
        $companyId = (string) $this->tenant()->companyId();
        $row = DB::table('payroll_run_lines as l')->join('payroll_profiles as p', 'p.id', '=', 'l.profile_id')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('l.company_id', $companyId)->where('l.id', $line)->where('p.user_id', $request->user()->id)->whereIn('r.status', ['posted', 'paid'])
            ->first(['l.id', 'l.run_id', 'r.branch_id']);
        abort_if($row === null, 404);

        return app(CurrentTenant::class)->runAs($companyId, $row->branch_id, function () use ($row, $docs, $request) {
            $run = PayrollRun::query()->findOrFail($row->run_id);
            $lines = PayrollRunLine::query()->whereKey($row->id)->get();

            return PdfFactory::inline($docs->payslips($run, $lines, $request->query('lang') === 'ur', $request->boolean('bw', true), PdfFactory::paper($request->query('format'))), 'payslip-'.$run->number.'.pdf');
        });
    }
}
