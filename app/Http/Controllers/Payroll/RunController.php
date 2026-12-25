<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\PayrollItemType;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Services\Payroll\CarryForward;
use App\Services\Payroll\Paisa;
use App\Services\Payroll\PayExplain;
use App\Services\Payroll\PayPeriod;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollDocuments;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollSettings;
use App\Services\Payroll\SecurityLedger;
use App\Services\Pdf\PdfFactory;
use App\Support\Database\Sql;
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
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Payroll runs: list, new run (month + branch), preview with drill-down, adjustments, approve / undo, pay, payslips, CSV. */
class RunController extends PayrollController
{
    public function index(Request $request): Response
    {
        $rows = QueryBuilder::for(PayrollRun::query()->with(['branch:id,name', 'onlyProfile:id,name'])
            ->withCount('lines')->withSum(['lines as net_total' => fn ($q) => $q->where('net', '>', 0)], 'net')
            ->withCount(['lines as paid_count' => fn ($q) => $q->whereNotNull('paid_on')]))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where('number', Sql::ilike(), '%'.addcslashes(trim((string) $v), '%_\\').'%')),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect(is_array($v) ? $v : explode(',', (string) $v), ['draft', 'posted', 'paid']))),
                AllowedFilter::callback('branch', fn ($q, $v) => $q->whereIn('branch_id', array_filter(explode(',', is_array($v) ? implode(',', $v) : (string) $v), fn ($id) => Str::isUuid($id)))),
                AllowedFilter::callback('month', fn ($q, $v) => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $v) === 1 ? $q->whereDate('period', $v.'-01') : $q),
                AllowedFilter::callback('year', fn ($q, $v) => ctype_digit((string) $v) ? $q->whereRaw('extract(year from period) = ?', [(int) $v]) : $q),
            ])
            ->allowedSorts([AllowedSort::field('period', 'starts_on'), 'number'])->defaultSort(AllowedSort::field('period', 'starts_on')->defaultDirection('desc'))->orderByDesc('number')
            ->paginate($this->perPage($request))->withQueryString();

        $companyId = (string) $this->tenant()->companyId();

        return Inertia::render('Payroll/Runs/Index', [
            'runs' => $this->page($rows, fn (PayrollRun $r) => [
                'id' => $r->id, 'number' => $r->number, 'period' => $r->period->toDateString(), 'from' => $r->starts_on->toDateString(), 'to' => $r->ends_on->toDateString(), 'only' => $r->onlyProfile?->name, 'branch' => $r->branch?->name, 'status' => $r->status,
                'people' => (int) $r->lines_count, 'net' => (string) ($r->net_total ?? '0'), 'paid' => (int) $r->paid_count, 'voucher' => $r->voucher_number,
            ]),
            'branches' => $this->branchOptions($request),
            'months' => PayrollRun::query()->distinct()->orderByDesc('period')->limit(60)->pluck('period')->map(fn ($p) => CarbonImmutable::parse($p)->format('Y-m'))->all(),
            'next' => (object) ($request->user()->can('payroll.manage') ? collect($this->branchOptions($request))->mapWithKeys(fn (array $b) => [$b['value'] => PayPeriod::next($companyId, $b['value'])])->all() : []),
            'settings' => ['basis' => PayrollSettings::basis($companyId), 'fee_kinds' => PayrollSettings::feeKinds($companyId), 'kinds' => PayrollSettings::KINDS, 'start_day' => PayrollSettings::startDay($companyId)],
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required_without:from', 'nullable', 'date_format:Y-m'],
            'from' => ['required_with:to', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'skip_gap' => ['boolean'],
            'branch_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $run = $runs->create($this->targetBranch($request, $data['branch_id'] ?? null), $data['month'] ?? null, $request->user(), $data['notes'] ?? null,
            isset($data['from']) ? [$data['from'], $data['to']] : null, (bool) ($data['skip_gap'] ?? false));

        return Flash::route('payroll.runs.show', 'success', __('Payroll :m worked out. Check it, then approve.', ['m' => $run->title()]), ['run' => $run->id]);
    }

    public function show(Request $request, PayrollRun $run): Response
    {
        $run->load(['branch:id,name', 'onlyProfile:id,name']);
        $lines = PayrollRunLine::query()->where('run_id', $run->id)->with(['items' => fn ($q) => $q->orderBy('sort')->orderBy('label')])->orderBy('name')->get();
        $leftOut = DB::table('payroll_share_basis')->where('run_id', $run->id)->where('left_out', true)->groupBy('line_id')
            ->selectRaw('line_id, COUNT(DISTINCT student_id) AS n, SUM(share_amount) AS share')->get()->keyBy('line_id');
        $draft = $run->status === 'draft';
        $end = $run->ends_on->toDateString();
        $company = (string) $run->company_id;
        // money of earlier payslips below zero that this payroll did not take off (yet)
        $owed = CarryForward::balances($company, (string) $run->branch_id, $lines->pluck('profile_id')->all(), $run);
        $left = DB::table('payroll_profiles')->whereIn('id', $lines->pluck('profile_id'))->whereNotNull('left_on')->pluck('left_on', 'id');
        $below = function (PayrollRunLine $l) use ($owed): int {
            $taken = $l->items->filter(fn (PayrollRunItem $i) => $i->meta['carried'] ?? false)->sum(fn (PayrollRunItem $i) => Paisa::of($i->amount));

            return ($owed[$l->profile_id] ?? 0) - $taken + max(0, -Paisa::of($l->net));
        };
        $settle = fn (PayrollRunLine $l) => ! $draft || ! $left->has($l->profile_id) || $below($l) === 0 ? 0 : max(0, min($below($l),
            SecurityLedger::balanceCents($company, $l->profile_id, (string) $run->branch_id) - $l->items->where('kind', 'release')->sum(fn (PayrollRunItem $i) => Paisa::of($i->amount))));
        $shareAuto = DB::table('payroll_share_basis')->where('run_id', $run->id)->where('left_out', false)->where('share_amount', '>', 0)->groupBy('line_id')->selectRaw('line_id, SUM(share_amount) AS total')->pluck('total', 'line_id');
        $advances = $draft ? DB::table('payroll_advances')->where('company_id', $company)->where('branch_id', $run->branch_id)->where('status', 'active')
            ->whereIn('profile_id', $lines->pluck('profile_id'))->orderBy('given_on')->get(['id', 'profile_id', 'given_on', 'amount'])->groupBy('profile_id') : collect();
        $sum = fn (string $col) => number_format((float) $lines->sum(fn ($l) => (float) $l->{$col}), 2, '.', '');

        return Inertia::render('Payroll/Runs/Show', [
            'run' => [
                'id' => $run->id, 'number' => $run->number, 'from' => $run->starts_on->toDateString(), 'to' => $run->ends_on->toDateString(), 'only' => $run->onlyProfile?->name, 'branch' => $run->branch?->name, 'status' => $run->status,
                'basis' => $run->basis, 'share_from' => $run->share_from->toDateString(), 'computed_at' => $run->computed_at?->toIso8601String(),
                'posted_at' => $run->posted_at?->toIso8601String(), 'voucher' => $run->voucher_number, 'notes' => $run->notes,
                'totals' => ['people' => $lines->count(), 'earnings' => $sum('earnings'), 'deductions' => $sum('deductions'), 'retention' => $sum('retention'),
                    'recovery' => $sum('recovery'), 'net' => number_format((float) $lines->sum(fn ($l) => max(0, (float) $l->net)), 2, '.', ''), 'paid' => $lines->whereNotNull('paid_on')->count(),
                    'paid_amount' => number_format((float) $lines->whereNotNull('paid_on')->sum(fn ($l) => (float) $l->net), 2, '.', '')],
            ],
            'warnings' => [
                'early' => $draft && CarbonImmutable::today()->toDateString() < $end ? $end : null,
                'left_out' => ['students' => (int) $leftOut->sum('n'), 'amount' => Paisa::money($leftOut->sum(fn ($r) => Paisa::of($r->share)))],
                'over_cut' => array_map(Paisa::money(...), $draft ? PayrollRunService::cutsAbovePay($lines->pluck('id')->all()) : []),
                'unshared' => $draft ? app(PayrollCalculator::class)->unshared($run) : [],
            ],
            'lines' => $lines->map(fn (PayrollRunLine $l) => [
                'id' => $l->id, 'name' => $l->name, 'designation' => $l->designation, 'earnings' => (string) $l->earnings, 'deductions' => (string) $l->deductions,
                'retention' => (string) $l->retention, 'recovery' => (string) $l->recovery, 'net' => (string) $l->net,
                'paid_on' => $l->paid_on?->toDateString(), 'paid_method' => $l->paid_method, 'payment_voucher' => $l->payment_voucher, 'left_out' => (int) ($leftOut->get($l->id)?->n ?? 0),
                'left_on' => $left[$l->profile_id] ?? null, 'carry' => Paisa::money($below($l)), 'settle' => Paisa::money($settle($l)),
                'by_hand' => $l->by_hand, 'hand_reason' => $l->hand_reason, 'auto_net' => $l->auto_net, 'hand_auto_net' => $l->hand_auto_net,
                'share_auto' => (string) ($shareAuto[$l->id] ?? '0.00'), 'share' => Paisa::money($l->items->where('kind', 'share')->sum(fn (PayrollRunItem $i) => Paisa::of($i->amount))),
                'advances' => $advances->get($l->profile_id, collect())->map(fn ($a) => ['id' => $a->id, 'label' => CarbonImmutable::parse($a->given_on)->format('d-M-Y').' · Rs '.number_format((float) $a->amount)])->values()->all(),
                'items' => $l->items->map(fn (PayrollRunItem $i) => ['id' => $i->id, 'kind' => $i->kind, 'label' => $i->label, 'amount' => (string) $i->amount, 'auto_amount' => $i->auto_amount,
                    'qty' => $i->qty, 'rate' => $i->rate, 'percent' => $i->percent, 'basis' => $i->basis, 'is_manual' => $i->is_manual, 'reason' => $i->reason,
                    'how' => PayExplain::how(['meta' => $i->meta] + $i->getAttributes(), app()->getLocale() === 'ur')])->all(),
            ])->all(),
            'item_types' => $run->status === 'draft' ? PayrollItemType::options() : [],
            // people of the branch without a payslip here (payslip by hand)
            'people' => $draft && $request->user()->can('payroll.manage') ? PayrollProfile::query()->where('branch_id', $run->branch_id)->whereNotIn('id', $lines->pluck('profile_id'))
                ->where(fn ($q) => $q->where('is_active', true)->orWhereNotNull('left_on'))->orderBy('name')->limit(500)->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all() : [],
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
            ->leftJoin('payroll_share_holds as h', fn ($j) => $j->on('h.run_id', '=', 'b.run_id')->on('h.profile_id', '=', 'b.profile_id')->on('h.student_id', '=', 'b.student_id'))
            ->orderBy('s.first_name')->orderByRaw(Sql::order('s.last_name'))->orderBy('b.basis_on')->limit(500)
            ->get(['b.basis_on', 'b.fee_amount', 'b.weight_share', 'b.percent', 'b.share_amount', 's.admission_no', 's.first_name', 's.last_name', 'i.number as invoice',
                'p.number as receipt', 'c.name as course', 'il.enrollment_item_id',
                'b.student_id', 'b.left_out', 'h.reason as left_out_reason']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'date' => $r->basis_on, 'student' => trim($r->first_name.' '.$r->last_name), 'admission_no' => $r->admission_no, 'course' => $r->course,
            'invoice' => $r->invoice, 'receipt' => $r->receipt, 'fee' => $r->fee_amount, 'weight' => $r->weight_share, 'percent' => $r->percent, 'share' => $r->share_amount,
            'student_id' => $r->student_id, 'left_out' => (bool) $r->left_out, 'left_out_reason' => $r->left_out ? $r->left_out_reason : null,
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
            'name' => ['nullable', 'string', 'max:80'],
        ]);
        $runs->addAdjustment($run, $line, $data['kind'], (string) $data['amount'], $data['reason'], $request->user(), $data['name'] ?? null);

        return Flash::back('success', __('Adjustment added.'));
    }

    /** Leave a student out of this person's fee share this month. */
    public function leaveOut(Request $request, PayrollRun $run, PayrollRunLine $line, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate(['student_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $runs->leaveOut($run, $line, $data['student_id'], $data['reason'], $request->user());

        return Flash::back('success', __('Left out this month. The next payroll offers this fee again.'));
    }

    public function putBack(PayrollRun $run, PayrollRunLine $line, string $student, PayrollRunService $runs): RedirectResponse
    {
        $runs->putBack($run, $line, $student);

        return Flash::back('success', __('Put back into this payroll.'));
    }

    public function removeAdjustment(PayrollRun $run, PayrollRunItem $item, PayrollRunService $runs): RedirectResponse
    {
        abort_unless(PayrollRunLine::query()->whereKey($item->line_id)->where('run_id', $run->id)->exists(), 404);
        $runs->removeAdjustment($run, $item);

        return Flash::back('success', __('Adjustment removed.'));
    }

    /** Payslip made by hand: the lines wanted, with one reason. */
    public function byHand(Request $request, PayrollRun $run, PayrollRunLine $line, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'items' => ['present', 'array', 'max:100'],
            'items.*.id' => ['nullable', 'uuid', 'distinct'],
            'items.*.kind' => ['required_without:items.*.id', 'nullable', 'string', 'max:20'],
            'items.*.name' => ['nullable', 'string', 'max:80'],
            'items.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'items.*.advance_id' => ['nullable', 'uuid'],
        ]);
        $runs->setByHand($run, $line, $data['items'], $data['reason'], $request->user());

        return Flash::back('success', __('Payslip saved by hand. Working the payroll out again does not change it.'));
    }

    public function automatic(PayrollRun $run, PayrollRunLine $line, PayrollRunService $runs): RedirectResponse
    {
        $runs->backToAutomatic($run, $line);

        return Flash::back('success', __('The payslip is worked out automatically again.'));
    }

    public function addByHand(Request $request, PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate(['profile_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $line = $runs->addByHand($run, $data['profile_id'], $data['reason'], $request->user());

        return Flash::back('success', __('Payslip of :name added. Open it and enter its lines.', ['name' => $line->name]));
    }

    public function approveAlone(Request $request, PayrollRun $run, PayrollRunLine $line, PayrollRunService $runs): RedirectResponse
    {
        $own = $runs->approveAlone($run, $line, $request->user(), $this->cutsOk($request));

        return Flash::route('payroll.runs.show', 'success', __('Payslip of :name approved. It can be paid now.', ['name' => $line->name]), ['run' => $own->id]);
    }

    /** Payslips the user confirmed although the cuts are higher than the pay. @return list<string> */
    private function cutsOk(Request $request): array
    {
        return array_values($request->validate(['cuts_ok' => ['nullable', 'array', 'max:500'], 'cuts_ok.*' => ['uuid']])['cuts_ok'] ?? []);
    }

    public function post(Request $request, PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $run = $runs->post($run, $request->user(), $this->cutsOk($request));

        return Flash::back('success', $run->voucher_number === null ? __('Payroll approved. There was nothing to book, so it has no voucher.') : __('Payroll approved and posted (voucher :v).', ['v' => $run->voucher_number]));
    }

    public function unpost(Request $request, PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $draft = $runs->unpost($run, $data['reason'], $request->user());
        $done = __('Approval undone: the voucher was reversed and the payroll is a draft again.');

        // a payslip approved alone went back into the draft of its days
        return $draft->id === $run->id ? Flash::back('success', $done) : Flash::route('payroll.runs.show', 'success', $done, ['run' => $draft->id]);
    }

    public function destroy(PayrollRun $run, PayrollRunService $runs): RedirectResponse
    {
        $runs->delete($run);

        return Flash::route('payroll.runs.index', 'success', __('Draft payroll deleted.'));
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
        foreach (PayrollRunLine::query()->where('run_id', $run->id)->whereNull('paid_on')->where('net', '>=', 0)->orderBy('name')->get() as $line) {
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

        return PdfFactory::inline($docs->payslips($run, $lines, $request->query('lang') === 'ur', $request->boolean('bw', true), PdfFactory::paper($request->query('format'))), 'payslips-'.$run->number.'.pdf');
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
                fputcsv($out, [$run->number, $run->title(), $l->name, $l->designation, $k(['base']), number_format((float) $k(['share']) - (float) $k(['clawback']), 2, '.', ''),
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
}
