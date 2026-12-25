<?php

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Http\Requests\Students\AdmitStudentRequest;
use App\Http\Requests\Students\ChangeStatusRequest;
use App\Http\Requests\Students\SyncContactsRequest;
use App\Http\Requests\Students\SyncGuardiansRequest;
use App\Http\Requests\Students\UpdateStudentRequest;
use App\Models\Crm\Lead;
use App\Models\Student\Student;
use App\Models\Student\StudentNote;
use App\Models\Student\StudentStatusHistory;
use App\Models\Student\StudentTransfer;
use App\Services\Crm\LeadService;
use App\Services\Lifecycle\StudentStatusService;
use App\Services\Students\CardToken;
use App\Services\Students\ContactNormalizer;
use App\Services\Students\DuplicateFinder;
use App\Services\Students\StudentAccess;
use App\Services\Students\StudentListQuery;
use App\Services\Students\StudentPresenter;
use App\Services\Students\StudentService;
use App\Services\Teaching\TeacherWorkload;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Student list, admission wizard, profile, edit, status, archive. */
class StudentController extends Controller
{
    public function __construct(private readonly StudentService $service) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $perPage = max(10, min(100, (int) $request->query('per_page', 25)));
        $query = StudentListQuery::build($request, $user)
            ->select(['students.id', 'students.branch_id', 'students.admission_no', 'students.first_name', 'students.last_name', 'students.gender',
                'students.status_id', 'students.district_id', 'students.admitted_on', 'students.deleted_at'])
            ->with([
                'status:id,code,label_en,label_ur',
                'branch:id,name,code',
                'district:id,name,name_ur',
                'contactPoints' => fn ($q) => $q->select(['id', 'company_id', 'student_id', 'kind', 'value'])->where('kind', 'mobile')->where('is_primary', true),
            ]);
        StudentListQuery::withDues($query);
        $page = $query->orderByDesc('students.id')->paginate($perPage)->withQueryString();

