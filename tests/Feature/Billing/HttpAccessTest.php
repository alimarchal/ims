<?php

namespace Tests\Feature\Billing;

use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Student\Student;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

class HttpAccessTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
    }

    /** @return array{Student, Enrollment, Invoice, Payment} */
    private function billed(): array
    {
        $s = $this->student();

        return $this->as($this->branchA, function () use ($s) {
            $e = app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner);
            $p = app(PaymentService::class)->collect($s, ['amount' => '700', 'method' => 'cash', 'mode' => 'auto'], $this->owner);
            $inv = Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->where('balance', '>', 0)->orderBy('due_date')->firstOrFail();

            return [$s, $e, $inv, $p];
        });
    }

    public function test_receptionist_enrols_and_collects_through_the_wizard_but_cannot_void(): void
    {
        $recept = $this->cashier('receptionist');
        $s = $this->student();

        $this->actingAs($recept)->get('/enrollments/create?student='.$s->id)->assertOk();
        $this->actingAs($recept)->postJson('/enrollments/preview', $this->input())->assertOk()->assertJsonPath('plan.invoices.0.key', 'opening');

        $res = $this->actingAs($recept)->postJson('/enrollments', $this->input(['student_id' => $s->id, 'payment' => ['amount' => 1500, 'method' => 'cash', 'scope' => 'all']]))
            ->assertCreated()->assertJsonStructure(['enrollment_id', 'payment_id', 'redirect']);
        $payment = $this->as($this->branchA, fn () => Payment::query()->findOrFail($res->json('payment_id')));
        $this->assertSame('1500.00', (string) $payment->amount);
        $this->assertSame($recept->id, $payment->received_by);

        $this->actingAs($recept)->get('/payments/'.$payment->id.'/pdf?format=80mm')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($recept)->postJson('/payments/'.$payment->id.'/void', ['reason' => 'mistake'])->assertForbidden();
        $this->actingAs($recept)->postJson('/payments/'.$payment->id.'/refund', ['amount' => 1, 'method' => 'cash', 'reason' => 'x'])->assertForbidden();
        $inv = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->firstOrFail());
        $this->actingAs($recept)->postJson('/invoices/'.$inv->id.'/void', ['reason' => 'mistake'])->assertForbidden();
        $this->actingAs($recept)->postJson('/cashbook/close', ['date' => '2027-03-01', 'counted_cash' => 0])->assertForbidden();
    }

    public function test_accountant_voids_and_refunds_with_a_reason(): void
    {
        [$s, , , $p] = $this->billed();
        $acct = $this->cashier('accountant');

        $this->actingAs($acct)->get('/payments/collect')->assertForbidden();
        $this->actingAs($acct)->postJson('/payments/'.$p->id.'/void', [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($acct)->postJson('/payments/'.$p->id.'/void', ['reason' => 'wrong student'])->assertRedirect();
        $this->assertSame('void', $this->as($this->branchA, fn () => $p->fresh()->status->value));
        $this->assertEquals(0, (float) DB::table('invoices')->where('student_id', $s->id)->sum('paid_amount'), 'the void released the money from the invoices');
    }

    public function test_rule_violations_come_back_as_422_with_a_reason(): void
    {
        [$s, , $inv] = $this->billed();
        $mgr = $this->cashier('branch_manager');
        $this->actingAs($mgr)->postJson('/payments', ['student_id' => $s->id, 'amount' => 99999, 'method' => 'cash', 'mode' => 'manual',
            'allocations' => [['invoice_id' => $inv->id, 'amount' => 99999]]])
            ->assertStatus(422)->assertJsonPath('reason', 'invoice_overpaid');
    }

    public function test_other_branch_and_other_company_get_404(): void
    {
        [$s, $e, $inv, $p] = $this->billed();
        $otherBranch = $this->cashier('branch_manager', $this->branchB);
        foreach (['/invoices/'.$inv->id, '/payments/'.$p->id, '/enrollments/'.$e->id, '/billing/students/'.$s->id.'/statement', '/payments/dues/'.$s->id, '/invoices/'.$inv->id.'/pdf'] as $url) {
            $this->actingAs($otherBranch)->get($url)->assertNotFound();
        }
        $this->actingAs($otherBranch)->postJson('/payments', ['student_id' => $s->id, 'amount' => 10, 'method' => 'cash', 'mode' => 'auto'])->assertNotFound();

        ['company' => $c2, 'branch' => $b2] = $this->institute('Other Institute');
        $stranger = $this->staff($c2, ['head_office_admin'], [$b2]);
        $this->actingAs($stranger)->get('/invoices/'.$inv->id)->assertNotFound();
        $this->actingAs($stranger)->postJson('/payments/'.$p->id.'/void', ['reason' => 'abc'])->assertNotFound();

        // the index lists only the own branch
        $page = $this->actingAs($otherBranch)->get('/invoices')->assertOk()->viewData('page');
        $this->assertSame([], $page['props']['invoices']['data']);
    }

    public function test_teacher_sees_schedules_only(): void
    {
        [$s, $e, $inv, $p] = $this->billed();
        $teacher = $this->cashier('teacher');
        $this->actingAs($teacher)->get('/enrollments')->assertOk();
        foreach (['/invoices', '/invoices/'.$inv->id, '/payments', '/payments/collect', '/cashbook', '/billing/defaulters', '/enrollments/create'] as $url) {
            $this->actingAs($teacher)->get($url)->assertForbidden();
        }
        // not their student's enrolment
        $this->actingAs($teacher)->get('/enrollments/'.$e->id)->assertForbidden();
    }

    public function test_invoice_list_runs_a_constant_number_of_queries(): void
    {
        $mgr = $this->cashier('branch_manager');
        $this->billed();
        $count = function () use ($mgr) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($mgr)->get('/invoices')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $count();   // warm the permission / settings caches
        $few = $count();
        foreach (['Two', 'Three', 'Four'] as $name) {
            $s = $this->student(null, $name);
            $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['room_id' => null, 'slot_id' => null]), $this->owner));
        }
        $count();
        $this->assertSame($few, $count(), 'no N+1 on the invoice list');
    }
}
