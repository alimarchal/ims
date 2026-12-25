<?php

use App\Models\Billing\Invoice;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\CashBook;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

/** One print behaviour: any list as a PDF (A4 / 80 mm), and an 80 mm version of the documents that were A4 only. */
beforeEach(function () {
    DefaultRoles::sync();
    $this->doc = fn (array $extra = [], int $rows = 3) => $extra + [
        'title' => 'Invoices', 'lang' => 'en', 'details' => ['Status: Paid', $rows.' rows'], 'currency' => true,
        'sections' => [[
            'columns' => [['header' => 'Number'], ['header' => 'Student'], ['header' => 'Total', 'align' => 'end', 'money' => true]],
            'rows' => array_map(fn (int $i) => ["INV-$i", "Ali Khan\nT-$i", 'Rs 1,000'], range(1, $rows)),
            'totals' => ['Total', '', 'Rs 3,000'],
        ]],
    ];
    $this->widthOf = fn (string $url) => (int) round((float) (preg_match('/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)/', $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf')->getContent(), $m) ? $m[1] : 0));
});

test('an Urdu name on an English document is printed in the Urdu font, not as empty boxes', function () {
    $pdf = app(PdfFactory::class);
    $row = fn (string $name) => '<html><body><table><tr><td>Student</td><td><b>'.$name.'</b> (MAIN-26-00002)</td></tr></table></body></html>';

    expect($pdf->fromHtml($row('بلال احمد')))->toContain('Lateef')
        ->and($pdf->batch([$row('Ali Khan'), $row('بلال احمد')], PdfFactory::RECEIPT_80MM))->toContain('Lateef')
        ->and($pdf->fromHtml($row('Ali Khan')))->not->toContain('Lateef');
});

test('a list prints on A4, landscape and 80 mm from one link', function () {
    $url = $this->actingAs($this->owner)->postJson('/print/list', ($this->doc)())->assertOk()->json('url');

    expect(($this->widthOf)($url))->toBe(595)
        ->and(($this->widthOf)($url.'?orient=landscape'))->toBe(842)
        ->and(($this->widthOf)($url.'?format=80mm'))->toBe(227);
    $this->assertSame(1, DB::table('activity_log')->where('event', 'report.printed')->count());
});

test('the paper shows the filters, the given rows only, the totals and Urdu direction', function () {
    $seen = [];
    View::creator('print.list', function ($view) use (&$seen) {
        $seen = $view->getData();
    });
    $url = $this->actingAs($this->owner)->postJson('/print/list', ($this->doc)(['lang' => 'ur', 'title' => 'انوائس'], 2))->json('url');
    $this->get($url)->assertOk();

    expect($seen['rtl'])->toBeTrue()
        ->and($seen['details'])->toBe(['Status: Paid', '2 rows'])
        ->and(array_column($seen['sections'][0]['rows'], 0))->toBe(['INV-1', 'INV-2'])
        ->and($seen['sections'][0]['totals'][2])->toBe('Rs 3,000')
        ->and($seen['notes'])->toBe([]);
});

test('a long list is cut with a note on the paper, and a longer one is refused', function () {
    $notes = null;
    View::creator('print.slip', function ($view) use (&$notes) {
        $notes = [$view->getData()['notes'], count($view->getData()['sections'][0]['rows'])];
    });
    $url = $this->actingAs($this->owner)->postJson('/print/list', ($this->doc)([], 301))->json('url');
    $this->get($url.'?format=80mm')->assertOk();
    expect($notes[1])->toBe(300)->and(implode($notes[0]))->toContain('first 300 rows');

    $this->postJson('/print/list', ($this->doc)([], 3002))->assertUnprocessable();
});

test('the audit log goes on landscape paper with old and new values', function () {
    $doc = ($this->doc)(['title' => 'Audit log', 'wide' => true, 'sections' => [[
        'columns' => [['header' => 'Date'], ['header' => 'User'], ['header' => 'What happened']],
        'rows' => [["01-Mar-2027\n10:00", "Owner\n127.0.0.1", "Course changed\nName: Word → Word 365"]],
    ]]]);
    $url = $this->actingAs($this->owner)->postJson('/print/list', $doc)->assertOk()->json('url');
    expect(($this->widthOf)($url))->toBe(842)->and(($this->widthOf)($url.'?orient=portrait'))->toBe(595);
});

test('a prepared list opens only for the same person', function () {
    $this->postJson('/print/list', ($this->doc)())->assertUnauthorized();
    $url = $this->actingAs($this->owner)->postJson('/print/list', ($this->doc)())->json('url');
    $this->actingAs($this->cashier())->get($url)->assertStatus(410);
    $this->actingAs($this->owner)->get($url)->assertOk();
});

test('the rows of a printed list come from the list page: its permission, branch and filters', function () {
    foreach ([$this->branchA, $this->branchB] as $branch) {
        $s = $this->student($branch, $branch->is($this->branchA) ? 'Ali' : 'Bina');
        $this->as($branch, fn () => app(ScheduleGenerator::class)->create($s, $branch->is($this->branchA) ? $this->input() : $this->input(['room_id' => null, 'slot_id' => null]), $this->owner));
    }
    $page = $this->actingAs($this->cashier())->get('/invoices');
    $read = fn (string $query) => $this->get('/invoices?per_page=100&'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => $page->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'Billing/Invoices/Index', 'X-Inertia-Partial-Data' => 'invoices'])->assertOk()->json('props.invoices.data');

    expect($read(''))->not->toBeEmpty()
        ->and(collect($read(''))->pluck('student.name')->unique()->all())->toBe(['Ali Khan'])
        ->and($read('filter[status]=void'))->toBe([]);
    $this->actingAs($this->staff($this->company, ['teacher'], [$this->branchA]))->get('/invoices')->assertForbidden();
});

test('documents and reports also print on the 80 mm roll', function () {
    $s = $this->student();
    $enrolment = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '1500', 'method' => 'cash', 'mode' => 'auto'], $this->owner));
    $invoice = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->firstOrFail());
    $this->actingAs($this->owner)->withSession(['branch_id' => $this->branchA->id]);

    foreach ([
        "/invoices/{$invoice->id}/pdf", "/billing/students/{$s->id}/statement.pdf", "/enrollments/{$enrolment->id}/schedule.pdf", '/cashbook/pdf?date=2027-03-01',
        '/reporting/fee-day/list?filter[date]=2027-03-01', '/reporting/fee-day/print?filter[date]=2027-03-01&docs=all', '/collections/sheet.pdf?by=slot',
        '/reporting/reports/defaulters/pdf', '/teacher-reports/pdf?view=slots',
    ] as $url) {
        expect(($this->widthOf)($url))->toBeGreaterThan(500, $url)
            ->and(($this->widthOf)($url.(str_contains($url, '?') ? '&' : '?').'format=80mm'))->toBe(227, $url);
    }
});

