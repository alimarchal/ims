<?php

namespace App\Http\Controllers\Crm;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadRequest;
use App\Models\Crm\Appointment;
use App\Models\Crm\Lead;
use App\Services\Crm\DuplicateFinder;
use App\Services\Crm\LeadService;
use App\Services\Crm\Phone;
use App\Services\Messaging\MessagingSettings;
use App\Support\Database\Sql;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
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

class LeadController extends Controller
{
    use CrmSupport;

    public function __construct(private readonly LeadService $leads) {}

    public function index(Request $request): Response
    {
        $tenant = app(CurrentTenant::class);
        $today = now(MessagingSettings::timezone())->toDateString();

        $page = QueryBuilder::for(Lead::query()->with(['assignee:id,name', 'programs:id,name,name_ur']))
            ->allowedFilters([
                AllowedFilter::exact('status', 'leads.status'),
                AllowedFilter::exact('source', 'leads.source'),
                AllowedFilter::callback('assigned_to', fn ($q, $v) => $v === 'none' ? $q->whereNull('leads.assigned_to') : $q->where('leads.assigned_to', (int) (is_array($v) ? $v[0] : $v))),
                AllowedFilter::callback('branch_id', fn ($q, $v) => in_array((string) $v, $this->accessibleBranches(request()), true) ? $q->where('leads.branch_id', (string) $v) : $q),
                AllowedFilter::callback('program_id', fn ($q, $v) => ! Str::isUuid($v) ? $q->whereRaw('0 = 1') : $q->whereExists(fn ($w) => $w->select(DB::raw(1))->from('lead_programs as lp')->whereColumn('lp.lead_id', 'leads.id')->where('lp.program_id', (string) $v))),
                AllowedFilter::callback('follow_up_due', fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? $q->whereIn('leads.status', Lead::OPEN)->whereDate('leads.next_follow_up_on', '<=', $today) : $q),
                AllowedFilter::callback('created_from', fn ($q, $v) => strtotime((string) $v) ? $q->where('leads.created_at', '>=', (string) $v) : $q),
                AllowedFilter::callback('created_to', fn ($q, $v) => strtotime((string) $v) ? $q->where('leads.created_at', '<', now()->parse((string) $v)->addDay()->toDateString()) : $q),
                AllowedFilter::callback('q', function ($q, $v) {
                    $text = mb_strtolower(trim((string) $v));
                    $digits = Phone::normalize($text);
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $text).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(leads.name) like ?', [$like])->orWhereRaw('lower(coalesce(leads.email, \'\')) like ?', [$like])
                        ->when($digits, fn ($x) => $x->orWhere('leads.phone', $digits)->orWhere('leads.phone2', $digits))
                        ->orWhereRaw('coalesce(leads.phone, \'\') like ?', ['%'.preg_replace('/\D+/', '', $text).'%']));
                }),
            ])
            ->allowedSorts(['created_at', 'name', AllowedSort::callback('next_follow_up_on', fn ($q, bool $desc) => $q->orderByRaw(Sql::order('next_follow_up_on', $desc))), 'status'])
            ->defaultSort('-created_at')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        $counts = Lead::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $user = $request->user();

        return Inertia::render('Crm/Leads/Index', [
            'leads' => ['data' => collect($page->items())->map(fn (Lead $l) => $this->row($l))->all(), 'meta' => $this->meta($page)],
            'counts' => collect(Lead::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
            'options' => $this->options($request),
            'today' => $today,
            'can' => ['manage' => $user->can('crm.manage'), 'convert' => $user->can('students.create'), 'appointments' => $user->can('appointments.manage')],
            'branch_required' => $tenant->branchId() === null,
        ]);
    }

    public function store(LeadRequest $request): JsonResponse|RedirectResponse
    {
        $lead = $this->leads->create($request->validated(), $request->user());

        if ($request->wantsJson()) {
            return response()->json(['id' => $lead->id], 201);
        }

        Flash::success(__('Inquiry added.'));

        return redirect()->route('crm.leads.show', $lead->id);
    }

