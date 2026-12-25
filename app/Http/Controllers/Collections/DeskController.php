<?php

namespace App\Http\Controllers\Collections;

use App\Http\Controllers\Controller;
use App\Services\Collections\DeskQuery;
use App\Services\Messaging\Messenger;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * TODAY DESK for reception and accounts: what to collect today (due + overdue, grouped by teacher / room / slot / program / branch),
 * the coming schedule (7 / 14 / 30 days), today's classes and new admissions that have not paid. Read-only: collecting goes through
 * the billing cashier screen, reminders and promises through their own endpoints.
 */
class DeskController extends Controller
{
    /** Today desk (`/collections`). Partial reloads (`only`) re-run just the lists they ask for. */
    public function index(Request $request): Response
    {
        $desk = DeskQuery::make();
        $group = $this->group($request);
        $key = $this->key($request);
        $view = in_array($request->query('view'), ['today', 'overdue'], true) ? (string) $request->query('view') : 'all';
        $scope = $request->query('scope') === 'promised' ? 'promised' : 'open';
        $q = trim((string) $request->query('q', ''));
        $sort = in_array($request->query('sort'), ['amount', 'name'], true) ? (string) $request->query('sort') : 'oldest';
        $only = $this->only($request);
        $user = $request->user();
        $tenant = app(CurrentTenant::class);

        $base = fn (string $promises) => $this->viewFilter($desk->base(null, $desk->today, promises: $promises, q: $q !== '' ? $q : null, only: $only), $view, $desk->today);

        return Inertia::render('Collections/Desk', [
            'today' => $desk->today,
            'all_branches' => $tenant->branchId() === null,
            'filters' => ['group' => $group, 'key' => $key, 'view' => $view, 'scope' => $scope, 'q' => $q, 'sort' => $sort, 'only' => (object) array_map(fn ($ids) => implode(',', $ids), $only)],
            'choices' => fn () => $desk->choices(),
            'shown' => fn () => $desk->sum($base($scope === 'promised' ? 'hidden' : 'visible')),
            'totals' => fn () => $desk->totals($q !== '' ? $q : null) + ['collected' => $desk->collectedToday($user->id)],
            'groups' => fn () => $desk->groups($base($scope === 'promised' ? 'hidden' : 'visible'), $group),
            'rows' => fn () => $this->rows($request, $desk, $desk->wrapped($base($scope === 'promised' ? 'hidden' : 'visible'), $group, $key), $sort),
            'classes' => fn () => $desk->classesToday(),
            'admissions' => fn () => $desk->newAdmissions(),
            'strip' => fn () => $desk->perDay(CarbonImmutable::parse($desk->today)->addDay()->toDateString(), CarbonImmutable::parse($desk->today)->addDays(14)->toDateString()),
            'can' => ['collect' => $user->can('payments.collect'), 'remind' => $user->can('collections.remind'), 'promise' => $user->can('collections.promise')],
            'channels' => ['messaging' => class_exists(Messenger::class)],
        ]);
    }

    /** Coming schedule (`/collections/upcoming`): fee due dates of the next 7 / 14 / 30 days by day, with a breakdown and the students of one day. */
    public function upcoming(Request $request): Response
    {
        $desk = DeskQuery::make();
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 14;
        $group = $this->group($request);
        $key = $this->key($request);
        $from = CarbonImmutable::parse($desk->today)->addDay()->toDateString();
        $through = CarbonImmutable::parse($desk->today)->addDays($days)->toDateString();
        $statuses = ['scheduled', 'issued', 'partial'];
        $user = $request->user();

        $strip = $desk->perDay($from, $through);
        $date = (string) $request->query('date', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $from || $date > $through) {
            $date = collect($strip)->first(fn ($d) => $d['invoices'] > 0)['date'] ?? $from;
        }
        $window = fn () => $desk->base($from, $through, $statuses, 'all');

        return Inertia::render('Collections/Upcoming', [
            'today' => $desk->today,
            'days' => $days,
            'date' => $date,
            'all_branches' => app(CurrentTenant::class)->branchId() === null,
            'filters' => ['group' => $group, 'key' => $key],
            'strip' => $strip,
            'summary' => [
                'amount' => DeskQuery::money(array_sum(array_map(fn ($d) => (float) $d['amount'], $strip))),
                'invoices' => array_sum(array_column($strip, 'invoices')),
                'scheduled' => DeskQuery::money(array_sum(array_map(fn ($d) => (float) $d['scheduled'], $strip))),
            ],
            'by_day' => $desk->perDayGroups($from, $through, $group),
            'groups' => fn () => $desk->groups($window(), $group),
            'rows' => fn () => $this->rows($request, $desk, $desk->wrapped($desk->base($date, $date, $statuses, 'all'), $group, $key), 'amount'),
            'can' => ['collect' => $user->can('payments.collect'), 'remind' => $user->can('collections.remind')],
        ]);
    }