test('phone numbers, dates and changes keep their order in an Urdu document', function () {
    expect(ListDocument::text('0316-2585747', true))->toBe('<bdo dir="ltr">0316-2585747</bdo>')
        ->and(ListDocument::text('Ali Khan', true))->toBe('Ali Khan')
        ->and(ListDocument::text('رقم: 1,000 → 2,000', true))->toContain('<bdo dir="ltr">1,000 → 2,000</bdo>')
        ->and(ListDocument::text('علی → زید', true))->toContain(' ← ')
        ->and(strip_tags(ListDocument::text('01-دسمبر-2026 → 28-فروری-2027', true)))->toBe('01-دسمبر-2026 ← 28-فروری-2027')
        ->and(ListDocument::text("A & B\n<b>x</b>"))->toBe('A &amp; B<div class="second">&lt;b&gt;x&lt;/b&gt;</div>');
});

test('a date column that is empty in most rows keeps room for a whole date', function () {
    $rows = [...array_fill(0, 40, ['Tuition fee', '']), ['Tuition fee', '30-Jun-2027']];
    $widths = null;
    View::creator('print.list', function ($view) use (&$widths) {
        $widths = $view->getData()['sections'][0]['widths'];
    });
    app(ListDocument::class)->render(['title' => 'Rates', 'sections' => [['columns' => [['header' => 'Fee'], ['header' => 'To']], 'rows' => $rows]]], Letterhead::data($this->branchA->id));

    expect($widths[1])->toBeGreaterThanOrEqual($widths[0]);
});

test('payment methods are Urdu on the screen and English on the printed statement and day book', function () {
    $s = $this->student();
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '1500', 'method' => 'cash', 'mode' => 'auto'], $this->owner));
    app()->setLocale('ur');
    $paper = '';
    foreach (['billing.pdf.statement', 'billing.pdf.daybook', 'print.slip'] as $name) {
        View::composer($name, function ($view) use (&$paper) {
            $paper .= json_encode(collect($view->getData())->only(['statement', 'sections']), JSON_UNESCAPED_UNICODE);
        });
    }
    $day = $this->as($this->branchA, fn () => app(CashBook::class)->day($this->branchA->id, '2027-03-01'));
    expect($day['payments'][0]['method_label'])->toBe('نقد');

    $docs = app(BillingDocuments::class);
    foreach ([PdfFactory::A4, PdfFactory::RECEIPT_80MM] as $format) {
        $this->as($this->branchA, fn () => $docs->statement($s, false, $format));
        $this->as($this->branchA, fn () => $docs->dayBook($this->branchA->id, $day, false, $format));
    }
    expect($paper)->toContain('Receipt (Cash)')->not->toContain('نقد');
});
