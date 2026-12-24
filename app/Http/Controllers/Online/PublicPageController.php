<?php

namespace App\Http\Controllers\Online;

use App\Http\Controllers\Controller;
use App\Models\Academic\Program;
use App\Models\Online\OnlineBooking;
use App\Models\Online\OnlineLink;
use App\Models\Online\OnlineRegistration;
use App\Services\Messaging\MessagingSettings;
use App\Services\Online\BookingService;
use App\Services\Online\CouponCheck;
use App\Services\Online\FormGuard;
use App\Services\Online\OnlineSettings;
use App\Services\Online\OnlineTokens;
use App\Services\Online\PublicLinks;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public (no login) pages behind a campaign link `/j/{code}`: registration form, booking, course list. The link decides the institute and
 * the branch; pages switched off, unknown, expired or paused links all show the same "not available" page. Nothing personal is shown here.
 */
class PublicPageController extends Controller
{
    public const MISS_LIMIT = 30;

    public function show(Request $request, string $code, ?string $page = null): Response
    {
        $link = $this->link($request, $code);
        if ($link === null) {
            return $this->unavailable($request, 404);
        }

        $page ??= $link->page;
        if ($page === 'offer') {
            return $link->coupon_code ? redirect('/o/'.rawurlencode($link->coupon_code)) : $this->unavailable($request, 404);
        }

        $branches = PublicLinks::branches($link, $page);
        if ($branches === []) {
            return $this->unavailable($request, 404);
        }

        DB::table('online_links')->where('id', $link->id)->increment('visits');

        $common = [
            'code' => $link->code, 'institute' => PublicLinks::institute((string) $link->company_id), 'branches' => $branches,
            'lang' => in_array($request->query('lang'), ['en', 'ur'], true) ? $request->query('lang') : null,
            'pages' => $this->pagesOf($link),
        ];

        return match ($page) {
            'register' => $this->registerPage($request, $link, $branches, $common),
            'book' => $this->bookPage($request, $link, $branches, $common),
            default => $this->coursesPage($link, $branches, $common),
        };
    }

    /** JSON: free dates / slots of a branch the link serves. */
    public function slots(Request $request, string $code, BookingService $booking): JsonResponse
    {
        $link = $this->link($request, $code);
        $branchId = $link ? PublicLinks::branchFor($link, 'book', $request->query('branch')) : null;
        if ($branchId === null) {
            return response()->json(['message' => __('Not available.')], 404);
        }

        $date = (string) $request->query('date', '');
        if ($date === '') {
            return response()->json(['dates' => $booking->dates((string) $link->company_id, $branchId)]);
        }

        if (! CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d')) {
            return response()->json(['slots' => []]);
        }

        return response()->json(['slots' => $booking->slots((string) $link->company_id, $branchId, $date)]);
    }

