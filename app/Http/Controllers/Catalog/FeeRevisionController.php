<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\FeeRevisionScope;
use App\Exceptions\RuleViolation;
use App\Http\Requests\Catalog\FeeRevisionRequest;
use App\Models\Academic\Course;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Fee\FeeRevision;
use App\Models\Fee\FeeType;
use App\Models\Student\Student;
use App\Services\Catalog\Dec;
use App\Services\Catalog\FeeRevisionService;
use App\Support\Database\Sql;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Fee revision wizard (preview -> apply -> undo) and the list of past revisions. */
class FeeRevisionController extends CatalogController
{
    private const PREVIEW_PAGE = 50;

    public function __construct(private readonly FeeRevisionService $service) {}

    public function index(Request $request): Response
    {
        $revisions = QueryBuilder::for(FeeRevision::query()->with(['applier:id,name', 'reverser:id,name'])
            ->withCount(['rates', 'items'])
            ->addSelect(['fee_revisions.*', 'diff' => DB::table('fee_revision_items as ri')->join('invoice_lines as l', 'l.id', '=', 'ri.invoice_line_id')
                ->whereColumn('ri.fee_revision_id', 'fee_revisions.id')
                ->selectRaw('coalesce(sum((l.qty * ri.new_unit_amount - ri.new_discount_amount) - (l.qty * ri.old_unit_amount - ri.old_discount_amount)), 0)')]))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where('title', Sql::ilike(), '%'.$v.'%')),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect((array) $v, ['draft', 'previewed', 'applied', 'reversed']))),
            ])
            ->allowedSorts(['effective_from', 'created_at', 'title'])->defaultSort('-created_at')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Catalog/Fees/Revisions/Index', [
            'revisions' => $this->page($revisions, fn (FeeRevision $r) => $this->row($r) + ['difference' => (string) $r->getAttribute('diff')]),
            'can' => ['revise' => $request->user()->can('fees.revise')],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Catalog/Fees/Revisions/Wizard', [
            'options' => [
                'fee_types' => FeeType::query()->active()->get(['id', 'name', 'kind']),
                'programs' => Program::query()->active()->orderBy('name')->get(['id', 'name', 'code']),
                'courses' => Course::query()->active()->orderBy('name')->get(['id', 'name', 'code']),
                'branches' => Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds($user))->orderBy('name')->get(['id', 'name', 'code']),
                'rounding' => FeeRevisionService::ROUND_STEPS,
                'scopes' => FeeRevisionScope::values(),
            ],
            'can_all_branches' => $user->can('branches.view_all'),
            'today' => today()->toDateString(),
        ]);
    }

    /** JSON: the plan without writing anything. Rows are paged; totals and the fingerprint cover the whole plan. */
    public function preview(FeeRevisionRequest $request): JsonResponse
    {
        $input = $request->validated();
        $this->assertBranch($request, $input['branch_id'] ?? null);
        $plan = $this->service->plan($input);
        $page = max(1, (int) ($input['page'] ?? 1));

        return response()->json([
            'fingerprint' => $plan['fingerprint'],
            'changes' => $plan['changes'],
            'skipped' => $plan['skipped'],
            'totals' => $plan['totals'],
            'locked_skipped' => $plan['locked_skipped'],
            'later_rates' => $plan['later_rates'],
            'rows' => array_slice($plan['rows'], ($page - 1) * self::PREVIEW_PAGE, self::PREVIEW_PAGE),
            'page' => $page,
            'per_page' => self::PREVIEW_PAGE,
        ]);
    }

    public function store(FeeRevisionRequest $request): JsonResponse
    {
        $input = $request->validated();
        $this->assertBranch($request, $input['branch_id'] ?? null);
        $revision = $this->service->apply($input, $input['fingerprint'], $input['reason'], $request->user());

        return response()->json(['id' => $revision->id, 'url' => route('fees.revisions.show', $revision)], 201);
    }

    public function show(Request $request, FeeRevision $revision): Response
    {
        $revision->load(['applier:id,name', 'reverser:id,name', 'creator:id,name']);
        $cid = $revision->company_id;

        $rates = DB::table('fee_revision_rates as rr')
            ->join('fee_rates as p', 'p.id', '=', 'rr.previous_rate_id')
            ->join('fee_types as t', 't.id', '=', 'p.fee_type_id')
            ->leftJoin('courses as c', 'c.id', '=', 'p.course_id')
            ->leftJoin('programs as pr', 'pr.id', '=', 'p.program_id')
            ->leftJoin('pace_plans as pp', 'pp.id', '=', 'p.pace_plan_id')
            ->leftJoin('branches as b', 'b.id', '=', 'p.branch_id')
            ->where('rr.company_id', $cid)->where('rr.fee_revision_id', $revision->id)
            ->orderBy('t.sort')->orderByRaw("coalesce(c.name, pr.name, '')")
            ->get(['t.name as fee_type', 'c.name as course', 'pr.name as program', 'pp.name as pace', 'b.name as branch', 'p.amount as old', 'rr.new_amount as new'])
            ->map(fn ($r) => ['fee_type' => $r->fee_type, 'target' => $r->course ?? $r->program, 'pace' => $r->pace, 'branch' => $r->branch, 'old' => (string) $r->old, 'new' => (string) $r->new]);

        $items = DB::table('fee_revision_items as ri')
            ->join('invoice_lines as l', 'l.id', '=', 'ri.invoice_line_id')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->join('students as s', 's.id', '=', 'i.student_id')
            ->where('ri.company_id', $cid)->where('ri.fee_revision_id', $revision->id)
            ->orderBy('i.due_date')->orderBy('l.id')
            ->selectRaw("s.first_name || ' ' || s.last_name as student, s.admission_no, i.number as invoice, i.due_date, l.description,
                (l.qty * ri.old_unit_amount - ri.old_discount_amount) as old_amount, (l.qty * ri.new_unit_amount - ri.new_discount_amount) as new_amount")
            ->paginate(self::PREVIEW_PAGE)->withQueryString();

        $total = DB::table('fee_revision_items as ri')->join('invoice_lines as l', 'l.id', '=', 'ri.invoice_line_id')
            ->where('ri.company_id', $cid)->where('ri.fee_revision_id', $revision->id)
            ->selectRaw('count(*) as "lines", coalesce(sum(l.qty * ri.old_unit_amount - ri.old_discount_amount),0) as old_total, coalesce(sum(l.qty * ri.new_unit_amount - ri.new_discount_amount),0) as new_total')->first();

        return Inertia::render('Catalog/Fees/Revisions/Show', [
            'revision' => $this->row($revision) + [
                'reason' => $revision->reason, 'reversal_reason' => $revision->reversal_reason, 'honour_price_lock' => $revision->honour_price_lock,
                'reversed_at' => $revision->reversed_at?->toIso8601String(), 'created_by' => $revision->creator?->name,
            ],
            'rates' => $rates,
            'items' => $this->page($items, fn ($r) => [
                'student' => $r->student, 'admission_no' => $r->admission_no, 'invoice' => $r->number ?? $r->invoice, 'due_date' => $r->due_date, 'description' => $r->description,
                'old_amount' => (string) $r->old_amount, 'new_amount' => (string) $r->new_amount,
            ]),
            'totals' => ['lines' => (int) $total->lines, 'old_total' => (string) $total->old_total, 'new_total' => (string) $total->new_total,
                'difference' => Dec::sub((string) $total->new_total, (string) $total->old_total)],
            'undo_blocker' => $this->service->undoBlocker($revision),
            'can' => ['revise' => $request->user()->can('fees.revise')],
        ]);
    }

    public function undo(Request $request, FeeRevision $revision): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->service->undo($revision, $data['reason'], $request->user());

        return redirect()->route('fees.revisions.show', $revision)->with('success', __('Revision undone: rates and invoice amounts are back to what they were.'));
    }

    /** Typeahead for "selected students" (name, admission number or phone start). */
    public function students(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $rows = Student::query()->search($q)->orderBy('first_name')->limit(15)->get(['id', 'first_name', 'last_name', 'admission_no']);

        return response()->json(['data' => $rows->map(fn ($s) => ['id' => $s->id, 'name' => trim($s->first_name.' '.$s->last_name), 'admission_no' => $s->admission_no])->values()]);
    }

    private function assertBranch(Request $request, ?string $branchId): void
    {
        if ($branchId !== null) {
            $this->service->assertBranchAllowed($branchId, $request->user());
        } elseif (! $request->user()->can('branches.view_all')) {
            throw new RuleViolation('revision_all_branches', __('Only head office can revise the fees of all branches. Choose one of your branches.'), status: 403);
        }
    }

    /** @return array<string, mixed> */
    private function row(FeeRevision $r): array
    {
        return [
            'id' => $r->id, 'title' => $r->title, 'effective_from' => $r->effective_from->toDateString(), 'apply_to' => $r->apply_to->value, 'status' => $r->status->value,
            'rates_count' => $r->rates_count ?? $r->rates()->count(), 'items_count' => $r->items_count ?? $r->items()->count(),
            'applied_at' => $r->applied_at?->toIso8601String(), 'applied_by' => $r->applier?->name, 'reversed_by' => $r->reverser?->name,
        ];
    }
}
