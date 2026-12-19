<?php

namespace Tests\Feature\Catalog;

use App\Events\Billing\InvoiceRepriced;
use App\Models\Billing\InvoiceLine;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeRevision;
use App\Models\Fee\EnrollmentDiscount;
use App\Services\Catalog\FeeRevisionService;
use App\Services\Fees\FeeRateResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** Scenario: exam fee Rs 500 (global, open ended) -> Rs 700 from 2027-03-01. */
class FeeRevisionTest extends CatalogTestCase
{
    private FeeRate $exam;

    /** @var array<string, array{invoice: \App\Models\Billing\Invoice, line: InvoiceLine}> */
    private array $b = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->exam = $this->rate('exam');
        $this->assertSame('500.00', $this->exam->amount);

        $a = $this->student();
        $this->b['scheduled'] = $this->billed($a, $this->exam, '2027-03-10', 'scheduled');
        $b = $this->student();
        $this->b['issued'] = $this->billed($b, $this->exam, '2027-03-15', 'issued');
        $c = $this->student();
        $this->b['paid_part'] = $this->billed($c, $this->exam, '2027-03-12', 'issued');
        $this->pay($c, $this->b['paid_part']['invoice'], '100');
        $d = $this->student();
        $this->b['locked'] = $this->billed($d, $this->exam, '2027-03-11', 'scheduled', $this->enrollment($d, 'CIT', true));
        $e = $this->student();
        $this->b['before'] = $this->billed($e, $this->exam, '2027-02-20', 'issued');
        $f = $this->student();
        $this->b['discounted'] = $this->billed($f, $this->exam, '2027-03-20', 'issued', null, '500', '50');
        $this->b['students'] = compact('a', 'b', 'c', 'd', 'e', 'f');
    }

    private function pay($student, $invoice, string $amount): void
    {
        $this->as($this->branch, function () use ($student, $invoice, $amount) {
            $id = (string) \Illuminate\Support\Str::uuid7();
            DB::table('payments')->insert(['id' => $id, 'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'number' => 'R-'.random_int(1000, 9999), 'student_id' => $student->id,
                'received_on' => '2027-02-25', 'method' => 'cash', 'amount' => $amount, 'received_by' => $this->owner->id, 'status' => 'posted', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payment_allocations')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'company_id' => $this->company->id, 'payment_id' => $id, 'invoice_id' => $invoice->id,
                'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    private function input(array $over = []): array
    {
        return $over + [
            'scope' => 'fee_type', 'fee_type_ids' => [$this->id('fee_types', 'exam')], 'mode' => 'amount', 'amount' => '700', 'effective_from' => '2027-03-01',
            'branch_id' => null, 'apply_to' => 'issued_unpaid', 'honour_price_lock' => true,
        ];
    }

    private function unit(string $key): string
    {
        return (string) DB::table('invoice_lines')->where('id', $this->b[$key]['line']->id)->value('unit_amount');
    }

    private function snapshot(): array
    {
        return [
            DB::table('invoice_lines')->orderBy('id')->get(['id', 'unit_amount', 'discount_amount', 'fee_rate_id'])->toArray(),
            DB::table('invoices')->orderBy('id')->get(['id', 'subtotal', 'discount_total', 'total'])->toArray(),
            DB::table('fee_rates')->orderBy('id')->get(['id', 'amount', 'effective_from', 'effective_to'])->toArray(),
        ];
    }

    public function test_preview_writes_nothing_and_selects_the_right_lines(): void
    {
        $before = $this->snapshot();
        $revisions = FeeRevision::query()->count();

        $res = $this->as($this->branch, fn () => app(FeeRevisionService::class)->plan($this->input()));

        $this->assertEquals($before, $this->snapshot());
        $this->assertSame($revisions, FeeRevision::query()->count());

        $lineIds = array_column($res['rows'], 'line_id');
        // included: scheduled + issued-unpaid + the discounted one; excluded: part-paid, price-locked, due before the date
        $this->assertEqualsCanonicalizing([$this->b['scheduled']['line']->id, $this->b['issued']['line']->id, $this->b['discounted']['line']->id], $lineIds);
        $this->assertSame(1, $res['locked_skipped']);
        $this->assertSame(1, $res['totals']['rates']);
        $this->assertSame(3, $res['totals']['lines']);
        $this->assertSame('600.00', $res['totals']['difference'], '200 + 200 + 200 gross difference, minus nothing: discounted line keeps its flat 50');
    }

    public function test_applied_result_equals_the_preview_and_everything_is_recorded(): void
    {
        Event::fake([InvoiceRepriced::class]);
        $owner = $this->owner;

        $preview = $this->actingAs($owner)->postJson('/fees/revisions/preview', $this->input())->assertOk()->json();
        $this->assertSame(3, $preview['totals']['lines']);
        $this->assertCount(3, $preview['rows']);

        $res = $this->actingAs($owner)->postJson('/fees/revisions', $this->input(['reason' => 'Annual increase approved by management', 'fingerprint' => $preview['fingerprint']]))
            ->assertCreated()->json();

        $revision = FeeRevision::query()->findOrFail($res['id']);
        $this->assertSame('applied', $revision->status->value);

        $items = DB::table('fee_revision_items')->where('fee_revision_id', $revision->id)->get();
        $this->assertEqualsCanonicalizing(array_column($preview['rows'], 'line_id'), $items->pluck('invoice_line_id')->all(), 'applied lines == previewed lines');

        foreach ($preview['rows'] as $row) {
            $line = DB::table('invoice_lines')->where('id', $row['line_id'])->first();
            $item = $items->firstWhere('invoice_line_id', $row['line_id']);
            $this->assertSame($row['new_unit'], number_format((float) $line->unit_amount, 2, '.', ''));
            $this->assertSame($row['new_amount'], number_format((float) $line->amount, 2, '.', ''), 'previewed new amount == stored amount');
            $this->assertSame($row['old_unit'], number_format((float) $item->old_unit_amount, 2, '.', ''));
        }

        // untouched lines
        $this->assertSame('500.00', $this->unit('paid_part'));
        $this->assertSame('500.00', $this->unit('locked'), 'price-locked student keeps the old fee');
        $this->assertSame('500.00', $this->unit('before'));
        $this->assertSame('700.00', $this->unit('scheduled'));
        $this->assertSame('700.00', $this->unit('discounted'));

        // invoice totals follow the lines (database triggers)
        $this->assertSame('700.00', (string) DB::table('invoices')->where('id', $this->b['issued']['invoice']->id)->value('total'));
        $this->assertSame('650.00', (string) DB::table('invoices')->where('id', $this->b['discounted']['invoice']->id)->value('total'));

        // rates: old one closed the day before, new one open, resolver agrees
        $old = FeeRate::query()->findOrFail($this->exam->id);
        $this->assertSame('2027-02-28', $old->effective_to->toDateString());
        $new = FeeRate::query()->where('fee_revision_id', $revision->id)->firstOrFail();
        $this->assertSame(['700.00', '2027-03-01', null], [$new->amount, $new->effective_from->toDateString(), $new->effective_to]);
        $this->as($this->branch, function () {
            $r = app(FeeRateResolver::class);
            $r->flush();
            $t = $this->id('fee_types', 'exam');
            $this->assertSame('500.00', $r->resolve($t, null, null, null, null, '2027-02-28')->amount);
            $this->assertSame('700.00', $r->resolve($t, null, null, null, null, '2027-03-01')->amount);
        });

        Event::assertDispatchedTimes(InvoiceRepriced::class, 3);
        $this->assertDatabaseHas('activity_log', ['event' => 'fee_revision.applied', 'company_id' => $this->company->id]);
    }

    public function test_a_stale_preview_is_refused(): void
    {
        $preview = $this->actingAs($this->owner)->postJson('/fees/revisions/preview', $this->input())->json();

        // an invoice is paid between preview and apply
        $this->pay($this->b['students']['b'], $this->b['issued']['invoice'], '500');

        $this->actingAs($this->owner)->postJson('/fees/revisions', $this->input(['reason' => 'Increase', 'fingerprint' => $preview['fingerprint']]))
            ->assertStatus(422)->assertJsonPath('reason', 'preview_stale');
        $this->assertSame('500.00', $this->unit('scheduled'), 'nothing was applied');
        $this->assertSame(0, FeeRevision::query()->count());

        // and a made-up fingerprint never applies
        $this->actingAs($this->owner)->postJson('/fees/revisions', $this->input(['reason' => 'Increase', 'fingerprint' => str_repeat('a', 64)]))->assertStatus(422);
    }

    public function test_audience_options(): void
    {
        $svc = app(FeeRevisionService::class);
        $lines = fn (array $over) => $this->as($this->branch, fn () => collect($svc->plan($this->input($over))['rows'])->pluck('line_id')->all());

        $this->assertSame([], $lines(['apply_to' => 'new_admissions']), 'new admissions: rates only, no invoice touched');
        $this->assertEqualsCanonicalizing([$this->b['scheduled']['line']->id], $lines(['apply_to' => 'unissued']));
        $this->assertEqualsCanonicalizing([$this->b['issued']['line']->id], $lines(['apply_to' => 'selected_students', 'student_ids' => [$this->b['students']['b']->id]]));

        // switching the price-lock protection off includes the grandfathered student
        $this->assertContains($this->b['locked']['line']->id, $lines(['apply_to' => 'unissued', 'honour_price_lock' => false]));
    }

    public function test_percent_increase_rounds_and_scales_percent_discounts(): void
    {
        $f = $this->b['students']['f'];
        $scheme = $this->id('discount_schemes', 'sibling');
        $this->as($this->branch, function () use ($f, $scheme) {
            $e = $this->enrollment($f, 'DIT');
            $d = new EnrollmentDiscount;
            $d->forceFill(['enrollment_id' => $e->id, 'discount_scheme_id' => $scheme, 'type' => 'percent', 'value' => '10'])->save();
            DB::table('invoices')->where('id', $this->b['discounted']['invoice']->id)->update(['enrollment_id' => $e->id]);
            DB::table('invoice_lines')->where('id', $this->b['discounted']['line']->id)->update(['enrollment_discount_id' => $d->id, 'discount_amount' => '50']);
        });

        $plan = $this->as($this->branch, fn () => app(FeeRevisionService::class)->plan($this->input(['mode' => 'percent', 'percent' => '15', 'round_to' => 10, 'amount' => null])));
        $this->assertSame('580.00', $plan['changes'][0]['new'], '500 + 15% = 575 -> nearest Rs 10 = 580');
        $row = collect($plan['rows'])->firstWhere('line_id', $this->b['discounted']['line']->id);
        $this->assertSame('58.00', number_format((float) $row['new_unit'] - (float) $row['new_amount'], 2, '.', ''), 'the 10% concession scales with the new fee: 10% of 580');
        $this->assertSame('522.00', $row['new_amount']);
    }

    public function test_undo_restores_everything_until_somebody_pays(): void
    {
        $owner = $this->owner;
        $before = $this->snapshot();
        $preview = $this->actingAs($owner)->postJson('/fees/revisions/preview', $this->input())->json();
        $id = $this->actingAs($owner)->postJson('/fees/revisions', $this->input(['reason' => 'Increase', 'fingerprint' => $preview['fingerprint']]))->json('id');
        $this->assertNotSame($before, $this->snapshot());

        $this->actingAs($owner)->post("/fees/revisions/{$id}/undo", ['reason' => 'Management changed its mind'])->assertSessionHas('success');

        $after = $this->snapshot();
        // lines, invoice totals and the rate history are back exactly as before (updated_at is not compared)
        $this->assertEquals($before, $after);
        $this->assertSame('reversed', FeeRevision::query()->findOrFail($id)->status->value);
        $this->assertSame(0, FeeRate::query()->where('fee_revision_id', $id)->count());

        // second undo is refused (not applied any more)
        $this->actingAs($owner)->post("/fees/revisions/{$id}/undo", ['reason' => 'again'])->assertSessionHas('rule.reason', 'revision_not_undoable');
    }

    public function test_undo_is_blocked_once_an_affected_invoice_was_paid(): void
    {
        $preview = $this->actingAs($this->owner)->postJson('/fees/revisions/preview', $this->input())->json();
        $id = $this->actingAs($this->owner)->postJson('/fees/revisions', $this->input(['reason' => 'Increase', 'fingerprint' => $preview['fingerprint']]))->json('id');

        $this->pay($this->b['students']['b'], $this->b['issued']['invoice'], '300');

        $this->actingAs($this->owner)->post("/fees/revisions/{$id}/undo", ['reason' => 'oops'])->assertSessionHas('rule.reason', 'revision_not_undoable');
        $this->assertSame('700.00', $this->unit('issued'));
        $this->assertSame('applied', FeeRevision::query()->findOrFail($id)->status->value);
    }

    public function test_branch_override_revision_only_touches_that_branch(): void
    {
        $other = $this->otherBranch();
        $plan = $this->as($this->branch, fn () => app(FeeRevisionService::class)->plan($this->input(['branch_id' => $other->id, 'apply_to' => 'unissued'])));
        $this->assertTrue($plan['changes'][0]['override']);
        $this->assertSame($other->id, $plan['changes'][0]['branch_id']);
        $this->assertSame([], $plan['rows'], 'no invoice of the other branch exists');
    }

    public function test_permissions_and_branch_rules(): void
    {
        $payload = $this->input();
        foreach (['accountant', 'receptionist', 'branch_manager', 'teacher', 'viewer'] as $role) {
            $u = $this->staff([$role]);
            $this->actingAs($u)->postJson('/fees/revisions/preview', $payload)->assertForbidden();
            $this->actingAs($u)->postJson('/fees/revisions', $payload + ['reason' => 'x', 'fingerprint' => str_repeat('a', 64)])->assertForbidden();
            $this->actingAs($u)->get('/fees/revisions/new')->assertForbidden();
        }
        foreach (['accountant', 'receptionist', 'branch_manager'] as $role) {
            $this->actingAs($this->staff([$role]))->get('/fees/revisions')->assertOk();
        }
        $this->actingAs($this->staff(['teacher']))->get('/fees/revisions')->assertForbidden();

        // head office may preview; another institute's revision is a 404
        $this->actingAs($this->staff(['head_office_admin']))->postJson('/fees/revisions/preview', $payload)->assertOk();
        $revision = $this->as($this->branch, function () {
            $r = new FeeRevision;
            $r->fill(['title' => 'T', 'effective_from' => '2027-03-01', 'apply_to' => 'unissued', 'honour_price_lock' => true])->save();

            return $r;
        });
        $other = app(\App\Actions\CreateCompanyWithDefaults::class)(['name' => 'Other', 'short_name' => 'OTH2', 'owner_name' => 'O', 'owner_email' => 'o2@other.test', 'owner_password' => 'secret-123']);
        $this->actingAs($other['owner'])->get('/fees/revisions/'.$revision->id)->assertNotFound();
        $this->actingAs($other['owner'])->post('/fees/revisions/'.$revision->id.'/undo', ['reason' => 'abc'])->assertNotFound();
    }

    public function test_revision_list_has_a_constant_number_of_queries(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->owner)->get('/fees/revisions')->assertOk();
            $n = count(DB::getQueryLog());
            if (getenv('QDEBUG')) { fwrite(STDERR, implode("\n", array_map(fn ($q) => $q['query'], DB::getQueryLog()))."\n----\n"); }
            DB::disableQueryLog();

            return $n;
        };
        $make = function (int $n) {
            foreach (range(1, $n) as $i) {
                $this->as($this->branch, function () use ($i) {
                    $r = new FeeRevision;
                    $r->fill(['title' => "Rev $i", 'effective_from' => '2027-03-01', 'apply_to' => 'unissued', 'honour_price_lock' => true])->save();
                });
            }
        };
        $make(2);
        $queries(); // warm-up: permission and settings caches
        $few = $queries();
        $make(8);
        $this->assertSame($few, $queries(), 'revision list must not run queries per row');
    }
}
