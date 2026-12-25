<?php

namespace App\Http\Controllers\Online;

use App\Http\Controllers\Controller;
use App\Models\Academic\Program;
use App\Models\Online\OnlineBooking;
use App\Models\Online\OnlineLink;
use App\Models\Online\OnlineRegistration;
use App\Services\Messaging\MessagingSettings;
use App\Services\Online\OnlineTokens;
use App\Services\Online\RegistrationService;
use App\Services\Students\StudentFiles;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use App\Support\Validation\Pk;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff inbox of online registrations (pending first) and online bookings; review, edit, approve, reject. Branch scoped. */
class InboxController extends Controller
{
    public function __construct(private readonly RegistrationService $service) {}

    public function index(Request $request): Response
    {
        $tab = $request->query('tab') === 'bookings' ? 'bookings' : 'registrations';
        $counts = OnlineRegistration::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $user = $request->user();

        return Inertia::render('Online/Inbox', [
            'tab' => $tab,
            'registrations' => $tab === 'registrations' ? $this->registrations($request) : null,
            'bookings' => $tab === 'bookings' ? $this->bookings($request) : null,
            'counts' => collect(OnlineRegistration::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
            'options' => [
                'programs' => Program::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all(),
                'links' => OnlineLink::query()->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['value' => $l->id, 'label' => $l->name])->all(),
                'branches' => app(CurrentTenant::class)->branchId() === null
                    ? DB::table('branches')->whereIn('id', app(CurrentTenant::class)->accessibleBranchIds($user))->orderBy('name')->get(['id', 'name'])->map(fn ($b) => ['value' => $b->id, 'label' => $b->name])->all()
                    : [],
            ],
            'can' => ['settings' => $user->can('online.settings')],
        ]);
    }

    public function show(Request $request, string $registration): Response
    {
        $reg = OnlineRegistration::query()->with(['program:id,name,name_ur', 'slot:id,label', 'link:id,name,code', 'reviewer:id,name'])->findOrFail($registration);
        $user = $request->user();
        $branch = DB::table('branches')->where('id', $reg->branch_id)->value('name');

        return Inertia::render('Online/Show', [
            'registration' => [
                'id' => $reg->id, 'reference' => $reg->reference, 'status' => $reg->status, 'name' => $reg->name, 'father_name' => $reg->father_name, 'gender' => $reg->gender,
                'mobile' => $reg->mobile, 'whatsapp_opt_in' => $reg->whatsapp_opt_in, 'cnic' => $reg->cnic, 'email' => $reg->email, 'city' => $reg->city,
                'program_id' => $reg->program_id, 'program' => $reg->program?->name, 'slot_id' => $reg->slot_id, 'slot' => $reg->slot?->label,
                'coupon_code' => $reg->coupon_code, 'has_photo' => $reg->photo_path !== null, 'branch' => $branch, 'channel' => $reg->channel, 'utm' => $reg->utm ?? [],
                'link' => $reg->link ? ['name' => $reg->link->name, 'code' => $reg->link->code] : null, 'locale' => $reg->locale,
                'received' => $reg->created_at->toIso8601String(), 'reviewed_at' => $reg->reviewed_at?->toIso8601String(), 'reviewer' => $reg->reviewer?->name,
                'reject_reason' => $reg->reject_reason, 'lead_id' => $reg->lead_id, 'student_id' => $reg->student_id, 'status_url' => OnlineTokens::statusUrl($reg->id),
            ],
            'duplicates' => $this->service->duplicates($reg),
            'options' => [
                'programs' => Program::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all(),
                'slots' => DB::table('time_slots')->where('company_id', $reg->company_id)->where('branch_id', $reg->branch_id)->where('is_active', true)->orderBy('starts_at')
                    ->get(['id', 'label'])->map(fn ($s) => ['value' => $s->id, 'label' => $s->label])->all(),
            ],
            'can' => ['review' => $user->can('online.review'), 'approve' => $user->can('online.review') && $user->can('students.create'), 'crm' => $user->can('crm.view')],
        ]);
    }

