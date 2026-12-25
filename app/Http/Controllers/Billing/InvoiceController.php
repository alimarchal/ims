<?php

namespace App\Http\Controllers\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Fee\FeeType;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\InvoiceService;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\StudentAccess;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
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

/** Invoice list / detail / edit before issue / issue now / void / print. */
class InvoiceController extends BillingController
{
    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today()->toDateString();

        $rows = QueryBuilder::for(Invoice::query()->with(['student:id,admission_no,first_name,last_name', 'enrollment:id,program_id', 'enrollment.program:id,code,name', 'branch:id,code']))
            ->allowedFilters([
                AllowedFilter::callback('q', function ($q, $v) {
                    $v = trim((string) $v);
                    $q->where(fn ($w) => $w->where('number', Sql::ilike(), addcslashes($v, '%_\\').'%')
                        ->orWhereIn('student_id', StudentAccess::ofDocuments()->select('id')->search($v)));
                }),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect(self::many($v), InvoiceStatus::values()))),
                AllowedFilter::callback('overdue', fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? $q->overdue($today) : $q),
                AllowedFilter::callback('discounted', fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? $q->where('discount_total', '>', 0) : $q),
                AllowedFilter::callback('program', fn ($q, $v) => $q->whereIn('enrollment_id', Enrollment::query()->select('id')->whereIn('program_id', self::uuids($v)))),
                AllowedFilter::callback('branch', fn ($q, $v) => $q->whereIn('branch_id', self::uuids($v))),
                self::dateFilter('due_from', 'due_date', '>='),
                self::dateFilter('due_to', 'due_date', '<='),
                self::dateFilter('issue_from', 'issue_date', '>='),
                self::dateFilter('issue_to', 'issue_date', '<='),
                self::amountFilter('balance_min', DB::raw(Invoice::OWED), '>='),
                self::amountFilter('balance_max', DB::raw(Invoice::OWED), '<='),
                AllowedFilter::callback('student', fn ($q, $v) => Str::isUuid((string) $v) ? $q->where('student_id', $v) : $q),
            ])
            ->allowedSorts(['due_date', 'issue_date', 'total',
                AllowedSort::callback('number', fn ($q, bool $desc) => $q->orderByRaw(Sql::order('number', $desc))),
                AllowedSort::callback('balance', fn ($q, bool $desc) => $q->orderByRaw(Invoice::OWED.($desc ? ' DESC' : ' ASC')))])
            ->defaultSort('-due_date')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Billing/Invoices/Index', [
            'invoices' => $this->page($rows, fn (Invoice $i) => $this->row($i, $today) + ['program' => $i->enrollment?->program?->name, 'branch' => $i->branch?->code, 'discount' => (string) $i->discount_total]),
            'programs' => $this->programOptions(),
            'branches' => $this->branchOptions(),
        ]);
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load(['student:id,admission_no,first_name,last_name', 'enrollment:id,program_id', 'enrollment.program:id,name',
            'lines.feeType:id,name,kind', 'lines.enrollmentDiscount.scheme:id,name', 'allocations.payment:id,number,received_on,method,status', 'creator:id,name', 'voider:id,name']);
        $user = $request->user();
        $editable = $invoice->status === InvoiceStatus::Scheduled;

        return Inertia::render('Billing/Invoices/Show', [
            'invoice' => $this->row($invoice, CarbonImmutable::today()->toDateString()) + [
                'subtotal' => (string) $invoice->subtotal, 'discount_total' => (string) $invoice->discount_total, 'fine_total' => (string) $invoice->fine_total,
                'program' => $invoice->enrollment?->program?->name, 'enrollment_id' => $invoice->enrollment_id,
                'void_reason' => $invoice->void_reason, 'voided_by' => $invoice->voider?->name, 'voided_at' => $invoice->voided_at?->toIso8601String(),
                'created_by' => $invoice->creator?->name,
                'lines' => $invoice->lines->map(fn ($l) => ['id' => $l->id, 'fee_type_id' => $l->fee_type_id, 'fee_type' => $l->feeType?->name,
                    'kind' => $l->feeType?->kind->value, 'description' => $l->description, 'qty' => $l->qty, 'unit_amount' => (string) $l->unit_amount,
                    'discount_amount' => (string) $l->discount_amount, 'amount' => (string) $l->amount,
                    'discount' => $l->enrollmentDiscount ? ['manual' => $l->enrollmentDiscount->isManual(), 'name' => $l->enrollmentDiscount->scheme?->name,
                        'type' => $l->enrollmentDiscount->type->value, 'value' => (string) $l->enrollmentDiscount->value] : null])->all(),
                'payments' => $invoice->allocations->map(fn ($a) => ['id' => $a->payment_id, 'number' => $a->payment?->number,
                    'date' => $a->payment?->received_on->toDateString(), 'method' => $a->payment?->method->label(), 'status' => $a->payment?->status->value,
                    'amount' => (string) $a->amount])->all(),
            ],
            'fee_types' => $editable ? FeeType::query()->where('is_active', true)->where('kind', '<>', 'fine')->orderBy('sort')->get(['id', 'name'])
                ->map(fn ($t) => ['value' => $t->id, 'label' => $t->name]) : [],
            'can' => [
                'edit' => $editable && $user->can('invoices.create'),
                'issue' => $editable && $user->can('invoices.create'),
                'void' => $invoice->status !== InvoiceStatus::Void && $user->can('invoices.void'),
                'due_date' => in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Partial], true) && $user->can('invoices.void'),
                'waive' => $user->can('invoices.void') ? InvoiceService::waivable($invoice) : '0.00',
                'collect' => in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Partial, InvoiceStatus::Scheduled], true) && $user->can('payments.collect'),
            ],
        ]);
    }

    public function update(Request $request, Invoice $invoice, InvoiceService $service): RedirectResponse
    {
        $data = $request->validate([
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:30'],
            'lines.*.id' => ['nullable', 'uuid'],
            'lines.*.fee_type_id' => ['nullable', 'uuid', 'required_without:lines.*.id'],
            'lines.*.description' => ['required', 'string', 'max:160'],
            'lines.*.qty' => ['nullable', 'integer', 'min:1', 'max:100'],
            'lines.*.unit_amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $service->updateScheduled($invoice, $data);

        return back()->with('success', __('Invoice saved.'));
    }

    public function issue(Invoice $invoice, InvoiceService $service): RedirectResponse
    {
        $service->issue($invoice, CarbonImmutable::today());

        return back()->with('success', __('Invoice issued.'));
    }

    public function void(Request $request, Invoice $invoice, InvoiceService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $service->void($invoice, $data['reason'], $request->user());

        return back()->with('success', __('Invoice voided.'));
    }

    public function waiveFine(Request $request, Invoice $invoice, InvoiceService $service): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $waived = $service->waiveFine($invoice, (string) $data['amount'], $data['reason']);

        return back()->with('success', __('Late fee of Rs :n waived.', ['n' => number_format((float) $waived, 2)]));
    }

    public function dueDate(Request $request, Invoice $invoice, InvoiceService $service): RedirectResponse
    {
        // a mistyped year would hide the invoice from every overdue list
        $data = $request->validate(['due_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today()->addYear()->toDateString()], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $service->changeDueDate($invoice, $data['due_date'], $data['reason']);

        return back()->with('success', __('Due date changed.'));
    }

    public function pdf(Request $request, Invoice $invoice, BillingDocuments $docs): HttpResponse
    {
        return PdfFactory::inline($docs->invoice($invoice, $request->boolean('bw'), PdfFactory::paper($request->query('format'))), 'invoice-'.($invoice->number ?? $invoice->id).'.pdf');
    }

    /** @return array<string, mixed> */
    private function row(Invoice $i, string $today): array
    {
        return [
            'id' => $i->id, 'number' => $i->number, 'status' => $i->status->value, 'student' => self::student($i->student),
            'issue_date' => $i->issue_date->toDateString(), 'due_date' => $i->due_date->toDateString(),
            'total' => (string) $i->total, 'paid' => (string) $i->paid_amount, 'balance' => (string) $i->balance,
            'overdue' => in_array($i->status, [InvoiceStatus::Issued, InvoiceStatus::Partial], true) && $i->due_date->toDateString() < $today,
        ];
    }
}
