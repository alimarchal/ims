<?php

namespace App\Services\Reporting;

use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\DocumentSharer;
use App\Services\Dashboard\DashboardScope;
use App\Services\Messaging\Messenger;
use App\Services\Pdf\PdfFactory;
use App\Services\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * The fee desk of ONE day: every invoice due that day and every receipt taken that day, with the student's class hour, teacher and
 * room (the course run named on the invoice, else the run of the student's enrolment that covers the day). Filters: hour, teacher,
 * room, kind (due / paid). "Print all" merges the documents into one PDF ordered by hour (A4 black & white, or 80 mm thermal for
 * receipts); "Send" queues each document's signed download link through the Messenger, which honours every contact's opt-in.
 */
final class FeeDay
{
    public const MAX_PRINT = 300;

    public readonly CarbonImmutable $date;

    private ReportContext $ctx;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $rows = null;

    /** @param array<string, mixed> $filters */
    public function __construct(private readonly User $user, array $filters)
    {
        $clean = [];
        $d = (string) ($filters['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && CarbonImmutable::createFromFormat('!Y-m-d', $d)?->format('Y-m-d') === $d) {
            $clean['date'] = $d;
        }
        foreach (['branch', 'room'] as $k) {
            $v = (string) ($filters[$k] ?? '');
            if (preg_match('/^[0-9a-f-]{36}$/i', $v)) {
                $clean[$k] = strtolower($v);
            }
        }
        $h = (string) ($filters['hour'] ?? '');
        if (preg_match('/^(\d{2}:\d{2}|none)$/', $h)) {
            $clean['hour'] = $h;
        }
        $t = (string) ($filters['teacher'] ?? '');
        if (ctype_digit($t)) {
            $clean['teacher'] = $t;
        }
        $k = (string) ($filters['kind'] ?? '');
        if (in_array($k, ['due', 'paid'], true)) {
            $clean['kind'] = $k;
        }
        $this->ctx = new ReportContext(DashboardScope::forUser($user), $clean, $user);
        $this->date = $this->ctx->date('date');
    }

    /** @return array<string, string> */
    public function applied(): array
    {
        return $this->ctx->filters + ['date' => $this->date->toDateString()];
    }

    /**
     * Invoices due + receipts of the day, filtered, ordered by hour then student.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $d = $this->date->toDateString();
        $c = $this->ctx;
        $kind = $c->filter('kind');

        $runOfDay = "SELECT ei.room_id, ei.slot_id, ei.teacher_id, e2.teacher_id AS e_teacher FROM enrollment_items ei JOIN enrollments e2 ON e2.id = ei.enrollment_id
            WHERE ei.company_id = %1\$s.company_id AND %2\$s AND ei.status IN ('planned', 'running', 'done')
            ORDER BY %3\$s (?::date BETWEEN ei.starts_on AND ei.ends_on) DESC, CASE ei.status WHEN 'running' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END, ei.starts_on LIMIT 1";

        $invoices = collect();
        if ($kind !== 'paid') {
            $invoices = $c->q('invoices as i')
                ->join('students as s', 's.id', '=', 'i.student_id')
                ->leftJoinLateral(sprintf($runOfDay, 'i', 'ei.enrollment_id = i.enrollment_id',
                    '(EXISTS (SELECT 1 FROM invoice_lines il WHERE il.invoice_id = i.id AND il.enrollment_item_id = ei.id)) DESC,'), 'it')
                ->addBinding($d, 'join')
                ->whereIn('i.status', ['issued', 'partial', 'paid'])->whereNull('i.voided_at')->where('i.due_date', $d)
                ->get(['i.id', 'i.number', 'i.total as amount', 'i.balance', 'i.status', 'i.student_id', 'i.branch_id', 's.admission_no',
                    DB::raw("trim(s.first_name || ' ' || coalesce(s.last_name, '')) as student"), 'it.room_id', 'it.slot_id', DB::raw('coalesce(it.teacher_id, it.e_teacher) as teacher_id')])
                ->map(fn ($r) => (array) $r + ['type' => 'invoice']);
        }

        $receipts = collect();
        if ($kind !== 'due') {
            $receipts = $c->q('payments as p')
                ->join('students as s', 's.id', '=', 'p.student_id')
                ->leftJoinLateral(sprintf($runOfDay, 'p', 'e2.student_id = p.student_id', ''), 'it')
                ->addBinding($d, 'join')
                ->where('p.status', 'posted')->where('p.received_on', $d)
                ->get(['p.id', 'p.number', 'p.amount', DB::raw('0 as balance'), 'p.status', 'p.student_id', 'p.branch_id', 'p.method', 's.admission_no',
                    DB::raw("trim(s.first_name || ' ' || coalesce(s.last_name, '')) as student"), 'it.room_id', 'it.slot_id', DB::raw('coalesce(it.teacher_id, it.e_teacher) as teacher_id')])
                ->map(fn ($r) => (array) $r + ['type' => 'receipt']);
        }

        $all = $invoices->concat($receipts);
        $slots = DB::table('time_slots')->whereIn('id', $all->pluck('slot_id')->filter()->unique()->values())->get(['id', 'starts_at', 'ends_at', 'label'])->keyBy('id');
        $rooms = DB::table('rooms')->whereIn('id', $all->pluck('room_id')->filter()->unique()->values())->pluck('name', 'id');
        $teachers = DB::table('users')->whereIn('id', $all->pluck('teacher_id')->filter()->unique()->values())->pluck('name', 'id');
        $phones = DB::table('contact_points')->whereIn('student_id', $all->pluck('student_id')->unique()->values())->where('kind', 'mobile')->where('is_active', true)
            ->orderByDesc('is_primary')->get(['student_id', 'value'])->groupBy('student_id')->map(fn ($g) => $g->first()->value);

        $rows = $all->map(function (array $r) use ($slots, $rooms, $teachers, $phones) {
            $slot = $r['slot_id'] ? $slots[$r['slot_id']] ?? null : null;

            return [
                'type' => $r['type'], 'id' => $r['id'], 'number' => $r['number'], 'amount' => number_format((float) $r['amount'], 2, '.', ''),
                'balance' => number_format((float) $r['balance'], 2, '.', ''), 'status' => $r['status'], 'method' => $r['method'] ?? null,
                'student_id' => $r['student_id'], 'admission_no' => $r['admission_no'], 'student' => $r['student'], 'phone' => $phones[$r['student_id']] ?? null,
                'hour' => $slot ? substr((string) $slot->starts_at, 0, 5) : null, 'hour_label' => $slot ? substr((string) $slot->starts_at, 0, 5).'-'.substr((string) $slot->ends_at, 0, 5) : null,
                'room_id' => $r['room_id'], 'room' => $r['room_id'] ? ($rooms[$r['room_id']] ?? null) : null,
                'teacher_id' => $r['teacher_id'] !== null ? (int) $r['teacher_id'] : null, 'teacher' => $r['teacher_id'] ? ($teachers[$r['teacher_id']] ?? null) : null,
            ];
        });

        if ($h = $c->filter('hour')) {
            $rows = $rows->filter(fn ($r) => $h === 'none' ? $r['hour'] === null : $r['hour'] === $h);
        }
        if ($t = $c->filter('teacher')) {
            $rows = $rows->filter(fn ($r) => $r['teacher_id'] === (int) $t);
        }
        if ($room = $c->filter('room')) {
            $rows = $rows->filter(fn ($r) => $r['room_id'] === $room);
        }

        return $this->rows = $rows->sortBy(fn ($r) => ($r['hour'] ?? '99:99').'|'.$r['student'].'|'.$r['type'])->values();
    }

    /** Per hour: documents, due amount, received amount. @return list<array<string, mixed>> */
    public function hours(): array
    {
        return $this->rows()->groupBy(fn ($r) => $r['hour'] ?? 'none')->map(fn ($g, $h) => [
            'hour' => $h, 'label' => $g[0]['hour_label'] ?? null, 'count' => $g->count(), 'students' => $g->pluck('student_id')->unique()->count(),
            'due' => number_format($g->where('type', 'invoice')->sum(fn ($r) => (float) $r['balance']), 2, '.', ''),
            'received' => number_format($g->where('type', 'receipt')->sum(fn ($r) => (float) $r['amount']), 2, '.', ''),
        ])->sortKeys()->values()->all();
    }

    /** @return array<string, mixed> */
    public function totals(): array
    {
        $r = $this->rows();

        return [
            'invoices' => $r->where('type', 'invoice')->count(), 'receipts' => $r->where('type', 'receipt')->count(), 'students' => $r->pluck('student_id')->unique()->count(),
            'due' => number_format($r->where('type', 'invoice')->sum(fn ($x) => (float) $x['amount']), 2, '.', ''),
            'outstanding' => number_format($r->where('type', 'invoice')->sum(fn ($x) => (float) $x['balance']), 2, '.', ''),
            'received' => number_format($r->where('type', 'receipt')->sum(fn ($x) => (float) $x['amount']), 2, '.', ''),
        ];
    }

    /** @return array<string, list<array{value: string, label: string}>> */
    public function options(): array
    {
        $all = (new self($this->user, array_diff_key($this->applied(), array_flip(['hour', 'teacher', 'room', 'kind']))))->rows();
        $c = $this->ctx;

        return [
            'hours' => $all->filter(fn ($r) => $r['hour'] !== null)->unique('hour')->sortBy('hour')->map(fn ($r) => ['value' => $r['hour'], 'label' => $r['hour_label']])->values()->all(),
            'teachers' => $all->filter(fn ($r) => $r['teacher_id'] !== null)->unique('teacher_id')->sortBy('teacher')->map(fn ($r) => ['value' => (string) $r['teacher_id'], 'label' => (string) $r['teacher']])->values()->all(),
            'rooms' => $all->filter(fn ($r) => $r['room_id'] !== null)->unique('room_id')->sortBy('room')->map(fn ($r) => ['value' => $r['room_id'], 'label' => (string) $r['room']])->values()->all(),
            'branches' => $c->scope()->branchId === null && count($c->scope()->branchIds) > 1
                ? $c->c('branches as b')->whereIn('b.id', $c->scope()->branchIds)->orderBy('b.code')->get(['b.id', 'b.name'])->map(fn ($b) => ['value' => $b->id, 'label' => $b->name])->all()
                : [],
        ];
    }

    /**
     * One PDF with every document of the (filtered) day, in hour order.
     *
     * @param  'all'|'invoices'|'receipts'  $docs
     * @param  'a4'|'thermal'  $format  thermal = 80 mm receipts (invoices stay A4)
     * @param  list<string>|null  $ids  only these documents (the user's tick boxes)
     */
    public function printAll(string $docs = 'all', string $format = 'a4', ?array $ids = null): string
    {
        $rows = $this->selected($docs, $ids);
        abort_if($rows->isEmpty(), 422, __('Nothing to print for this day and filter.'));
        abort_if($rows->count() > self::MAX_PRINT, 422, __('Too many documents (:n). Narrow the filter (hour, teacher, class) and print in parts.', ['n' => $rows->count()]));

        $billing = app(BillingDocuments::class);
        $invoices = Invoice::query()->whereIn('id', $rows->where('type', 'invoice')->pluck('id'))->get()->keyBy('id');
        $payments = Payment::query()->whereIn('id', $rows->where('type', 'receipt')->pluck('id'))->get()->keyBy('id');

        $merged = app(PdfFactory::class)->make(PdfFactory::A4, ['PDFA' => false]);
        $merged->SetTitle('Fee documents '.$this->date->format('d-M-Y'));
        foreach ($rows as $r) {
            $bytes = $r['type'] === 'invoice'
                ? $billing->invoice($invoices[$r['id']], true)
                : $billing->receipt($payments[$r['id']], $format === 'thermal' ? PdfFactory::RECEIPT_80MM : PdfFactory::A4, true);
            $pages = $merged->setSourceFile(StreamReader::createByString($bytes));
            for ($p = 1; $p <= $pages; $p++) {
                $tpl = $merged->importPage($p);
                $size = $merged->getTemplateSize($tpl);
                $merged->AddPageByArray(['orientation' => $size['width'] > $size['height'] ? 'L' : 'P', 'sheet-size' => [$size['width'], $size['height']]]);
                $merged->useTemplate($tpl);
            }
        }
        app(AuditLogger::class)->log('report.printed', null, ['report' => 'fee_day', 'filters' => $this->applied(), 'documents' => $rows->count(), 'format' => $format]);

        return $merged->Output('', 'S');
    }

    /**
     * What a send would do, per channel: how many documents can go (the student or a guardian opted in) and how many cannot.
     *
     * @param  list<string>|null  $ids
     * @return array{documents: int, students: int, reachable: int, no_consent: int}
     */
    public function sendPreview(string $channel, string $docs = 'all', ?array $ids = null): array
    {
        $rows = $this->selected($docs, $ids);
        $reach = $this->reachable($rows->pluck('student_id')->unique()->values()->all(), $channel);
        $ok = $rows->filter(fn ($r) => isset($reach[$r['student_id']]))->count();

        return ['documents' => $rows->count(), 'students' => $rows->pluck('student_id')->unique()->count(), 'reachable' => $ok, 'no_consent' => $rows->count() - $ok];
    }

    /**
     * Queue each document's signed link (and, by e-mail, the PDF) through the Messenger. Consent is checked by the Messenger itself
     * (a skipped row "no consent" is logged); the same document is never sent twice on the same channel (dedupe key).
     *
     * @param  list<string>|null  $ids
     * @return array{queued: int, skipped: int}
     */
    public function send(string $channel, string $docs = 'all', ?array $ids = null): array
    {
        $rows = $this->selected($docs, $ids);
        $sharer = app(DocumentSharer::class);
        $messenger = app(Messenger::class);
        $students = Student::query()->whereIn('id', $rows->pluck('student_id')->unique())->get()->keyBy('id');
        $inst = (string) DB::table('companies')->where('id', $this->ctx->scope()->companyId)->value('name');
        $queued = 0;
        $skipped = 0;
        foreach ($rows as $r) {
            $student = $students[$r['student_id']] ?? null;
            if ($student === null) {
                continue;
            }
            $link = $sharer->signedUrl($r['type'], $r['id']);
            $what = $r['type'] === 'invoice'
                ? __('Fee invoice :n of Rs :a, due :d', ['n' => $r['number'], 'a' => number_format((float) $r['amount']), 'd' => $this->date->format('d-M-Y')])
                : __('Fee receipt :n of Rs :a. Thank you', ['n' => $r['number'], 'a' => number_format((float) $r['amount'])]);
            $text = $inst.': '.$student->first_name.', '.$what.'. '.$link;
            $out = $messenger->queue('doc_share', $student, [
                '_body' => $text, '_subject' => ucfirst($r['type']).' '.$r['number'], '_created_by' => $this->user->id, 'document_link' => $link,
                '_dedupe' => 'fee_day:'.$r['type'].':'.$r['id'].':'.$channel, '_extra' => [$r['type'] === 'invoice' ? 'invoice_id' : 'payment_id' => $r['id']],
            ], [$channel]);
            $ok = count(array_filter($out, fn ($m) => (string) ($m->status->value ?? $m->status) === 'queued'));
            $queued += $ok;
            $skipped += $ok === 0 ? 1 : 0;
        }
        app(AuditLogger::class)->log('fee_day.sent', null, ['date' => $this->date->toDateString(), 'channel' => $channel, 'queued' => $queued, 'skipped' => $skipped]);

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /** @param list<string>|null $ids @return Collection<int, array<string, mixed>> */
    private function selected(string $docs, ?array $ids): Collection
    {
        $rows = $this->rows();
        if ($docs === 'invoices') {
            $rows = $rows->where('type', 'invoice');
        } elseif ($docs === 'receipts') {
            $rows = $rows->where('type', 'receipt');
        }
        if ($ids !== null) {
            $want = array_flip($ids);
            $rows = $rows->filter(fn ($r) => isset($want[$r['id']]));
        }

        return $rows->values();
    }

    /** Students reachable on a channel (own or guardian contact with the opt-in). @param list<string> $studentIds @return array<string, true> */
    private function reachable(array $studentIds, string $channel): array
    {
        if ($studentIds === []) {
            return [];
        }
        $flag = in_array($channel, ['sms', 'whatsapp', 'email'], true) ? $channel.'_opt_in' : 'sms_opt_in';
        $kind = $channel === 'email' ? 'email' : 'mobile';
        $own = DB::table('contact_points')->whereIn('student_id', $studentIds)->where('kind', $kind)->where('is_active', true)->where($flag, true)->pluck('student_id');
        $guard = DB::table('student_guardians as sg')->join('contact_points as cp', 'cp.guardian_id', '=', 'sg.guardian_id')
            ->whereIn('sg.student_id', $studentIds)->where('cp.kind', $kind)->where('cp.is_active', true)->where("cp.$flag", true)->pluck('sg.student_id');

        return array_fill_keys($own->concat($guard)->unique()->all(), true);
    }
}
