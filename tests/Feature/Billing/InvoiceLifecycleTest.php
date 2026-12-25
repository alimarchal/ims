<?php

namespace Tests\Feature\Billing;

use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\InvoiceRepriced;
use App\Events\Calendar\CalendarChanged;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Calendar\Holiday;
use App\Models\Fee\FeeType;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Services\Pdf\PdfFactory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

uses(InvoiceLifecycleTestHelpers::class);

test('issue due command numbers scheduled invoices once', function () {
    $e = $this->enrol();
    Event::fake([InvoiceIssued::class]);
    $this->goTo('2027-03-10');

    $this->artisan('ims:invoices:issue-due')->expectsOutputToContain('Issued 1 invoice(s)')->assertSuccessful();
    $this->artisan('ims:invoices:issue-due')->expectsOutputToContain('Issued 0 invoice(s)')->assertSuccessful();

    $issued = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)->whereNotNull('number')->orderBy('number')->pluck('number')->all());
    $this->assertCount(2, $issued);
    $this->assertNotSame($issued[0], $issued[1]);
    Event::assertDispatchedTimes(InvoiceIssued::class, 1);
});

test('late fees are added once after the grace days', function () {
    $e = $this->enrol();
    Event::fake([InvoiceRepriced::class]);
    // admission invoice due 6 March; seed rule: 5 grace days, 10 %, cap 500
    $this->goTo('2027-03-11');
    $this->artisan('ims:invoices:apply-late-fees')->expectsOutputToContain('Added 0 late fine(s)');
    $this->goTo('2027-03-12');
    $this->artisan('ims:invoices:apply-late-fees')->expectsOutputToContain('Added 1 late fine(s)');
    $this->artisan('ims:invoices:apply-late-fees')->expectsOutputToContain('Added 0 late fine(s)');

    $inv = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)->orderBy('due_date')->first());
    $this->assertSame('50.00', (string) $inv->fine_total);
    $this->assertSame('550.00', (string) $inv->total);
    Event::assertDispatched(InvoiceRepriced::class, fn ($ev) => $ev->oldTotal === '500.00' && $ev->newTotal === '550.00');
});

test('scheduled invoice can be edited but issued cannot', function () {
    $e = $this->enrol();
    [$opening, $course] = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)->orderBy('due_date')->with('lines')->take(2)->get()->all());

    $line = $course->lines->first();
    $saved = $this->as($this->branchA, fn () => app(InvoiceService::class)->updateScheduled($course, ['issue_date' => '2027-03-10', 'due_date' => '2027-03-20',
        'lines' => [['id' => $line->id, 'description' => 'Tuition (adjusted)', 'unit_amount' => '900', 'discount_amount' => '100']]]));
    $this->assertSame('800.00', (string) $saved->total);
    $this->assertSame('2027-03-20', $saved->due_date->toDateString());

    try {
        $this->as($this->branchA, fn () => app(InvoiceService::class)->updateScheduled($opening, ['due_date' => '2027-03-30']));
        $this->fail('issued invoice is not editable');
    } catch (RuleViolation $ex) {
        $this->assertSame('invoice_issued', $ex->reason);
    }
});

test('paid invoice lines are frozen by the database', function () {
    $e = $this->enrol();
    $s = $this->as($this->branchA, fn () => Enrollment::query()->find($e->id)->student()->first());
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '500', 'method' => 'cash'], $this->owner));
    $opening = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)->orderBy('due_date')->first());
    $type = $this->as($this->branchA, fn () => FeeType::query()->where('code', 'exam')->first());

    try {
        $this->as($this->branchA, fn () => app(InvoiceService::class)->addLine($opening, $type, 'Exam', '100.00'));
        $this->fail('expected invoice_locked');
    } catch (RuleViolation $ex) {
        $this->assertSame('invoice_locked', $ex->reason);
    }
});

