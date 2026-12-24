<?php

use App\Models\Student\Student;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Messaging\ReminderScheduler;
use App\Services\Messaging\RuleDefaults;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(ReminderTestHelpers::class);

/*
 | Fee reminders: Ali and Bilal study TST (two courses, sequential). The default rules include "3 days before the fee is due" by
 | WhatsApp + e-mail. Both agreed to WhatsApp. We run the scheduler 3 days before the second course's invoice is due.
 */
beforeEach(function () {
    DefaultRoles::sync();
    RuleDefaults::ensure($this->company->id);
    $this->ali = $this->student(first: 'Ali');
    $this->bilal = $this->student(first: 'Bilal');
    foreach ([$this->ali, $this->bilal] as $s) {
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));
        DB::table('contact_points')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $s->id, 'kind' => 'mobile',
            'value' => '+92300123456'.($s->is($this->ali) ? '1' : '2'), 'is_primary' => true, 'sms_opt_in' => true, 'whatsapp_opt_in' => true, 'email_opt_in' => false,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->due = CarbonImmutable::parse(DB::table('invoices')->where('student_id', $this->ali->id)->where('due_date', '>', '2027-03-01')->min('due_date'));
});

test('the plan lists who gets a reminder when, and the scheduler sends exactly that, once', function () {
    $planned = collect($this->actingAs($this->cashier())->get('/reporting/reminders?tab=plan&days=14')->assertOk()->viewData('page')['props']['planned'])
        ->where('event', 'fee_due')->where('due_date', $this->due->toDateString())->where('offset_days', -3);
    expect($planned->pluck('student')->sort()->values()->all())->toBe(['Ali Khan', 'Bilal Khan'])
        ->and($planned->first()['send_on'])->toBe($this->due->subDays(3)->toDateString())
        ->and($planned->first()['reachable'])->toBe(['whatsapp']);            // no e-mail consent

    expect($this->runReminders())->toBe(2);
    expect($this->runReminders())->toBe(2);                                    // idempotent (dedupe key)

    $sent = $this->actingAs($this->cashier())->get('/reporting/reminders?tab=sent')->viewData('page')['props']['sent'];
    expect(collect($sent)->where('status', 'queued')->where('template_key', 'fee_due_soon')->pluck('student')->sort()->values()->all())->toBe(['Ali Khan', 'Bilal Khan']);
});

test('a programme with its own rules gets only those; switching them off stops its reminders', function () {
    $this->actingAs($this->owner)->post('/reporting/reminders/rules', ['event' => 'fee_due', 'offset_days' => -5, 'template_key' => 'fee_due_soon', 'send_time' => '09:00',
        'branch_id' => null, 'program_id' => $this->program->id, 'channels' => ['sms'], 'is_active' => false])->assertSessionHasNoErrors();
    $rule = DB::table('reminder_rules')->where('company_id', $this->company->id)->where('program_id', $this->program->id)->first();
    expect($rule)->not->toBeNull();

    expect($this->runReminders())->toBe(0);                                    // general -3 rule no longer applies to TST, own rule is off

    $this->actingAs($this->owner)->put("/reporting/reminders/rules/{$rule->id}", ['event' => 'fee_due', 'offset_days' => -5, 'template_key' => 'fee_due_soon', 'send_time' => '09:00',
        'branch_id' => null, 'program_id' => $this->program->id, 'channels' => ['sms'], 'is_active' => true])->assertSessionHasNoErrors();
    expect($this->runReminders(5))->toBe(2)
        ->and(DB::table('message_outbox')->where('company_id', $this->company->id)->where('template_key', 'fee_due_soon')->pluck('channel')->unique()->values()->all())->toBe(['sms']);

    // the messaging rules page still edits it without dropping the programme
    $this->actingAs($this->owner)->put("/messages/rules/{$rule->id}", ['event' => 'fee_due', 'offset_days' => -5, 'template_key' => 'fee_due_soon', 'send_time' => '09:00',
        'branch_id' => null, 'channels' => ['sms'], 'is_active' => true])->assertSessionHasNoErrors();
    expect(DB::table('reminder_rules')->where('id', $rule->id)->value('program_id'))->toBe($this->program->id);
});

