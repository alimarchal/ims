<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Services\Payroll\PayrollDocuments;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollSettings;
use App\Services\Pdf\PdfFactory;
use App\Support\Flash;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Payroll runs: list, new run (month + branch), preview with drill-down, adjustments, approve / undo, pay, payslips, CSV. */
class RunController extends PayrollController
{
    public function index(Request $request): Response
    {
        $rows = QueryBuilder::for(PayrollRun::query()->with('branch:id,name')
            ->withCount('lines')->withSum('lines as net_total', 'net')
            ->withCount(['lines as paid_count' => fn ($q) => $q->whereNotNull('paid_on')]))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where('number', 'ilike', '%'.addcslashes(trim((string) $v), '%_\\').'%')),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect(explode(',', (string) $v), ['draft', 'posted', 'paid']))),
                AllowedFilter::callback('year', fn ($q, $v) => ctype_digit((string) $v) ? $q->whereRaw('extract(year from period) = ?', [(int) $v]) : $q),
            ])
            ->allowedSorts(['period', 'number'])->defaultSort('-period')
            ->paginate($this->perPage($request))->withQueryString();

        $companyId = (string) $this->tenant()->companyId();

        return Inertia::render('Payroll/Runs/Index', [
            'runs' => $this->page($rows, fn (PayrollRun $r) => [
                'id' => $r->id, 'number' => $r->number, 'period' => $r->period->toDateString(), 'branch' => $r->branch?->name, 'status' => $r->status,
                'people' => (int) $r->lines_count, 'net' => (string) ($r->net_total ?? '0'), 'paid' => (int) $r->paid_count, 'voucher' => $r->voucher_number,
            ]),
            'branches' => $this->branchOptions($request),
            'next_month' => $this->suggestMonth(),
            'settings' => ['basis' => PayrollSettings::basis($companyId), 'fee_kinds' => PayrollSettings::feeKinds($companyId), 'kinds' => PayrollSettings::KINDS],
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $run = $runs->create($this->targetBranch($request, $data['branch_id'] ?? null), $data['month'], $request->user(), $data['notes'] ?? null);

        return Flash::route('payroll.runs.show', 'success', __('Payroll :m worked out. Check it, then approve.', ['m' => $run->period->format('F Y')]), ['run' => $run->id]);
    }

    public function show(Request $request, PayrollRun $run): Response
    {
        $run->load('branch:id,name');
        $lines = PayrollRunLine::query()->where('run_id', $run->id)->with(['items' => fn ($q) => $q->orderBy('sort')->orderBy('label')])->orderBy('name')->get();
        $sum = fn (string $col) => number_format((float) $lines->sum(fn ($l) => (float) $l->{$col}), 2, '.', '');

        return Inertia::render('Payroll/Runs/Show', [
            'run' => [
                'id' => $run->id, 'number' => $run->number, 'period' => $run->period->toDateString(), 'branch' => $run->branch?->name, 'status' => $run->status,
                'basis' => $run->basis, 'share_from' => $run->share_from->toDateString(), 'computed_at' => $run->computed_at?->toIso8601String(),
                'posted_at' => $run->posted_at?->toIso8601String(), 'voucher' => $run->voucher_number, 'notes' => $run->notes,
                'totals' => ['people' => $lines->count(), 'earnings' => $sum('earnings'), 'deductions' => $sum('deductions'), 'retention' => $sum('retention'),
                    'recovery' => $sum('recovery'), 'net' => $sum('net'), 'paid' => $lines->whereNotNull('paid_on')->count(),
                    'paid_amount' => number_format((float) $lines->whereNotNull('paid_on')->sum(fn ($l) => (float) $l->net), 2, '.', '')],
            ],
            'lines' => $lines->map(fn (PayrollRunLine $l) => [
                'id' => $l->id, 'name' => $l->name, 'designation' => $l->designation, 'earnings' => (string) $l->earnings, 'deductions' => (string) $l->deductions,
                'retention' => (string) $l->retention, 'recovery' => (string) $l->recovery, 'net' => (string) $l->net,
                'paid_on' => $l->paid_on?->toDateString(), 'paid_method' => $l->paid_method, 'payment_voucher' => $l->payment_voucher,
                'items' => $l->items->map(fn (PayrollRunItem $i) => ['id' => $i->id, 'kind' => $i->kind, 'label' => $i->label, 'amount' => (string) $i->amount,
                    'qty' => $i->qty, 'rate' => $i->rate, 'percent' => $i->percent, 'basis' => $i->basis, 'is_manual' => $i->is_manual, 'reason' => $i->reason])->all(),
            ])->all(),
            'can' => $this->can($request) + ['unpost' => $run->status === 'posted' && $lines->whereNotNull('paid_on')->isEmpty()],
        ]);
    }

    /** Where a fee share came from (students, receipts, dates): the drill-down of one payslip. */
    public function basis(PayrollRun $run, PayrollRunLine $line): JsonResponse
    {
        $rows = DB::table('payroll_share_basis as b')
            ->leftJoin('students as s', 's.id', '=', 'b.student_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'b.invoice_id')
            ->leftJoin('payments as p', 'p.id', '=', 'b.payment_id')
            ->leftJoin('courses as c', 'c.id', '=', 'b.course_id')
            ->leftJoin('invoice_lines as il', 'il.id', '=', 'b.invoice_line_id')
            ->where('b.company_id', $run->company_id)->where('b.run_id', $run->id)->where('b.line_id', $line->id)
            ->orderBy('b.basis_on')->orderBy('s.first_name')->limit(500)
            ->get(['b.basis_on', 'b.fee_amount', 'b.weight_share', 'b.percent', 'b.share_amount', 's.admission_no', 's.first_name', 's.last_name', 'i.number as invoice',
                'p.number as receipt', 'c.name as course', 'il.enrollment_item_id']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'date' => $r->basis_on, 'student' => trim($r->first_name.' '.$r->last_name), 'admission_no' => $r->admission_no, 'course' => $r->course,
            'invoice' => $r->invoice, 'receipt' => $r->receipt, 'fee' => $r->fee_amount, 'weight' => $r->weight_share, 'percent' => $r->percent, 'share' => $r->share_amount,
            'item' => (float) $r->weight_share < 1 ? $r->enrollment_item_id : null,
        ])->all()]);
    }

    public function recalculate(PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $runs->recalculate($run);

        return Flash::back('success', __('Payroll worked out again.'));
    }

    public function adjust(Request $request, PayrollRun $run, PayrollRunLine $line, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:bonus,allowance,deduction,release'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $runs->addAdjustment($run, $line, $data['kind'], (string) $data['amount'], $data['reason'], $request->user());

        return Flash::back('success', __('Adjustment added.'));
    }

    public function removeAdjustment(PayrollRun $run, PayrollRunItem $item, PayrollRunService $runs): RedirectResponse
    {
        abort_unless(PayrollRunLine::query()->whereKey($item->line_id)->where('run_id', $run->id)->exists(), 404);
        $runs->removeAdjustment($run, $item);

        return Flash::back('success', __('Adjustment removed.'));
    }

    public function post(Request $request, PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $run = $runs->post($run, $request->user());

        return Flash::back('success', __('Payroll approved and posted (voucher :v).', ['v' => $run->voucher_number]));
    }

    public function unpost(Request $request, PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $runs->unpost($run, $data['reason'], $request->user());

        return Flash::back('success', __('Approval undone: the voucher was reversed and the payroll is a draft again.'));
    }

    public function destroy(PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $runs->delete($run);

        return Flash::route('payroll.index', 'success', __('Draft payroll deleted.'));
    }

    public function pay(Request $request, PayrollRun $run, PayrollRunLine $line, PayrollRunService $runs): RedirectResponse
    {
        $data = $this->payData($request);
        $runs->pay($run, $line, $data['method'], $data['date'], $data['reference'] ?? null, $request->user());

        return Flash::back('success', __(':name paid.', ['name' => $line->name]));
    }

    public function payAll(Request $request, PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $data = $this->payData($request);
        $n = 0;
        foreach (PayrollRunLine::query()->where('run_id', $run->id)->whereNull('paid_on')->orderBy('name')->get() as $line) {
            $runs->pay($run, $line, $data['method'], $data['date'], $data['reference'] ?? null, $request->user());
            $n++;
        }

        return Flash::back('success', trans_choice('{0} Nothing left to pay.|{1} One salary paid.|[2,*] :count salaries paid.', $n, ['count' => $n]));
    }

    public function payslips(Request $request, PayrollRun $run, PayrollDocuments $docs): HttpResponse
    {
        $line = $request->query('line');
        $lines = PayrollRunLine::query()->where('run_id', $run->id)->when(is_string($line) && Str::isUuid($line), fn ($q) => $q->whereKey($line))->orderBy('name')->get();
        abort_if($lines->isEmpty(), 404);

        return PdfFactory::inline($docs->payslips($run, $lines, $request->query('lang') === 'ur', $request->boolean('bw', true)), 'payslips-'.$run->number.'.pdf');
    }

    public function summary(Request $request, PayrollRun $run, PayrollDocuments $docs): HttpResponse
    {
        return PdfFactory::inline($docs->summary($run, $request->boolean('bw', true)), 'payroll-summary-'.$run->number.'.pdf');
    }

    public function export(PayrollRun $run): StreamedResponse
    {
        $lines = PayrollRunLine::query()->where('run_id', $run->id)->with('items')->orderBy('name')->get();

        return response()->streamDownload(function () use ($lines, $run) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Payroll', 'Month', 'Name', 'Designation', 'Basic', 'Fee share', 'Classes / hours / students', 'Allowances & bonus', 'Deductions', 'Security held', 'Advance recovered', 'Net', 'Paid on', 'Method']);
            foreach ($lines as $l) {
                $k = fn (array $kinds) => number_format((float) $l->items->whereIn('kind', $kinds)->sum(fn ($i) => (float) $i->amount), 2, '.', '');
                fputcsv($out, [$run->number, $run->period->format('Y-m'), $l->name, $l->designation, $k(['base']), number_format((float) $k(['share']) - (float) $k(['clawback']), 2, '.', ''),
                    $k(['per_class', 'per_hour', 'per_student']), $k(['allowance', 'bonus', 'release']), $k(['absence', 'fine', 'deduction']), (string) $l->retention, (string) $l->recovery,
                    (string) $l->net, $l->paid_on?->toDateString(), $l->paid_method]);
            }
            fclose($out);
        }, 'payroll-'.$run->number.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{method: string, date: string, reference?: ?string} */
    private function payData(Request $request): array
    {
        return $request->validate([
            'method' => ['required', 'in:cash,bank'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);
    }

    private function suggestMonth(): string
    {
        $last = PayrollRun::query()->max('period');
        $month = $last ? CarbonImmutable::parse($last)->addMonth()->startOfMonth() : CarbonImmutable::now()->startOfMonth();

        return min($month, CarbonImmutable::now()->startOfMonth())->format('Y-m');
    }
}