test('manual shift moves planned runs and unpaid invoices only', function () {
    $e = $this->enrol();
    $n = $this->as($this->branchA, fn () => app(ScheduleRebuilder::class)->shiftFrom($e, CarbonImmutable::parse('2027-03-22'), 'student travelling'));
    $this->assertSame(2, $n);

    $items = $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get());
    $this->assertSame(['2027-03-22', '2027-03-25'], [$items[0]->starts_on->toDateString(), $items[0]->ends_on->toDateString()]);
    $this->assertSame('2027-03-26', $items[1]->starts_on->toDateString());

    $invoices = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)->orderBy('due_date')->get());
    $this->assertSame('2027-03-06', $invoices[0]->due_date->toDateString(), 'admission invoice untouched');
    $this->assertSame(['2027-03-17', '2027-03-22'], [$invoices[1]->issue_date->toDateString(), $invoices[1]->due_date->toDateString()]);
    $this->assertSame($items[1]->ends_on->toDateString(), $invoices[3]->due_date->toDateString(), 'certificate follows the last run');

    try {
        $this->as($this->branchA, fn () => app(ScheduleRebuilder::class)->shiftFrom($e, CarbonImmutable::parse('2027-03-30'), ''));
        $this->fail('reason required');
    } catch (RuleViolation $ex) {
        $this->assertSame('reason_required', $ex->reason);
    }
});

test('calendar change re lays the schedule', function () {
    $e = $this->enrol();
    $this->as($this->branchA, function () {
        $h = new Holiday(['date' => '2027-03-16', 'name' => 'Sudden closure', 'kind' => 'custom', 'is_closed' => true]);
        $h->save();
    });
    event(new CalendarChanged('2027-03-16', $this->company->id, null));

    $items = $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get());
    $this->assertSame(['2027-03-15', '2027-03-19'], [$items[0]->starts_on->toDateString(), $items[0]->ends_on->toDateString()]);
    $this->assertSame('2027-03-20', $items[1]->starts_on->toDateString());
    $this->assertSame(1, $this->as($this->branchA, fn () => InvoiceLine::query()->whereNotNull('enrollment_item_id')->where('enrollment_item_id', $items[1]->id)->count()));
    $course2 = $this->as($this->branchA, fn () => Invoice::query()->whereIn('id', InvoiceLine::query()->select('invoice_id')->where('enrollment_item_id', $items[1]->id))->first());
    $this->assertSame('2027-03-20', $course2->due_date->toDateString());
});

test('nothing is owed on a cancelled invoice: list, page, filter, sorting, search and paper', function () {
    $e = $this->enrol();
    [$void, $next] = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)->orderBy('due_date')->take(2)->get()->all());
    $this->as($this->branchA, fn () => app(InvoiceService::class)->void($void, 'mistake', $this->owner));
    $rows = fn (string $query) => collect($this->actingAs($this->cashier())->get('/invoices?per_page=100&'.$query)->assertOk()->inertiaProps('invoices.data'));

    expect($rows('')->firstWhere('id', $void->id)['balance'])->toBe('0.00')
        ->and($rows('filter[balance_min]=1')->pluck('id'))->not->toContain($void->id)->toContain($next->id)
        ->and($rows('sort=balance')->first()['id'])->toBe($void->id);
    $this->get("/invoices/{$void->id}")->assertOk()->assertInertia(fn ($p) => $p->where('invoice.balance', '0.00')->where('invoice.total', '500.00'));
    expect($this->actingAs($this->owner)->getJson('/search?q='.$void->number)->json('groups.0.items.0.subtitle'))->toContain('Rs 0 / 500');

    $slip = $this->as($this->branchA, fn () => app(PdfFactory::class)->html('billing.pdf.invoice-80mm', ['invoice' => $void->fresh()->load('lines', 'enrollment.program'), 'student' => $e->student,
        'company' => $this->company, 'branch' => $this->branchA, 'qr' => null]));
    expect($slip)->toContain('*** VOID ***')->not->toContain('DUE Rs')->not->toContain('PAID IN FULL');
});

trait InvoiceLifecycleTestHelpers
{
    private function enrol(array $extra = []): Enrollment
    {
        return $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(), $this->input($extra + ['joining_date' => '2027-03-15']), $this->owner));
    }

    private function goTo(string $date): void
    {
        CarbonImmutable::setTestNow($date.' 08:00:00');
        Carbon::setTestNow($date.' 08:00:00');
    }
}