        return Inertia::render('Students/Index', [
            'students' => [
                'data' => collect($page->items())->map(fn (Student $s) => [
                    'uuid' => $s->id,
                    'admission_no' => $s->admission_no,
                    'name' => $s->full_name,
                    'gender' => $s->gender->value,
                    'status' => $s->status ? ['code' => $s->status->code, 'en' => $s->status->label_en, 'ur' => $s->status->label_ur ?: $s->status->label_en] : null,
                    'branch' => $s->branch?->code,
                    'branch_name' => $s->branch?->name,
                    'district' => $s->district ? ['en' => $s->district->name, 'ur' => $s->district->name_ur ?: $s->district->name] : null,
                    'mobile' => ($m = $s->contactPoints->first()) ? ContactNormalizer::display($m->value) : null,
                    'admitted_on' => $s->admitted_on->toDateString(),
                    'dues' => (string) ($s->getAttribute('dues') ?? '0'),
                    'archived' => $s->deleted_at !== null,
                ])->all(),
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                    'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            ],
            'options' => StudentPresenter::options(true),
            'teacher_only' => StudentAccess::teacherOnly($user),
            'can' => [
                'create' => $user->can('students.create'),
                'update' => $user->can('students.update'),
                'export' => $user->can('students.export'),
                'archive' => $user->can('students.delete'),
                'lifecycle' => $user->can('lifecycle.manage'),
                'all_branches' => app(CurrentTenant::class)->branchId() === null,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $tenant = app(CurrentTenant::class);
        $id = $request->query('lead');
        $lead = is_string($id) && Str::isUuid($id) && $request->user()->can('crm.view') ? Lead::query()->whereKey($id)->whereIn('status', Lead::OPEN)->first() : null;
        // remembered until this admission is saved; an admission without an inquiry must not close the one left open before
        $lead ? session()->put('crm.converting_lead', $lead->id) : session()->forget('crm.converting_lead');

        return Inertia::render('Students/Create', [
            'prefill' => $lead ? app(LeadService::class)->prefill($lead) : null,
            'options' => StudentPresenter::options(true),
            'branch_required' => $tenant->branchId() === null,
            'today' => now()->toDateString(),
        ]);
    }

    /** Wizard step check: CNIC / mobile numbers already on file (any branch). */
    public function checkDuplicates(Request $request, DuplicateFinder $finder): JsonResponse
    {
        $data = $request->validate([
            'cnic' => ['nullable', 'string', 'max:20'],
            'phones' => ['nullable', 'array', 'max:12'],
            'phones.*' => ['string', 'max:30'],
            'except' => ['nullable', 'uuid'],
        ]);
        $phones = array_values(array_filter(array_map(fn ($p) => ContactNormalizer::phone($p), $data['phones'] ?? [])));
        $cnic = ContactNormalizer::cnic($data['cnic'] ?? null);

        return response()->json(['matches' => $finder->find($cnic !== null && strlen($cnic) === 13 ? $cnic : null, $phones, $data['except'] ?? null)]);
    }

    public function store(AdmitStudentRequest $request): JsonResponse
    {
        $student = $this->service->admit($request->validated(), [
            'photo' => $request->file('photo'),
            'cnic_front' => $request->file('cnic_front'),
            'cnic_back' => $request->file('cnic_back'),
            'documents' => $request->validated('documents', []),
        ], $request->user());

        $next = Route::has('enrollments.create')
            ? route('enrollments.create', ['student' => $student->id])
            : url('/enrollments/create').'?student='.$student->id;

        session()->flash('success', __('Student :name admitted with number :no.', ['name' => $student->full_name, 'no' => $student->admission_no]));

        return response()->json([
            'uuid' => $student->id,
            'admission_no' => $student->admission_no,
            'profile' => route('students.show', $student->id),
            'redirect' => $next,
            'enrol_available' => Route::has('enrollments.create'),
        ], 201);
    }

    public function show(Request $request, string $student): Response
    {
        $user = $request->user();
        $model = StudentAccess::find($student, $user, withTrashed: true);
        $model->load(StudentPresenter::relations());
        $notes = $model->notes()->with('author:id,name')->orderByDesc('created_at')->limit(100)->get();

        // teacher portal switches: a teacher sees contacts / fee figures of their students only when allowed
        $detail = StudentPresenter::detail($model, $user);
        $enrolments = StudentPresenter::enrolments($model);
        $seeContacts = TeacherWorkload::canSee($user, 'contacts');
        $seeFees = TeacherWorkload::canSee($user, 'fees');
        if (! $seeContacts) {
            $detail['contacts'] = [];
            foreach ($detail['guardians'] as &$g) {
                $g['contacts'] = [];
            }
            unset($g);
        }
        if (! $seeFees) {
            $enrolments['totals'] = array_map(fn () => '0', $enrolments['totals']);
            $enrolments['statement_href'] = null;
        }

        return Inertia::render('Students/Show', [
            'student' => $detail,
            'enrolments' => $enrolments,
            'notes' => $notes->map(fn (StudentNote $n) => [
                'id' => $n->id, 'body' => $n->body, 'author' => $n->author?->name, 'created_at' => $n->created_at?->toIso8601String(),
                'updated_at' => $n->updated_at?->toIso8601String(), 'mine' => $n->created_by === $user->id,
            ])->all(),
            'timeline' => $this->timeline($model),
            'options' => StudentPresenter::options(),
            'links' => [
                'profile_pdf' => URL::temporarySignedRoute('students.pdf.profile', now()->addMinutes(30), ['student' => $model->id]),
                'card_pdf' => URL::temporarySignedRoute('students.pdf.card', now()->addMinutes(30), ['student' => $model->id]),
                'enrol' => Route::has('enrollments.create') ? route('enrollments.create', ['student' => $model->id]) : null,
                'card_verify' => CardToken::url($model->id),
            ],
            'can' => [
                'update' => $user->can('students.update'),
                'archive' => $user->can('students.delete'),
                'transfer' => $user->can('students.transfer'),
                'documents' => $user->can('students.documents'),
                'notes' => $user->can('students.notes'),
                'enrol' => Route::has('enrollments.create') && $user->can('enrollments.create'),
                'lifecycle' => $user->can('lifecycle.manage'),
                'fees' => $seeFees,
                'contacts' => $seeContacts,
            ],
        ]);
    }

    public function edit(Request $request, string $student): Response
    {
        $model = StudentAccess::find($student, $request->user());
        $model->load(StudentPresenter::relations());

        $user = $request->user();
        $detail = StudentPresenter::detail($model, $user);
        $seeContacts = TeacherWorkload::canSee($user, 'contacts');
        if (! $seeContacts) {
            $detail['contacts'] = [];
            $detail['guardians'] = [];
        }

        return Inertia::render('Students/Edit', [
            'student' => $detail,
            'options' => StudentPresenter::options(true, $detail['applied_program_ids'] ?? [], StudentPresenter::usedValues($model)),
            'today' => now()->toDateString(),
            'can' => ['contacts' => $seeContacts, 'documents' => $user->can('students.documents')],
        ]);
    }

    public function update(UpdateStudentRequest $request, string $student): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $model = StudentAccess::find($student, $user);
        $contactsAllowed = TeacherWorkload::canSee($user, 'contacts');
        $this->service->updateProfile(
            $model,
            $request->validated(),
            $contactsAllowed && $request->has('contacts') ? $request->validated('contacts') : null,
            $contactsAllowed && $request->has('guardians') ? ($request->validated('guardians') ?? []) : null,
            $user,
        );

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('students.show', $model->id)->with('success', __('Student saved.'));
    }

    public function updateContacts(SyncContactsRequest $request, string $student): JsonResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $this->service->syncContacts($model, $request->validated('contacts'), (bool) $request->validated('confirm_duplicates', false));
        $model->load(['contactPoints' => fn ($q) => $q->orderBy('kind')->orderByDesc('is_primary')->orderBy('created_at'), 'contactPoints.phoneNetwork:id,name']);

        return response()->json(['contacts' => $model->contactPoints->map(fn ($c) => StudentPresenter::contact($c))->values()]);
    }

    public function updateGuardians(SyncGuardiansRequest $request, string $student): JsonResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $this->service->syncGuardians($model, $request->validated('guardians') ?? []);

        return response()->json(['ok' => true]);
    }