    public function show(Request $request, Lead $lead): Response
    {
        $lead->load(['assignee:id,name', 'programs:id,name,name_ur', 'activities' => fn ($q) => $q->orderByDesc('created_at')->limit(100), 'activities.user:id,name']);
        $user = $request->user();
        $appointments = Appointment::query()->where('lead_id', $lead->id)->orderByDesc('starts_at')->limit(20)->get(['id', 'kind', 'starts_at', 'duration_minutes', 'status']);
        $dupes = app(DuplicateFinder::class)->find(array_filter([$lead->phone, $lead->phone2]), array_filter([$lead->email]), $lead->id);
        $canStudents = $user->can('students.view');

        return Inertia::render('Crm/Leads/Show', [
            'lead' => $this->row($lead) + [
                'phone2' => $lead->phone2, 'notes' => $lead->notes, 'preferred_time' => $lead->preferred_time, 'lost_reason' => $lead->lost_reason, 'student_id' => $lead->student_id,
                'consent' => ['sms' => $lead->consent_sms, 'whatsapp' => $lead->consent_whatsapp, 'email' => $lead->consent_email, 'at' => $lead->consent_at?->toIso8601String(), 'opted_out_at' => $lead->opted_out_at?->toIso8601String()],
                'program_ids' => $lead->programs->pluck('id')->all(), 'assigned_to' => $lead->assigned_to,
                'activities' => $lead->activities->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'body' => $a->body, 'by' => $a->user?->name, 'at' => $a->created_at?->toIso8601String()])->all(),
            ],
            'appointments' => $appointments->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'starts_at' => $a->starts_at->toIso8601String(), 'duration' => $a->duration_minutes, 'status' => $a->status])->all(),
            'duplicates' => array_map(fn ($d) => $d + ['url' => $d['type'] === 'student' && $canStudents ? route('students.show', $d['id']) : ($d['type'] === 'lead' ? route('crm.leads.show', $d['id']) : null)], $dupes),
            'options' => $this->options($request, (string) $lead->branch_id),
            'can' => ['manage' => $user->can('crm.manage'), 'convert' => $user->can('students.create') && $lead->isOpen(), 'appointments' => $user->can('appointments.manage'), 'student' => $canStudents],
        ]);
    }

    public function update(LeadRequest $request, Lead $lead): JsonResponse|RedirectResponse
    {
        $this->leads->update($lead, $request->validated(), $request->user());

        if ($request->wantsJson()) {
            return response()->json(['id' => $lead->id]);
        }

        Flash::success(__('Inquiry saved.'));

        return back();
    }

    public function status(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:'.implode(',', Lead::STATUSES)], 'reason' => ['nullable', 'string', 'max:200']]);

        if ($d['status'] === 'admitted') {
            throw RuleViolation::because('use_convert', __('Use "Convert to admission": the inquiry becomes admitted when the student is saved.'));
        }

        $this->leads->changeStatus($lead, $d['status'], $d['reason'] ?? null, $request->user());
        Flash::success(__('Status updated.'));

        return back();
    }

    public function assign(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['assigned_to' => ['nullable', 'integer']]);
        $this->leads->assign($lead, $d['assigned_to'] ?? null, $request->user());
        Flash::success(__('Assigned.'));

        return back();
    }

    public function activity(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:note,call,whatsapp'], 'body' => ['required', 'string', 'max:1000'], 'next_follow_up_on' => ['nullable', 'date', 'after_or_equal:today']]);
        $this->leads->note($lead, $d['kind'], $d['body'], $request->user(), $d['next_follow_up_on'] ?? null);
        Flash::success(__('Saved.'));

        return back();
    }

    public function optOut(Request $request, Lead $lead): RedirectResponse
    {
        $lead->forceFill(['opted_out_at' => now()])->save();
        $this->leads->log($lead, 'note', 'Opted out of messages', $request->user());
        Flash::success(__('Marked as opted out. No campaign message will be sent.'));

        return back();
    }

    /** Opens the admission wizard prefilled (query string + session fallback). */
    public function convert(Request $request, Lead $lead): RedirectResponse
    {
        abort_unless($request->user()->can('students.create'), 403);

        if (! $lead->isOpen()) {
            throw RuleViolation::because('lead_closed', __('This inquiry is already closed.'));
        }

        $this->leads->log($lead, 'converted', 'Admission started', $request->user());

        // only the id: a name or phone number does not belong in an address (StudentController::create reads the rest)
        return redirect()->route('students.create', ['lead' => $lead->id]);
    }

    public function destroy(Request $request, Lead $lead): RedirectResponse
    {
        $lead->delete();
        Flash::success(__('Inquiry deleted.'));

        return redirect()->route('crm.leads.index');
    }

    /** Duplicate check while typing the quick-add form. */
    public function check(Request $request): JsonResponse
    {
        $d = $request->validate(['phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'string', 'max:190'], 'except' => ['nullable', 'uuid']]);
        $matches = app(DuplicateFinder::class)->find(array_filter([Phone::normalize($d['phone'] ?? null)]), array_filter([Phone::email($d['email'] ?? null)]), $d['except'] ?? null);
        $canStudents = $request->user()->can('students.view');

        return response()->json(['matches' => array_map(fn ($m) => $m + ['url' => $m['type'] === 'student' && $canStudents ? route('students.show', $m['id']) : ($m['type'] === 'lead' ? route('crm.leads.show', $m['id']) : null)], $matches)]);
    }

    /** @return array<string, mixed> */
    private function row(Lead $l): array
    {
        return [
            'id' => $l->id, 'name' => $l->name, 'phone' => $l->phone, 'email' => $l->email, 'source' => $l->source, 'status' => $l->status, 'created_at' => $l->created_at?->toIso8601String(),
            'assignee' => $l->assignee?->name, 'next_follow_up_on' => $l->next_follow_up_on?->toDateString(),
            'programs' => $l->programs->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'name_ur' => $p->name_ur])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function options(Request $request, ?string $branchId = null): array
    {
        return ['programs' => $this->programs(), 'sources' => Lead::SOURCES, 'staff' => $this->staff('crm.view', $branchId), 'branches' => $this->branchChoices($request), 'statuses' => Lead::STATUSES];
    }
}
