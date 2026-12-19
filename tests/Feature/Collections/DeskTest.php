<?php

namespace Tests\Feature\Collections;

use App\Models\Branch;
use App\Models\Collections\FeePromise;
use App\Models\Student\Student;
use App\Services\Collections\DeskQuery;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\BillingTestCase;

/** Today desk: tenant isolation, grouping totals, reminder consent, promise-to-pay, permissions, query count. "Today" = Monday 2027-03-01. */
class DeskTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
    }

    private function invoice(Branch $branch, Student $student, string $due, float $amount = 3000, string $status = 'issued', ?string $enrollmentId = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('invoices')->insert([
            'id' => $id, 'company_id' => $this->company->id, 'branch_id' => $branch->id, 'number' => $status === 'scheduled' ? null : 'T-'.Str::random(8), 'student_id' => $student->id,
            'enrollment_id' => $enrollmentId, 'issue_date' => CarbonImmutable::parse($due)->subDays(10)->toDateString(), 'due_date' => $due, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoice_lines')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'invoice_id' => $id, 'fee_type_id' => DB::table('fee_types')->where('company_id', $this->company->id)->value('id'),
            'description' => 'Tuition', 'qty' => 1, 'unit_amount' => $amount, 'discount_amount' => 0, 'sort' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function contact(Student $s, string $kind, string $value, bool $sms = false, bool $wa = false, bool $email = false): void
    {
        DB::table('contact_points')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $s->id, 'kind' => $kind, 'value' => $value, 'is_primary' => true,
            'sms_opt_in' => $sms, 'whatsapp_opt_in' => $wa, 'email_opt_in' => $email, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function goTo(string $date): void
    {
        CarbonImmutable::setTestNow($date.' 10:00:00');
        \Illuminate\Support\Carbon::setTestNow($date.' 10:00:00');
    }

    private function desk(callable $fn, ?Branch $branch = null): mixed
    {
        return app(CurrentTenant::class)->runAs($this->company->id, $branch?->id, $fn);
    }

    /** @return array<string, mixed> Inertia props of /collections */
    private function props(\App\Models\User $u, string $query = ''): array
    {
        $res = $this->actingAs($u)->get('/collections'.$query);
        $res->assertOk();

        return json_decode(json_encode($res->viewData('page')['props']), true);
    }

    public function test_permissions_by_role(): void
    {
        $recept = $this->cashier('receptionist');
        $acct = $this->cashier('accountant');
        $teacher = $this->cashier('teacher');
        $viewer = $this->cashier('viewer');

        foreach ([$recept, $acct, $viewer] as $u) {
            $this->actingAs($u)->get('/collections')->assertOk();
            $this->actingAs($u)->get('/collections/upcoming')->assertOk();
        }
        $this->actingAs($teacher)->get('/collections')->assertForbidden();
        $this->actingAs($teacher)->get('/collections/upcoming')->assertForbidden();
        $this->actingAs($teacher)->get('/collections/sheet.pdf')->assertForbidden();
        $this->actingAs($viewer)->post('/collections/remind', ['student_ids' => [(string) Str::uuid()], 'channel' => 'sms'])->assertForbidden();
        $this->actingAs($viewer)->post('/collections/promises', ['student_id' => (string) Str::uuid(), 'promised_date' => '2027-03-03'])->assertForbidden();
        $this->assertTrue($recept->can('collections.remind') && $recept->can('collections.promise') && $acct->can('collections.promise'));
        $this->assertFalse($viewer->can('collections.remind'));
    }

    public function test_branch_and_company_isolation(): void
    {
        $a = $this->student($this->branchA, 'Aina');
        $b = $this->student($this->branchB, 'Bilal');
        $this->invoice($this->branchA, $a, '2027-02-20', 1000);
        $this->invoice($this->branchB, $b, '2027-02-20', 2500);

        $this->assertSame('1000.00', $this->desk(fn () => DeskQuery::make()->totals()['remaining'], $this->branchA));
        $this->assertSame('2500.00', $this->desk(fn () => DeskQuery::make()->totals()['remaining'], $this->branchB));
        $this->assertSame('3500.00', $this->desk(fn () => DeskQuery::make()->totals()['remaining'], null), 'head office all branches');

        // another institute sees nothing of ours
        ['company' => $other, 'branch' => $ob] = $this->institute('Other Inst');
        $this->assertSame('0.00', app(CurrentTenant::class)->runAs($other->id, $ob->id, fn () => DeskQuery::make()->totals()['remaining']));

        $recept = $this->cashier('receptionist', $this->branchA);
        $props = $this->props($recept);
        $this->assertSame(1, $props['rows']['meta']['total']);
        $this->assertSame('Aina Khan', $props['rows']['data'][0]['name']);

        // direct access to a branch-B student: promise = 404, reminder never counts it
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $b->id, 'promised_date' => '2027-03-05'])->assertNotFound();
        $this->assertSame(0, DB::table('fee_promises')->count());
        $this->actingAs($recept)->post('/collections/remind', ['student_ids' => [$b->id], 'channel' => 'sms'])->assertRedirect();
        $this->assertSame(0, DB::table('message_outbox')->count());
    }

    public function test_group_totals_add_up_and_filter_the_rows(): void
    {
        $e1 = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student($this->branchA, 'One'), $this->input(), $this->owner));
        $e2 = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student($this->branchA, 'Two'), $this->input(['slot_id' => $this->slots[1]->id]), $this->owner));
        $t1 = $this->staff($this->company, ['teacher'], [$this->branchA]);
        $t2 = $this->staff($this->company, ['teacher'], [$this->branchA]);
        DB::table('enrollment_items')->where('enrollment_id', $e1->id)->update(['teacher_id' => $t1->id]);
        DB::table('enrollment_items')->where('enrollment_id', $e2->id)->update(['teacher_id' => $t2->id]);
        $this->goTo('2027-03-12'); // admission fees (due 6 March) and the first tuition are overdue now
        $recept = $this->cashier('receptionist');

        $props = $this->props($recept, '?group=teacher');
        $sum = array_sum(array_map(fn ($g) => (float) $g['amount'], $props['groups']));
        $this->assertEqualsWithDelta((float) $props['totals']['remaining'], $sum, 0.001, 'groups add up to the remaining total');
        $this->assertGreaterThan(0, $sum);
        $this->assertCount(2, $props['groups']);
        $this->assertEqualsWithDelta((float) $props['totals']['due_today'] + (float) $props['totals']['overdue'], (float) $props['totals']['remaining'], 0.001);

        $focus = $props['groups'][0];
        $filtered = $this->props($recept, '?group=teacher&key='.$focus['key']);
        $this->assertSame($focus['students'], $filtered['rows']['meta']['total']);
        $this->assertEqualsWithDelta((float) $focus['amount'], array_sum(array_map(fn ($r) => (float) $r['amount'], $filtered['rows']['data'])), 0.001);

        foreach (['room', 'slot', 'program'] as $g) {
            $p = $this->props($recept, '?group='.$g);
            $this->assertEqualsWithDelta((float) $p['totals']['remaining'], array_sum(array_map(fn ($x) => (float) $x['amount'], $p['groups'])), 0.001, "group $g");
        }
        $this->assertSame(2, count($this->props($recept, '?group=slot')['groups']));
    }

    public function test_today_and_overdue_views_and_money_figures(): void
    {
        $s = $this->student($this->branchA, 'Due');
        $this->invoice($this->branchA, $s, '2027-03-01', 700);      // due today
        $this->invoice($this->branchA, $s, '2027-02-20', 300);      // overdue 9 days
        $this->invoice($this->branchA, $s, '2027-03-05', 900);      // later: not on today's desk
        $this->invoice($this->branchA, $s, '2027-03-04', 100, 'scheduled');
        $recept = $this->cashier('receptionist');

        $p = $this->props($recept);
        $this->assertSame('1000.00', $p['totals']['remaining']);
        $this->assertSame('700.00', $p['totals']['due_today']);
        $this->assertSame('300.00', $p['totals']['overdue']);
        $row = $p['rows']['data'][0];
        $this->assertSame(2, $row['invoices']);
        $this->assertSame(9, $row['days_overdue']);
        $this->assertSame('/payments/collect?student='.$s->id, $row['collect_url']);
        $this->assertSame('1', (string) $this->props($recept, '?view=today')['rows']['meta']['total']);
        $this->assertSame('700.00', $this->props($recept, '?view=today')['rows']['data'][0]['amount']);
        $this->assertSame('300.00', $this->props($recept, '?view=overdue')['rows']['data'][0]['amount']);

        // collected today shows in the totals bar
        DB::table('payments')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'branch_id' => $this->branchA->id, 'number' => 'R-1', 'student_id' => $s->id,
            'received_on' => '2027-03-01', 'method' => 'cash', 'amount' => 450, 'received_by' => $recept->id, 'status' => 'posted', 'created_at' => now(), 'updated_at' => now()]);
        $p = $this->props($recept);
        $this->assertSame('450.00', $p['totals']['collected']['amount']);
        $this->assertSame('450.00', $p['totals']['collected']['mine']);

        // upcoming includes the not-yet-issued invoice and the later one
        $up = $this->desk(fn () => DeskQuery::make()->perDay('2027-03-02', '2027-03-08'), $this->branchA);
        $byDate = array_column($up, null, 'date');
        $this->assertSame('100.00', $byDate['2027-03-04']['amount']);
        $this->assertSame('100.00', $byDate['2027-03-04']['scheduled']);
        $this->assertSame('900.00', $byDate['2027-03-05']['amount']);
        $this->actingAs($recept)->get('/collections/upcoming?days=7&by=teacher')->assertOk();
    }

    public function test_reminders_need_consent_and_are_sent_once_a_day(): void
    {
        $with = $this->student($this->branchA, 'Consent');
        $without = $this->student($this->branchA, 'Silent');
        $this->invoice($this->branchA, $with, '2027-02-20', 1500);
        $this->invoice($this->branchA, $without, '2027-02-20', 1500);
        $this->contact($with, 'mobile', '+923001112233', false, true, false);
        $this->contact($without, 'mobile', '+923004445566', false, false, false);
        $recept = $this->cashier('receptionist');

        $res = $this->actingAs($recept)->post('/collections/remind', ['student_ids' => [$with->id, $without->id], 'channel' => 'whatsapp']);
        $res->assertRedirect();
        $this->assertSame(1, DB::table('message_outbox')->where('status', 'queued')->where('channel', 'whatsapp')->where('related_id', $with->id)->count());
        $this->assertSame(1, DB::table('message_outbox')->where('status', 'skipped')->where('related_id', $without->id)->count(), 'no consent: logged as skipped, never queued');
        $this->assertSame($recept->id, (int) DB::table('message_outbox')->where('related_id', $with->id)->value('created_by'));
        $res->assertSessionHas('success', fn ($m) => str_contains($m, '1 reminder(s) queued') && str_contains($m, 'without consent'));

        // second tap the same day: nothing new
        $again = $this->actingAs($recept)->post('/collections/remind', ['student_ids' => [$with->id], 'channel' => 'whatsapp']);
        $again->assertRedirect()->assertSessionHas('warning', fn ($m) => str_contains($m, 'already reminded today'));
        $this->assertSame(1, DB::table('message_outbox')->where('related_id', $with->id)->count());

        // the channel the student did not consent to is refused too (SMS) and the desk shows the last reminder
        $this->actingAs($recept)->post('/collections/remind', ['student_ids' => [$with->id], 'channel' => 'sms'])->assertRedirect();
        $this->assertSame(0, DB::table('message_outbox')->where('related_id', $with->id)->where('channel', 'sms')->where('status', 'queued')->count());
        $rows = collect($this->props($recept)['rows']['data'])->keyBy('student_id');
        $this->assertSame('whatsapp', $rows[$with->id]['last_reminder']['channel']);
        $this->assertNull($rows[$without->id]['last_reminder'], 'skipped rows are not "sent"');
        $this->assertTrue($rows[$with->id]['consent']['whatsapp']);
        $this->assertStringStartsWith('https://wa.me/923001112233', $rows[$with->id]['wa_link']);
        $this->assertSame('tel:+923001112233', $rows[$with->id]['tel']);

        $this->actingAs($recept)->post('/collections/remind', ['student_ids' => [], 'channel' => 'whatsapp'])->assertSessionHasErrors('student_ids');
        $this->actingAs($recept)->post('/collections/remind', ['student_ids' => [$with->id], 'channel' => 'telegram'])->assertSessionHasErrors('channel');
    }

    public function test_promise_to_pay_hides_then_returns_flagged(): void
    {
        $s = $this->student($this->branchA, 'Promise');
        $invoice = $this->invoice($this->branchA, $s, '2027-02-20', 2000);
        $other = $this->student($this->branchA, 'Plain');
        $this->invoice($this->branchA, $other, '2027-02-20', 500);
        $recept = $this->cashier('receptionist');

        $this->assertSame(2, $this->props($recept)['rows']['meta']['total']);
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $s->id, 'promised_date' => '2027-03-04', 'note' => 'salary on the 3rd'])->assertRedirect();
        $this->assertSame(1, FeePromise::allBranches()->where('student_id', $s->id)->where('status', 'open')->count());

        $p = $this->props($recept);
        $this->assertSame(1, $p['rows']['meta']['total'], 'promised student is hidden until the date');
        $this->assertSame('500.00', $p['totals']['remaining']);
        $this->assertSame('2000.00', $p['totals']['promised_amount']);
        $promised = $this->props($recept, '?scope=promised');
        $this->assertSame('Promise Khan', $promised['rows']['data'][0]['name']);
        $this->assertSame('2027-03-04', $promised['rows']['data'][0]['promised_date']);

        // a new promise replaces the old one
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $s->id, 'promised_date' => '2027-03-06'])->assertRedirect();
        $this->assertSame(1, FeePromise::allBranches()->where('student_id', $s->id)->where('status', 'open')->count());
        $this->assertSame(1, FeePromise::allBranches()->where('student_id', $s->id)->where('status', 'cancelled')->count());

        // on the promised date it is back on the list (not flagged yet), after it, flagged "broken"
        $this->goTo('2027-03-06');
        $p = $this->props($recept);
        $this->assertSame(2, $p['rows']['meta']['total']);
        $this->goTo('2027-03-07');
        $row = collect($this->props($recept)['rows']['data'])->firstWhere('student_id', $s->id);
        $this->assertTrue($row['promise_broken']);

        // paying clears it; cancelling the promise is possible too
        $this->goTo('2027-03-01');
        $id = FeePromise::allBranches()->where('student_id', $s->id)->where('status', 'open')->value('id');
        $this->actingAs($recept)->delete('/collections/promises/'.$id)->assertRedirect();
        $this->assertSame(2, $this->props($recept)['rows']['meta']['total']);

        // validation: past dates, > 90 days, wrong invoice
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $s->id, 'promised_date' => '2027-02-28'])->assertSessionHasErrors('promised_date');
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $s->id, 'promised_date' => '2027-08-01'])->assertSessionHasErrors('promised_date');
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $other->id, 'invoice_id' => $invoice, 'promised_date' => '2027-03-05'])->assertNotFound();

        // an invoice-level promise only hides that invoice
        $this->actingAs($recept)->post('/collections/promises', ['student_id' => $s->id, 'invoice_id' => $invoice, 'promised_date' => '2027-03-05'])->assertRedirect();
        $this->assertSame(1, $this->props($recept)['rows']['meta']['total'], 'only the promised invoice is hidden');
    }

    public function test_new_admissions_with_unpaid_first_invoice(): void
    {
        $new = $this->student($this->branchA, 'Fresh');   // admitted 2027-03-01
        $this->invoice($this->branchA, $new, '2027-03-06', 800);
        $paid = $this->student($this->branchA, 'Paid');
        $inv = $this->invoice($this->branchA, $paid, '2027-03-06', 800);
        DB::table('invoices')->where('id', $inv)->update(['status' => 'paid', 'paid_amount' => 800]);
        $recept = $this->cashier('receptionist');

        $a = $this->props($recept)['admissions'];
        $this->assertSame(1, $a['count']);
        $this->assertSame('Fresh Khan', $a['rows'][0]['name']);
        $this->assertSame('800.00', $a['rows'][0]['amount']);
    }

    public function test_classes_today_show_students_and_free_seats(): void
    {
        $e = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student($this->branchA, 'Cls'), $this->input(), $this->owner));
        $this->assertNotNull($e);
        $rows = $this->desk(fn () => DeskQuery::make()->classesToday(), $this->branchA);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['students']);
        $this->assertSame(1, $rows[0]['starting']);
        $this->assertSame(1, $rows[0]['free'], 'capacity 2 minus 1 student');
        $this->assertSame([], $this->desk(fn () => DeskQuery::make()->classesToday(), $this->branchB));
    }

    public function test_main_list_has_a_fixed_number_of_queries(): void
    {
        $recept = $this->cashier('receptionist');
        $make = function (int $n) {
            for ($i = 0; $i < $n; $i++) {
                $s = $this->student($this->branchA, 'N'.$i);
                $this->invoice($this->branchA, $s, '2027-02-1'.($i % 9), 1000 + $i);
                $this->contact($s, 'mobile', '+92300'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT), false, true);
            }
        };
        $count = function () use ($recept) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($recept)->get('/collections?per_page=100')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $make(3);
        $count(); // warm-up: permission and settings caches
        $few = $count();
        $make(25);
        $many = $count();
        $this->assertSame($few, $many, 'no N+1: the number of queries does not depend on the number of students');
        $this->assertLessThan(40, $many);
    }

    public function test_collection_sheet_pdf(): void
    {
        $s = $this->student($this->branchA, 'Sheet');
        $this->invoice($this->branchA, $s, '2027-02-20', 1200);
        $recept = $this->cashier('receptionist');

        foreach (['', '?by=room&bw=1', '?by=teacher&date=2027-03-04'] as $q) {
            $res = $this->actingAs($recept)->get('/collections/sheet.pdf'.$q);
            $res->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }
    }
}
