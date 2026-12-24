<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Students\ExportController;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditPresenter;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Audit log of the current institute (branch-locked users see their branches' entries and company-level ones). */
class AuditController extends AdminController
{
    private const PRINT_LIMIT = 1000;

    private const EXPORT_LIMIT = 50000;

    public function __construct(private readonly AuditTrail $trail, private readonly AuditPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $user = $this->actor($request);

        // closures: a filter change (partial reload) only runs the query it needs
        return Inertia::render('Admin/Audit/Index', [
            'entries' => function () use ($request, $user) {
                $page = $this->trail->select($this->trail->filtered($user, $this->filters($request)))->paginate($this->perPage($request));

                return [
                    'data' => $this->presenter->rows(collect($page->items()), $user, $this->trail->timezone()),
                    'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                        'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
                ];
            },
            'tiles' => fn () => $this->trail->tiles($user),
            'options' => fn () => $this->trail->options($user),
            'today' => now($this->trail->timezone())->toDateString(),
        ]);
    }

    /** Print view of the filtered entries (A4, opens the print dialog). */
    public function print(Request $request): Response
    {
        $user = $this->actor($request);
        $filters = $this->filters($request);
        $rows = $this->trail->select($this->trail->filtered($user, $filters))->limit(self::PRINT_LIMIT + 1)->get();

        return Inertia::render('Admin/Audit/Print', [
            'rows' => $this->presenter->rows($rows->take(self::PRINT_LIMIT), $user, $this->trail->timezone(), details: false),
            'truncated' => $rows->count() > self::PRINT_LIMIT,
            'filters' => $this->describe($user, $filters),
        ]);
    }

    /** CSV of the filtered entries (UTF-8 with BOM, formula injection guarded). The export itself is logged. */
    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $user = $this->actor($request);
        $filters = $this->filters($request);
        $timezone = $this->trail->timezone();
        $urdu = app()->getLocale() === 'ur';
        $lang = $urdu ? 'ur' : 'en';
        $audit->log('audit.exported', null, ['filters' => $filters]);

        return response()->streamDownload(function () use ($user, $filters, $timezone, $lang) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $lang === 'ur'
                ? ['تاریخ', 'وقت', 'صارف', 'کیا ہوا', 'عمل', 'حصہ', 'ریکارڈ کی قسم', 'ریکارڈ', 'تبدیلیاں', 'برانچ', 'آئی پی']
                : ['Date', 'Time', 'User', 'What happened', 'Action', 'Area', 'Record type', 'Record', 'Changes', 'Branch', 'IP address'], escape: '');

            $before = null;
            for ($done = 0; $done < self::EXPORT_LIMIT; $done += 500) {
                $rows = $this->trail->select($this->trail->filtered($user, $filters))
                    ->when($before, fn ($q, $id) => $q->where('a.id', '<', $id))->limit(500)->get();

                foreach ($this->presenter->rows($rows, $user, $timezone) as $r) {
                    $changes = collect($r['changes'])->map(fn (array $c) => $c['field'][$lang].': '.($c['old'] ?? '-').' > '.($c['new'] ?? '-'))
                        ->concat(collect($r['facts'])->map(fn (array $f) => $f['field'][$lang].': '.$f['value']))->implode('; ');

                    fputcsv($out, array_map(ExportController::safe(...), [
                        $r['day'], $r['time'], $r['who'], $r['sentence'][$lang], $r['action'][$lang], $r['area'][$lang],
                        $r['record'][$lang] ?? '', $r['record']['name'] ?? '', $changes, $r['branch'], $r['ip'],
                    ]), escape: '');
                }
                if ($rows->count() < 500) {
                    break;
                }
                $before = $rows->last()->id;
            }
            fclose($out);
        }, 'audit-log-'.now($timezone)->format('Y-m-d-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        return collect((array) $request->query('filter', []))->only(AuditTrail::FILTERS)
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')->map(fn (string $v) => mb_substr(trim($v), 0, 200))->all();
    }

    /** Applied filters in words for the printed page. @return list<array{key: string, value: string|array}> */
    private function describe(User $user, array $filters): array
    {
        if ($filters === []) {
            return [];
        }
        $options = $this->trail->options($user);
        $lists = ['user' => 'users', 'area' => 'areas', 'action' => 'actions', 'type' => 'types', 'branch' => 'branches'];

        return collect($filters)->map(function (string $value, string $key) use ($options, $lists) {
            $picked = isset($lists[$key]) ? collect($options[$lists[$key]])->whereIn('value', explode(',', $value)) : null;

            return ['key' => $key, 'value' => $picked?->isNotEmpty()
                ? ['en' => $picked->map(fn ($o) => $o['en'] ?? $o['label'])->implode(', '), 'ur' => $picked->map(fn ($o) => $o['ur'] ?? $o['label'])->implode(', ')]
                : $value];
        })->values()->all();
    }
}