    /**
     * Printable collection sheet (A4, black-and-white friendly): one page per teacher / room / slot / program with tick boxes and amount
     * columns. `date` defaults to today; a later date lists what is due by then (promised-for-later students left out).
     */
    public function sheet(Request $request): HttpResponse
    {
        $date = (string) $request->query('date', '');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::parse($date)->toDateString() : CarbonImmutable::today()->toDateString();
        $by = $request->query('by');
        $by = is_string($by) && in_array($by, DeskQuery::GROUPS, true) ? $by : null;
        $key = $this->key($request);
        $desk = DeskQuery::make($date);
        $future = $date > CarbonImmutable::today()->toDateString();
        $overdue = $request->boolean('overdue', true);
        $only = $this->only($request);

        $rows = $by !== null && $key !== null
            ? $this->sheetFiltered($desk, $by, $key, $date, $overdue, $future, $only)
            : $desk->sheetRows($desk->base($overdue ? null : $date, $date, $future ? ['scheduled', 'issued', 'partial'] : ['issued', 'partial'], 'visible', only: $only), $by);

        $people = $desk->people(array_values(array_unique(array_map(fn ($r) => (string) $r->student_id, $rows))));
        $sections = [];
        foreach ($rows as $r) {
            $sections[$r->gkey]['label'] = $r->glabel;
            $sections[$r->gkey]['rows'][] = ['name' => $r->sname, 'admission_no' => $r->admission_no, 'phone' => $people[(string) $r->student_id]['phone'] ?? '', 'invoices' => (int) $r->invoices,
                'amount' => (float) $r->amount, 'oldest_due' => (string) $r->oldest_due, 'numbers' => (string) ($r->numbers ?? '')];
        }

        $letterhead = Letterhead::data(app(CurrentTenant::class)->branchId());
        if (PdfFactory::paper($request->query('format')) === PdfFactory::RECEIPT_80MM) {
            $names = ['teacher' => 'Teacher', 'room' => 'Room / lab', 'slot' => 'Time slot', 'program' => 'Program', 'branch' => 'Branch'];
            $day = CarbonImmutable::parse($date)->format('l, d-M-Y');
            $slips = array_map(fn (array $s) => $letterhead + [
                'title' => 'Fee Collection Sheet', 'period' => $day, 'signs' => ['Collected by', 'Checked by'],
                'details' => [$by ? $names[$by].': '.($s['label'] ?: 'Not assigned') : 'All students', count($s['rows']).' students'],
                'sections' => [ListDocument::section([['key' => 'who', 'text' => 'Student'], ['key' => 'phone', 'text' => 'Phone'], ['key' => 'oldest_due', 'text' => 'Due since', 'type' => 'date'], ['key' => 'got', 'text' => 'Received Rs'], ['key' => 'amount', 'text' => 'Due Rs', 'type' => 'money']],
                    array_map(fn ($r) => ['who' => $r['name']."\n".$r['admission_no'], 'got' => '..........................'] + $r, $s['rows']), ['amount' => array_sum(array_column($s['rows'], 'amount'))])],
            ], $sections ? array_values($sections) : [['label' => '', 'rows' => []]]);

            return PdfFactory::inline(app(ListDocument::class)->slips($slips, 'Collection sheet '.$date), 'collection-sheet-'.$date.'.pdf');
        }
        $bytes = app(PdfFactory::class)->fromView('collections.sheet', [
            'sections' => array_values($sections), 'date' => $date, 'by' => $by, 'overdue' => $overdue,
        ] + $letterhead, PdfFactory::A4, $request->boolean('bw'), 'Collection sheet '.$date);

        return PdfFactory::inline($bytes, 'collection-sheet-'.$date.'.pdf');
    }

    /** @return list<object> */
    private function sheetFiltered(DeskQuery $desk, ?string $by, string $key, string $date, bool $overdue, bool $future, array $only): array
    {
        $base = $desk->base($overdue ? null : $date, $date, $future ? ['scheduled', 'issued', 'partial'] : ['issued', 'partial'], 'visible', only: $only);
        // wrap, filter on the chosen group value, then aggregate like the sheet does
        [$col] = DeskQuery::dimension((string) $by);
        $filtered = DB::query()->fromSub($base, 'f')
            ->when($key === DeskQuery::UNASSIGNED, fn ($w) => $w->whereNull($col), fn ($w) => $w->where($col, $key))->select('f.*');

        return $desk->sheetRows($filtered, $by);
    }