    public function update(Request $request, string $registration): RedirectResponse
    {
        $reg = OnlineRegistration::query()->findOrFail($registration);
        Normalize::request($request, ['name' => 'text', 'father_name' => 'text', 'mobile' => 'mobile', 'cnic' => 'cnic', 'email' => 'email', 'city' => 'text', 'coupon_code' => 'code']);
        $company = (string) $reg->company_id;
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'father_name' => ['nullable', 'string', 'max:120'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'mobile' => Fields::mobile(true),
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'cnic' => Fields::cnic(false, true),
            'email' => Fields::email(false, 190),
            'city' => ['nullable', 'string', 'max:80'],
            'program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')->where('company_id', $company)],
            'slot_id' => ['nullable', 'uuid', Rule::exists('time_slots', 'id')->where('company_id', $company)->where('branch_id', $reg->branch_id)],
            'coupon_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/'],
        ]);
        $d['mobile'] = Pk::mobile((string) $d['mobile']);
        $this->service->update($reg, $d, $request->user());
        Flash::success(__('Registration updated.'));

        return back(303);
    }

    public function approve(Request $request, string $registration): RedirectResponse
    {
        abort_unless($request->user()->can('students.create'), 403);
        $reg = OnlineRegistration::query()->findOrFail($registration);
        $confirm = $request->boolean('confirm_duplicates');
        $student = $this->service->approve($reg, $request->user(), $confirm);
        Flash::success(__('Approved: :name is now student :no.', ['name' => $reg->name, 'no' => $student->admission_no]));

        if ($request->user()->can('enrollments.create') && Route::has('enrollments.create')) {
            return redirect()->route('enrollments.create', array_filter(['student' => $student->id, 'coupon' => $reg->coupon_code, 'program' => $reg->program_id]), 303);
        }

        return redirect()->route('students.show', $student->id, 303);
    }

    public function reject(Request $request, string $registration): RedirectResponse
    {
        $reg = OnlineRegistration::query()->findOrFail($registration);
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300'], 'notify' => ['sometimes', 'boolean']]);
        $this->service->reject($reg, $d['reason'], $request->user(), (bool) ($d['notify'] ?? true));
        Flash::success(__('Registration rejected.'));

        return back(303);
    }

    /** The applicant's photo, through the app (private disk), never a public URL. */
    public function photo(string $registration): StreamedResponse
    {
        $reg = OnlineRegistration::query()->findOrFail($registration);
        abort_if($reg->photo_path === null || ! StudentFiles::disk()->exists($reg->photo_path), 404);

        return StudentFiles::disk()->response($reg->photo_path, 'photo', ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function registrations(Request $request): array
    {
        $page = QueryBuilder::for(OnlineRegistration::query()->with(['program:id,name', 'link:id,name']))
            ->allowedFilters([
                AllowedFilter::exact('status', 'online_registrations.status'),
                AllowedFilter::exact('program_id', 'online_registrations.program_id'),
                AllowedFilter::exact('link_id', 'online_registrations.link_id'),
                AllowedFilter::callback('branch_id', fn ($q, $v) => in_array((string) $v, app(CurrentTenant::class)->accessibleBranchIds($request->user()), true) ? $q->where('online_registrations.branch_id', (string) $v) : $q),
                AllowedFilter::callback('created_from', fn ($q, $v) => strtotime((string) $v) ? $q->where('online_registrations.created_at', '>=', (string) $v) : $q),
                AllowedFilter::callback('created_to', fn ($q, $v) => strtotime((string) $v) ? $q->where('online_registrations.created_at', '<', now()->parse((string) $v)->addDay()->toDateString()) : $q),
                AllowedFilter::callback('q', function ($q, $v) {
                    $text = trim((string) $v);
                    $mobile = Pk::mobile($text);
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($text)).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(online_registrations.name) like ?', [$like])->orWhere('online_registrations.reference', strtoupper($text))
                        ->when($mobile, fn ($x) => $x->orWhere('online_registrations.mobile', $mobile)));
                }),
            ])
            ->allowedSorts(['created_at', 'name', 'status'])
            ->defaultSort('-created_at')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        $mobiles = collect($page->items())->pluck('mobile')->unique()->values()->all();
        $known = $mobiles === [] ? [] : DB::table('contact_points')->where('company_id', app(CurrentTenant::class)->companyId())->whereIn('value', $mobiles)
            ->whereNotNull('student_id')->distinct()->pluck('value')->all();

        return ['data' => collect($page->items())->map(fn (OnlineRegistration $r) => [
            'id' => $r->id, 'reference' => $r->reference, 'name' => $r->name, 'mobile' => $r->mobile, 'program' => $r->program?->name, 'status' => $r->status,
            'source' => $r->link?->name ?? $r->channel, 'coupon' => $r->coupon_code, 'received' => $r->created_at->toIso8601String(),
            'known_student' => in_array($r->mobile, $known, true),
        ])->all(), 'meta' => $this->meta($page)];
    }

    /**
     * The status a booking shows: cancelled by the applicant, else its CRM appointment's (scheduled when there is none).
     *
     * @param  list<string>  $statuses
     */
    private function bookingStatus(Builder $query, array $statuses): void
    {
        if ($statuses === []) {
            return;
        }

        $query->where(function (Builder $any) use ($statuses): void {
            $any->whereRaw('false');
            if (in_array('cancelled', $statuses, true)) {
                $any->orWhereNotNull('online_bookings.cancelled_at');
            }
            $any->orWhere(function (Builder $live) use ($statuses): void {
                $live->whereNull('online_bookings.cancelled_at')->where(function (Builder $w) use ($statuses): void {
                    $w->whereHas('appointment', fn (Builder $a) => $a->whereIn('status', $statuses));
                    if (in_array('scheduled', $statuses, true)) {
                        $w->orWhereDoesntHave('appointment');
                    }
                });
            });
        });
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function bookings(Request $request): array
    {
        $tz = MessagingSettings::timezone();
        $page = QueryBuilder::for(OnlineBooking::query()->with(['appointment:id,starts_at,status', 'link:id,name']))
            ->allowedFilters([
                AllowedFilter::exact('purpose', 'online_bookings.purpose'),
                AllowedFilter::exact('link_id', 'online_bookings.link_id'),
                AllowedFilter::callback('status', fn ($q, $v) => $this->bookingStatus($q, array_values(array_intersect((array) $v, ['scheduled', 'done', 'no_show', 'cancelled'])))),
                AllowedFilter::callback('created_from', fn ($q, $v) => strtotime((string) $v) ? $q->where('online_bookings.created_at', '>=', (string) $v) : $q),
                AllowedFilter::callback('created_to', fn ($q, $v) => strtotime((string) $v) ? $q->where('online_bookings.created_at', '<', now()->parse((string) $v)->addDay()->toDateString()) : $q),
                AllowedFilter::callback('q', function ($q, $v) {
                    $text = trim((string) $v);
                    $mobile = Pk::mobile($text);
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($text)).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(online_bookings.name) like ?', [$like])->orWhere('online_bookings.reference', strtoupper($text))
                        ->when($mobile, fn ($x) => $x->orWhere('online_bookings.mobile', $mobile)));
                }),
            ])
            ->allowedSorts(['created_at'])->defaultSort('-created_at')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        return ['data' => collect($page->items())->map(fn (OnlineBooking $b) => [
            'id' => $b->id, 'reference' => $b->reference, 'name' => $b->name, 'mobile' => $b->mobile, 'purpose' => $b->purpose,
            'starts_at' => $b->appointment?->starts_at?->setTimezone($tz)->format('Y-m-d H:i'), 'status' => $b->cancelled_at ? 'cancelled' : ($b->appointment?->status ?? 'scheduled'),
            'source' => $b->link?->name ?? $b->channel, 'received' => $b->created_at->toIso8601String(),
        ])->all(), 'meta' => $this->meta($page)];
    }

    private function perPage(Request $request): int
    {
        return max(10, min(100, (int) $request->query('per_page', 25)));
    }

    /** @return array<string, int|null> */
    private function meta(LengthAwarePaginator $p): array
    {
        return ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()];
    }
}