    /** JSON: live coupon check (institute of the link only; throttled). */
    public function coupon(Request $request, string $code): JsonResponse
    {
        $link = $this->link($request, $code);
        if ($link === null) {
            return response()->json(['status' => 'invalid'], 404);
        }

        $key = 'online-coupon:'.OnlineTokens::ipHash($request->ip());
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['status' => 'busy', 'message' => __('Too many tries. Please wait a few minutes.')], 429);
        }
        RateLimiter::hit($key, 600);

        $request->validate(['coupon' => ['required', 'string', 'max:60']]);

        return response()->json(CouponCheck::check((string) $link->company_id, (string) $request->input('coupon')));
    }

    /** GET /r/{token}: status of a registration (reference, status, branch; no personal details beyond the first name). */
    public function status(Request $request, string $token): Response
    {
        $reg = $this->byToken($request, OnlineRegistration::class, $token);
        if ($reg === null) {
            return $this->unavailable($request, 404);
        }

        $branch = DB::table('branches')->where('id', $reg->branch_id)->first(['name', 'phone', 'address']);
        $program = $reg->program_id ? DB::table('programs')->where('id', $reg->program_id)->first(['name', 'name_ur']) : null;

        return $this->private(Inertia::render('Public/Status', [
            'institute' => PublicLinks::institute((string) $reg->company_id),
            'registration' => [
                'reference' => $reg->reference, 'status' => $reg->status, 'first_name' => explode(' ', trim($reg->name))[0], 'received' => $reg->created_at->toIso8601String(),
                'program' => $program ? ['en' => $program->name, 'ur' => $program->name_ur ?: $program->name] : null,
                'branch' => ['name' => $branch->name ?? '', 'phone' => $branch->phone ?? null, 'address' => $branch->address ?? null],
            ],
        ])->toResponse($request));
    }

    /** GET /a/{token}: a booked visit with reschedule / cancel. */
    public function booking(Request $request, string $token, BookingService $service): Response
    {
        $b = $this->byToken($request, OnlineBooking::class, $token);
        if ($b === null) {
            return $this->unavailable($request, 404);
        }

        $a = DB::table('appointments')->where('id', $b->appointment_id)->first(['starts_at', 'status', 'duration_minutes']);
        $branch = DB::table('branches')->where('id', $b->branch_id)->first(['name', 'phone', 'address']);
        $tz = MessagingSettings::timezone((string) $b->company_id);
        $start = CarbonImmutable::parse($a->starts_at)->setTimezone($tz);
        $open = $b->cancelled_at === null && $a->status === 'scheduled' && $start->isFuture();

        return $this->private(Inertia::render('Public/Booking', [
            'institute' => PublicLinks::institute((string) $b->company_id),
            'token' => $token,
            'booking' => [
                'reference' => $b->reference, 'purpose' => $b->purpose, 'first_name' => explode(' ', trim($b->name))[0], 'date' => $start->toDateString(), 'time' => $start->format('H:i'),
                'status' => $b->cancelled_at !== null ? 'cancelled' : $a->status, 'can_change' => $open && $b->reschedules < 3,
                'branch' => ['name' => $branch->name ?? '', 'phone' => $branch->phone ?? null, 'address' => $branch->address ?? null],
            ],
            'dates' => $open ? $service->dates((string) $b->company_id, (string) $b->branch_id) : [],
        ])->toResponse($request));
    }

    public function bookingSlots(Request $request, string $token, BookingService $service): JsonResponse
    {
        $b = $this->byToken($request, OnlineBooking::class, $token);
        $date = (string) $request->query('date', '');
        if ($b === null || ! CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d')) {
            return response()->json(['slots' => []], $b === null ? 404 : 200);
        }

        return response()->json(['slots' => $service->slots((string) $b->company_id, (string) $b->branch_id, $date, (string) $b->appointment_id)]);
    }

    public function reschedule(Request $request, string $token, BookingService $service): RedirectResponse|Response
    {
        $b = $this->byToken($request, OnlineBooking::class, $token);
        if ($b === null) {
            return $this->unavailable($request, 404);
        }
        $d = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']]);
        $service->reschedule($b, $d['date'], $d['time']);

        return redirect('/a/'.$token, 303)->with('success', __('Your visit was moved.'));
    }

    public function cancel(Request $request, string $token, BookingService $service): RedirectResponse|Response
    {
        $b = $this->byToken($request, OnlineBooking::class, $token);
        if ($b === null) {
            return $this->unavailable($request, 404);
        }
        $service->cancel($b);

        return redirect('/a/'.$token, 303)->with('success', __('Your visit was cancelled.'));
    }

    /* ------------------------------------------------------------------ */

    /** @param array<string, mixed> $common */
    private function registerPage(Request $request, OnlineLink $link, array $branches, array $common): Response
    {
        $first = $branches[0]['id'];
        $config = OnlineSettings::for((string) $link->company_id, $first);
        $guard = FormGuard::issue('register|'.$link->id, $request);

        return Inertia::render('Public/Register', $common + [
            'fields' => $config['fields'],
            'programs' => $config['fields']['program'] ? $this->programs((string) $link->company_id) : [],
            'slots' => $config['fields']['slot'] ? $this->timeSlots((string) $link->company_id, array_column($branches, 'id')) : [],
            'coupon' => $config['fields']['coupon'] ? (string) ($link->coupon_code ?? '') : null,
            'form_token' => $guard['token'], 'question' => $guard['question'],
            'utm' => PublicLinks::utm($link, $request->query()),
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }

    /** @param array<string, mixed> $common */
    private function bookPage(Request $request, OnlineLink $link, array $branches, array $common): Response
    {
        $config = OnlineSettings::for((string) $link->company_id, $branches[0]['id']);
        $guard = FormGuard::issue('book|'.$link->id, $request);

        return Inertia::render('Public/Book', $common + [
            'purposes' => array_values((array) $config['purposes']),
            'form_token' => $guard['token'], 'question' => $guard['question'],
            'utm' => PublicLinks::utm($link, $request->query()),
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }

    /** @param array<string, mixed> $common */
    private function coursesPage(OnlineLink $link, array $branches, array $common): Response
    {
        $companyId = (string) $link->company_id;
        $config = OnlineSettings::for($companyId, $branches[0]['id']);
        $programs = $this->programs($companyId, true);
        $fees = [];

        if ($config['show_fees'] && $programs !== []) {
            $today = now()->toDateString();
            $fees = DB::table('fee_rates as r')->join('fee_types as t', fn ($j) => $j->on('t.id', '=', 'r.fee_type_id')->on('t.company_id', '=', 'r.company_id'))
                ->where('r.company_id', $companyId)->whereIn('r.program_id', array_column($programs, 'id'))->whereNull('r.course_id')->where('t.is_active', true)
                ->where(fn ($q) => $q->whereNull('r.branch_id')->orWhereIn('r.branch_id', array_column($branches, 'id')))
                ->where('r.effective_from', '<=', $today)->where(fn ($q) => $q->whereNull('r.effective_to')->orWhere('r.effective_to', '>=', $today))
                ->groupBy('r.program_id', 't.name', 't.name_ur')->selectRaw('r.program_id, t.name, t.name_ur, min(r.amount) as amount')->get()
                ->groupBy('program_id')->map(fn ($rows) => $rows->map(fn ($r) => ['label' => ['en' => $r->name, 'ur' => $r->name_ur ?: $r->name], 'amount' => (float) $r->amount])->values()->all())->all();
        }

        return Inertia::render('Public/Courses', $common + [
            'programs' => array_map(fn ($p) => $p + ['fees' => $fees[$p['id']] ?? []], $programs),
            'show_fees' => (bool) $config['show_fees'],
        ])->toResponse(request())->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
    }

    /** @return list<array<string, mixed>> */
    private function programs(string $companyId, bool $details = false): array
    {
        return app(CurrentTenant::class)->runAs($companyId, null, fn () => Program::query()->where('is_active', true)->orderBy('name')
            ->when($details, fn ($q) => $q->withCount('programCourses'))
            ->get()->map(fn (Program $p) => ['id' => $p->id, 'name' => ['en' => $p->name, 'ur' => $p->name_ur ?: $p->name]]
                + ($details ? ['kind' => $p->kind->value, 'months' => $p->duration_months, 'courses' => (int) $p->program_courses_count] : []))->all());
    }

    /** @param list<string> $branchIds @return list<array{id: string, branch_id: string, label: string, from: string, to: string}> */
    private function timeSlots(string $companyId, array $branchIds): array
    {
        return DB::table('time_slots')->where('company_id', $companyId)->whereIn('branch_id', $branchIds)->where('is_active', true)
            ->orderBy('starts_at')->get(['id', 'branch_id', 'label', 'starts_at', 'ends_at'])
            ->map(fn ($s) => ['id' => $s->id, 'branch_id' => $s->branch_id, 'label' => $s->label, 'from' => substr((string) $s->starts_at, 0, 5), 'to' => substr((string) $s->ends_at, 0, 5)])->all();
    }

    /** @return list<string> pages of this link's branch(es) that are switched on */
    private function pagesOf(OnlineLink $link): array
    {
        return array_values(array_filter(['register', 'book', 'courses'], fn ($p) => PublicLinks::branches($link, $p) !== []));
    }

    private function link(Request $request, string $code): ?OnlineLink
    {
        $key = 'online-miss:'.OnlineTokens::ipHash($request->ip());
        if (RateLimiter::tooManyAttempts($key, self::MISS_LIMIT)) {
            return null;
        }

        $link = PublicLinks::find($code);
        if ($link === null) {
            RateLimiter::hit($key, 600);
        }

        return $link;
    }

    /**
     * @template T of OnlineRegistration|OnlineBooking
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private function byToken(Request $request, string $class, string $token): ?object
    {
        $key = 'online-miss:'.OnlineTokens::ipHash($request->ip());
        if (RateLimiter::tooManyAttempts($key, self::MISS_LIMIT) || ! OnlineTokens::looksValid($token)) {
            RateLimiter::hit($key, 600);

            return null;
        }

        $row = app(CurrentTenant::class)->withoutTenancy(fn () => $class::withoutGlobalScopes()->where('token_hash', OnlineTokens::hash($token))->first());
        if ($row === null) {
            RateLimiter::hit($key, 600);
        }

        return $row;
    }

    private function unavailable(Request $request, int $status): Response
    {
        return $this->private(Inertia::render('Public/Unavailable', ['status' => $status])->toResponse($request)->setStatusCode($status));
    }

    private function private(Response $response): Response
    {
        $response->headers->add(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }
}