    private function viewFilter(Builder $base, string $view, string $today): Builder
    {
        return match ($view) {
            'today' => $base->where('i.due_date', $today),
            'overdue' => $base->where('i.due_date', '<', $today),
            default => $base,
        };
    }

    /** `filter[teacher|room|slot|program|branch]`: comma lists of ids. @return array<string, list<string>> */
    private function only(Request $request): array
    {
        $out = [];
        foreach (DeskQuery::GROUPS as $dimension) {
            $v = $request->input('filter.'.$dimension);
            $ids = array_values(array_filter(explode(',', is_string($v) ? $v : ''), fn ($id) => Str::isUuid($id)));
            if ($ids !== []) {
                $out[$dimension] = $ids;
            }
        }

        return $out;
    }

    private function group(Request $request): string
    {
        $g = (string) $request->query('group', 'teacher');

        return in_array($g, DeskQuery::GROUPS, true) ? $g : 'teacher';
    }

    /** Group value to focus on: a uuid or the "unassigned" marker; anything else is ignored. */
    private function key(Request $request): ?string
    {
        $k = $request->query('key');

        return is_string($k) && ($k === DeskQuery::UNASSIGNED || preg_match('/^[0-9a-f-]{36}$/i', $k)) ? $k : null;
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, int|null>} */
    private function rows(Request $request, DeskQuery $desk, Builder $d, string $sort): array
    {
        $perPage = max(5, min(100, (int) $request->query('per_page', 25)));
        $page = $desk->studentRows($d, $sort)->paginate($perPage)->withQueryString();
        $people = $desk->people(collect($page->items())->pluck('student_id')->map(fn ($v) => (string) $v)->all());
        $messenger = class_exists(Messenger::class) ? app(Messenger::class) : null;
        $ur = app()->getLocale() === 'ur';

        return $this->page($page, function ($r) use ($people, $desk, $messenger, $ur) {
            $p = $people[(string) $r->student_id] ?? ['name' => '-', 'admission_no' => '', 'phone' => null, 'phone_of' => 'student', 'wa' => false, 'sms' => false, 'email' => false, 'last_reminder' => null];
            $amount = DeskQuery::money($r->amount);
            $text = $ur
                ? "السلام علیکم {$p['name']}، آپ کی Rs {$amount} فیس واجب الادا ہے۔ براہ کرم جلد ادا کر دیں۔ شکریہ"
                : "Assalam o Alaikum {$p['name']}, a fee of Rs {$amount} is due at our institute. Please pay at your earliest convenience. Thank you.";

            return [
                'student_id' => (string) $r->student_id, 'name' => $p['name'], 'admission_no' => $p['admission_no'],
                'phone' => $p['phone'], 'phone_of' => $p['phone_of'], 'tel' => $p['phone'] ? 'tel:'.preg_replace('/[^\d+]/', '', (string) $p['phone']) : null,
                'wa_link' => $p['phone'] && $messenger ? $messenger->whatsappLink((string) $p['phone'], $text) : null,
                'consent' => ['whatsapp' => $p['wa'], 'sms' => $p['sms'], 'email' => $p['email']],
                'invoices' => (int) $r->invoices, 'amount' => $amount, 'oldest_due' => (string) $r->oldest_due,
                'days_overdue' => max(0, (int) CarbonImmutable::parse($r->oldest_due)->diffInDays($desk->today, false)),
                'promised_date' => $r->promised_date ? (string) $r->promised_date : null, 'promise_id' => $r->promise_id, 'promise_broken' => (bool) $r->promise_broken,
                'teachers' => (string) ($r->teachers ?? ''), 'rooms' => (string) ($r->rooms ?? ''), 'slots' => (string) ($r->slots ?? ''), 'programs' => (string) ($r->programs ?? ''),
                'branch' => (string) $r->branch_name, 'numbers' => (string) ($r->numbers ?? ''), 'scheduled' => (bool) $r->has_scheduled,
                'invoice_id' => (int) $r->invoices === 1 ? explode(',', (string) $r->invoice_ids)[0] : null,
                'last_reminder' => $p['last_reminder'],
                'collect_url' => '/payments/collect?student='.$r->student_id,
            ];
        });
    }

    /** @return array{data: list<mixed>, meta: array<string, int|null>} */
    private function page(LengthAwarePaginator $p, callable $map): array
    {
        return [
            'data' => collect($p->items())->map($map)->values()->all(),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(),
                'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()],
        ];
    }
}
