<?php

namespace App\Http\Controllers\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Refund;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\PaymentService;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\StudentAccess;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Cashier screen ("Collect fee"), receipts list / detail, void, refund, receipt print (A4 / 80 mm). */
class PaymentController extends BillingController
{
    public function index(Request $request): Response
    {
        $rows = QueryBuilder::for(Payment::query()->with(['student:id,admission_no,first_name,last_name', 'receiver:id,name', 'branch:id,code'])->withCount('attachments'))
            ->allowedFilters([
                AllowedFilter::callback('q', function ($q, $v) {
                    $v = trim((string) $v);
                    $q->where(fn ($w) => $w->where('number', Sql::ilike(), addcslashes($v, '%_\\').'%')
                        ->orWhereIn('student_id', StudentAccess::ofDocuments()->select('id')->search($v)));
                }),
                AllowedFilter::callback('method', fn ($q, $v) => $q->whereIn('method', array_intersect(self::many($v), array_column(PaymentMethod::cases(), 'value')))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect(self::many($v), ['posted', 'void']))),
                self::dateFilter('from', 'received_on', '>='),
                self::dateFilter('to', 'received_on', '<='),
                self::amountFilter('amount_min', 'amount', '>='),
                self::amountFilter('amount_max', 'amount', '<='),
                AllowedFilter::callback('branch', fn ($q, $v) => $q->whereIn('branch_id', self::uuids($v))),
                AllowedFilter::callback('cashier', fn ($q, $v) => $q->whereIn('received_by', User::query()->select('id')->whereIn('uuid', self::uuids($v)))),
                AllowedFilter::callback('attachment', fn ($q, $v) => match ((string) $v) {
                    'yes' => $q->has('attachments'), 'no' => $q->doesntHave('attachments'), default => $q
                }),
                AllowedFilter::callback('student', fn ($q, $v) => Str::isUuid((string) $v) ? $q->where('student_id', $v) : $q),
            ])
            ->allowedSorts(['received_on', 'amount', 'number'])
            ->defaultSort('-received_on')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Billing/Payments/Index', [
            'payments' => $this->page($rows, fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->number, 'student' => self::student($p->student), 'received_on' => $p->received_on->toDateString(),
                'method' => $p->method->value, 'amount' => (string) $p->amount, 'status' => $p->status->value, 'cashier' => $p->receiver?->name,
                'reference' => $p->reference, 'branch' => $p->branch?->code, 'attachments' => (int) $p->attachments_count,
            ]),
            'cashiers' => User::query()->whereIn('id', Payment::query()->select('received_by')->distinct())->orderBy('name')->limit(200)->get(['uuid', 'name'])
                ->map(fn (User $u) => ['value' => $u->uuid, 'label' => $u->name]),
            'branches' => $this->branchOptions(),
            'methods' => collect(PaymentMethod::cases())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()]),
            'can' => ['collect' => $request->user()->can('payments.collect')],
        ]);
    }

    public function collect(Request $request, PaymentService $payments): Response
    {
        $student = null;
        if ($request->filled('student') && Str::isUuid((string) $request->query('student'))) {
            $s = rescue(fn () => StudentAccess::billed((string) $request->query('student')), report: false);
            $student = $s ? $this->dues($s, $payments) : null;
        }

        return Inertia::render('Billing/Payments/Collect', [
            'initial' => $student,
            'branch_ready' => $this->tenant()->branchId() !== null,
            'methods' => collect(PaymentMethod::real())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()]),
            'today' => CarbonImmutable::today()->toDateString(),
        ]);
    }

    /** JSON: what the student owes (issued + upcoming) and their credit. */
    public function duesJson(string $student, PaymentService $payments): JsonResponse
    {
        return response()->json($this->dues(StudentAccess::billed($student), $payments));
    }

    public function store(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'],
            'method' => ['required', Rule::in(PaymentMethod::values())],
            'reference' => ['nullable', 'string', 'max:60', 'required_if:method,cheque,bank'],
            'received_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(['auto', 'manual'])],
            'invoice_ids' => ['nullable', 'array', 'max:60'],
            'invoice_ids.*' => ['uuid'],
            'allocations' => ['nullable', 'array', 'max:60', 'required_if:mode,manual'],
            'allocations.*.invoice_id' => ['required', 'uuid'],
            'allocations.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
            'include_scheduled' => ['nullable', 'boolean'],
            'use_credit' => ['nullable', 'boolean'],
        ]);
        $this->branchId();
        $student = StudentAccess::billed($data['student_id']);
        $payment = $payments->collect($student, $data, $request->user());

        return response()->json(['payment_id' => $payment->id, 'number' => $payment->number, 'redirect' => route('payments.show', $payment->id)], 201);
    }

    public function applyCredit(string $student, PaymentService $payments): RedirectResponse
    {
        $this->branchId();
        $applied = $payments->applyCredit(StudentAccess::billed($student));

        return back()->with('success', __('Rs :n of credit applied.', ['n' => number_format((float) $applied, 2)]));
    }

    public function show(Request $request, Payment $payment, PaymentService $payments): Response
    {
        $payment->load(['student:id,admission_no,first_name,last_name', 'receiver:id,name', 'voider:id,name',
            'allocations.invoice:id,number,due_date,total,balance,status', 'refunds.creator:id,name', 'refunds.voider:id,name', 'attachments' => fn ($q) => $q->with('uploader:id,name')->orderBy('created_at')]);
        $user = $request->user();
        $unallocated = $payments->unallocated($payment);

        return Inertia::render('Billing/Payments/Show', [
            'payment' => [
                'id' => $payment->id, 'number' => $payment->number, 'student' => self::student($payment->student),
                'received_on' => $payment->received_on->toDateString(), 'method' => $payment->method->value, 'method_label' => $payment->method->label(), 'amount' => (string) $payment->amount,
                'reference' => $payment->reference, 'status' => $payment->status->value, 'cashier' => $payment->receiver?->name,
                'created_at' => $payment->created_at?->toIso8601String(), 'void_reason' => $payment->void_reason, 'voided_by' => $payment->voider?->name,
                'unallocated' => $unallocated,
                'allocations' => $payment->allocations->map(fn ($a) => ['invoice_id' => $a->invoice_id, 'number' => $a->invoice?->number,
                    'due_date' => $a->invoice?->due_date->toDateString(), 'status' => $a->invoice?->status->value, 'amount' => (string) $a->amount])->all(),
                'attachments' => $payment->attachments->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'mime' => $a->mime, 'size' => $a->size_bytes,
                    'at' => $a->created_at?->toIso8601String(), 'by' => $a->uploader?->name,
                    'url' => route('payments.attachments.show', [$payment->id, $a->id], false)])->all(),
                'refunds' => $payment->refunds->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'date' => $r->refunded_on->toDateString(),
                    'method_label' => $r->method === PaymentMethod::Transfer ? __('Moved to another branch') : $r->method->label(), 'amount' => (string) $r->amount, 'reason' => $r->reason,
                    'status' => $r->status->value, 'by' => $r->creator?->name, 'void_reason' => $r->void_reason, 'voided_by' => $r->voider?->name,
                    'can_void' => $r->status->value === 'posted' && $r->method !== PaymentMethod::Transfer && $user->can('payments.void')])->all(),
            ],
            'methods' => collect(PaymentMethod::real())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()]),
            'can' => [
                'attach' => $user->can('payments.collect'),
                'void' => $payment->status->value === 'posted' && $user->can('payments.void') && $payment->refunds->where('status.value', 'posted')->isEmpty(),
                'refund' => $payment->status->value === 'posted' && $user->can('payments.refund') && (float) $unallocated > 0,
            ],
        ]);
    }

    public function void(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $payments->void($payment, $data['reason'], $request->user());

        return back()->with('success', __('Receipt voided.'));
    }

    public function refund(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'],
            'method' => ['required', Rule::in(PaymentMethod::values())],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $refund = $payments->refund($payment, $data['amount'], $data['method'], $data['reason'], $request->user());

        return back()->with('success', __('Refund :n recorded.', ['n' => $refund->number]));
    }

    public function voidRefund(Request $request, Payment $payment, Refund $refund, PaymentService $payments): RedirectResponse
    {
        abort_unless($refund->payment_id === $payment->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $payments->voidRefund($refund, $data['reason'], $request->user());

        return back()->with('success', __('Refund :n cancelled. The money is the student\'s advance again.', ['n' => $refund->number]));
    }

    public function pdf(Request $request, Payment $payment, BillingDocuments $docs): HttpResponse
    {
        $format = $request->query('format') === '80mm' ? PdfFactory::RECEIPT_80MM : PdfFactory::A4;

        return PdfFactory::inline($docs->receipt($payment, $format, $request->boolean('bw')), 'receipt-'.$payment->number.'.pdf');
    }

    /** @return array<string, mixed> */
    private function dues(Student $s, PaymentService $payments): array
    {
        $today = CarbonImmutable::today();
        $invoices = Invoice::query()->where('student_id', $s->id)
            ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Partial->value, InvoiceStatus::Scheduled->value])
            ->where('balance', '>', 0)
            ->with('lines:id,invoice_id,description,sort')
            ->orderBy('due_date')->orderBy('issue_date')->orderBy('id')->limit(60)->get();

        return [
            'student' => self::student($s) + ['phone' => StudentAccess::phone($s->id)],
            'credit' => $payments->credit($s),
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id, 'number' => $i->number, 'status' => $i->status->value, 'issue_date' => $i->issue_date->toDateString(),
                'due_date' => $i->due_date->toDateString(), 'for' => $i->lines->pluck('description')->implode(', '),
                'total' => (string) $i->total, 'paid' => (string) $i->paid_amount, 'balance' => (string) $i->balance,
                'overdue' => $i->status !== InvoiceStatus::Scheduled && $i->due_date->lt($today),
            ])->all(),
            'totals' => [
                'due' => number_format($invoices->where('status', '!=', InvoiceStatus::Scheduled)->sum(fn ($i) => (float) $i->balance), 2, '.', ''),
                'overdue' => number_format($invoices->filter(fn ($i) => $i->status !== InvoiceStatus::Scheduled && $i->due_date->lt($today))->sum(fn ($i) => (float) $i->balance), 2, '.', ''),
                'upcoming' => number_format($invoices->where('status', InvoiceStatus::Scheduled)->sum(fn ($i) => (float) $i->balance), 2, '.', ''),
            ],
        ];
    }
}
