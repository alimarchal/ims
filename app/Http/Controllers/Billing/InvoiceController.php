<?php

namespace App\Http\Controllers\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Billing\Invoice;
use App\Models\Fee\FeeType;
use App\Models\Student\Student;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\InvoiceService;
use App\Services\Pdf\PdfFactory;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Invoice list / detail / edit before issue / issue now / void / print. */
class InvoiceController extends BillingController
{
    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today()->toDateString();
        $split = fn ($v) => is_string($v) ? explode(',', $v) : (array) $v;

        $rows = QueryBuilder::for(Invoice::query()->with(['student:id,admission_no,first_name,last_name']))
            ->allowedFilters([
                AllowedFilter::callback('q', function ($q, $v) {
                    $v = trim((string) $v);
                    $q->where(fn ($w) => $w->where('number', 'ilike', addcslashes($v, '%_\\').'%')
                        ->orWhereIn('student_id', Student::query()->select('id')->search($v)));
                }),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect($split($v), InvoiceStatus::values()))),
                AllowedFilter::callback('overdue', fn ($q, $v) => $v ? $q->overdue($today) : $q),
                AllowedFilter::callback('due_from', fn ($q, $v) => $q->where('due_date', '>=', $v)),
                AllowedFilter::callback('due_to', fn ($q, $v) => $q->where('due_date', '<=', $v)),
                AllowedFilter::callback('student', fn ($q, $v) => Str::isUuid((string) $v) ? $q->where('student_id', $v) : $q),
            ])
            ->allowedSorts(['due_date', 'issue_date', 'total', 'balance', 'number'])
            ->defaultSort('-due_date')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Billing/Invoices/Index', [
            'invoices' => $this->page($rows, fn (Invoice $i) => $this->row($i, $today)),
        ]);
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load(['student:id,admission_no,first_name,last_name', 'enrollment:id,program_id', 'enrollment.program:id,name',
            'lines.feeType:id,name,kind', 'allocations.payment:id,number,received_on,method,status', 'creator:id,name', 'voider:id,name']);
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
                    'discount_amount' => (string) $l->discount_amount, 'amount' => (string) $l->amount])->all(),
                'payments' => $invoice->allocations->map(fn ($a) => ['id' => $a->payment_id, 'number' => $a->payment?->number,
                    'date' => $a->payment?->received_on->toDateString(), 'method' => $a->payment?->method->value, 'status' => $a->payment?->status->value,
                    'amount' => (string) $a->amount])->all(),
            ],
            'fee_types' => $editable ? FeeType::query()->where('is_active', true)->where('kind', '<>', 'fine')->orderBy('sort')->get(['id', 'name'])
                ->map(fn ($t) => ['value' => $t->id, 'label' => $t->name]) : [],
            'can' => [
                'edit' => $editable && $user->can('invoices.create'),
                'issue' => $editable && $user->can('invoices.create'),
                'void' => $invoice->status !== InvoiceStatus::Void && $user->can('invoices.void'),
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

    public function pdf(Request $request, Invoice $invoice, BillingDocuments $docs): HttpResponse
    {
        return PdfFactory::inline($docs->invoice($invoice, $request->boolean('bw')), 'invoice-'.($invoice->number ?? $invoice->id).'.pdf');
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