    public function changeStatus(ChangeStatusRequest $request, StudentStatusService $statuses, string $student): RedirectResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $statuses->set($model, $request->validated('status_id'), $request->validated('reason'), $request->user());

        return back(303)->with('success', __('Status changed.'));
    }

    public function destroy(Request $request, string $student): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $model = StudentAccess::find($student, $request->user());
        $this->service->archive($model, $data['reason']);

        return redirect()->route('students.index')->with('success', __('Student archived.'));
    }

    public function restore(Request $request, string $student): RedirectResponse
    {
        $model = StudentAccess::find($student, $request->user(), withTrashed: true);
        abort_unless($model->trashed(), 404);
        $this->service->restore($model);

        return redirect()->route('students.show', $model->id)->with('success', __('Student restored.'));
    }

    /** QR on the student card: resolves the non-PII token for a signed-in user, then opens the profile. */
    public function card(Request $request, string $token): RedirectResponse
    {
        $id = CardToken::parse($token) ?? abort(404);
        $model = StudentAccess::find($id, $request->user());

        return redirect()->route('students.show', $model->id);
    }

    /** @return list<array<string, mixed>> */
    private function timeline(Student $s): array
    {
        $events = [];
        $history = StudentStatusHistory::query()->where('student_id', $s->id)->with(['status:id,code,label_en,label_ur', 'changer:id,name'])
            ->orderByDesc('changed_at')->limit(100)->get();

        foreach ($history as $h) {
            $events[] = ['type' => 'status', 'at' => $h->changed_at?->toIso8601String(), 'by' => $h->changer?->name, 'reason' => $h->reason,
                'status' => $h->status ? ['code' => $h->status->code, 'en' => $h->status->label_en, 'ur' => $h->status->label_ur ?: $h->status->label_en] : null];
        }

        $transfers = StudentTransfer::query()->where('student_id', $s->id)->with(['fromBranch:id,name,code', 'toBranch:id,name,code', 'approver:id,name'])
            ->orderByDesc('effective_on')->limit(50)->get();

        foreach ($transfers as $t) {
            $events[] = ['type' => 'transfer', 'at' => $t->approved_at?->toIso8601String() ?? $t->effective_on->toDateString(), 'by' => $t->approver?->name,
                'reason' => $t->reason, 'from' => $t->fromBranch?->name, 'to' => $t->toBranch?->name, 'effective_on' => $t->effective_on->toDateString()];
        }

        foreach ($s->documents as $d) {
            $events[] = ['type' => 'document', 'at' => $d->created_at?->toIso8601String(), 'kind' => $d->kind];
        }

        usort($events, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return $events;
    }
}