test('a muted student gets nothing and a channel limit narrows the channels', function () {
    $this->actingAs($this->owner)->put("/reporting/reminders/students/{$this->ali->id}", ['muted' => true, 'muted_until' => null, 'note' => 'Paid in advance'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->put("/reporting/reminders/students/{$this->bilal->id}", ['muted' => false, 'channels' => ['sms']])->assertSessionHasNoErrors();

    $planned = collect($this->actingAs($this->owner)->get('/reporting/reminders?tab=plan')->viewData('page')['props']['planned'])->where('event', 'fee_due');
    expect($planned->pluck('student')->unique()->values()->all())->toBe([]);   // Bilal: rule channels whatsapp+email, limit sms -> nothing

    expect($this->runReminders())->toBe(0);

    $students = $this->actingAs($this->owner)->get('/reporting/reminders?tab=students')->viewData('page')['props']['students'];
    expect(collect($students)->pluck('student')->sort()->values()->all())->toBe(['Ali Khan', 'Bilal Khan']);

    // muted until a past-the-run date only
    $this->actingAs($this->owner)->put("/reporting/reminders/students/{$this->ali->id}", ['muted' => true, 'muted_until' => '2027-03-01'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->put("/reporting/reminders/students/{$this->bilal->id}", ['muted' => false, 'channels' => null])->assertSessionHasNoErrors();
    expect(DB::table('student_reminder_settings')->where('student_id', $this->bilal->id)->exists())->toBeFalse()
        ->and($this->runReminders())->toBe(2);                                // run day is after 2027-03-01: Ali is back
});

test('the reminder sections can be filtered', function () {
    $rows = fn (string $tab, string $qs, string $prop) => $this->actingAs($this->owner)->get("/reporting/reminders?tab=$tab&days=30$qs")->assertOk()->viewData('page')['props'][$prop];

    $all = $rows('plan', '', 'planned');
    expect(array_unique(array_column($rows('plan', '&filter[event]=fee_due', 'planned'), 'event')))->each->toBe('fee_due');
    expect($rows('plan', '&filter[q]=nobody-by-this-name', 'planned'))->toBe([]);
    expect(count($rows('plan', '&filter[branch]='.$this->branchA->id, 'planned')))->toBeLessThanOrEqual(count($all));
    expect(array_values(array_unique(array_column($rows('rules', '&filter[event]=class_start', 'rules'), 'event'))))->toBe(['class_start']);
    $rows('sent', '&filter[status]=failed&filter[channel]=sms,whatsapp&filter[q]=ali', 'sent');
    $rows('students', '&filter[setting]=muted&filter[q]=ali', 'students');
});

test('permissions: teachers cannot see it, reception cannot change rules, other branches cannot change a student', function () {
    $this->actingAs($this->staff($this->company, ['teacher'], [$this->branchA]))->get('/reporting/reminders')->assertForbidden();
    $this->actingAs($this->cashier('receptionist'))->get('/reporting/reminders')->assertOk();
    $this->actingAs($this->cashier('receptionist'))->post('/reporting/reminders/rules', ['event' => 'fee_due', 'offset_days' => -1, 'template_key' => 'fee_due_soon',
        'send_time' => '09:00', 'channels' => ['sms'], 'is_active' => true])->assertForbidden();
    $this->actingAs($this->cashier('receptionist'))->put("/reporting/reminders/students/{$this->ali->id}", ['muted' => true])->assertForbidden();
    $this->actingAs($this->staff($this->company, ['branch_manager'], [$this->branchB]))->put("/reporting/reminders/students/{$this->ali->id}", ['muted' => true])->assertNotFound();

    // a branch-B manager does not see branch-A reminders in the plan
    $planned = $this->actingAs($this->staff($this->company, ['branch_manager'], [$this->branchB]))->get('/reporting/reminders?tab=plan')->viewData('page')['props']['planned'];
    expect($planned)->toBe([]);
});

trait ReminderTestHelpers
{
    private Student $ali;

    private Student $bilal;

    private CarbonImmutable $due;

    /** Run the scheduler $before days before the second course's invoice; queued fee-due reminders in total. */
    private function runReminders(int $before = 3): int
    {
        app(ReminderScheduler::class)->forCompany($this->company->id, $this->due->subDays($before));

        return DB::table('message_outbox')->where('company_id', $this->company->id)->where('template_key', 'fee_due_soon')->where('status', 'queued')->count();
    }
}
