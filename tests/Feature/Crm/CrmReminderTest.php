<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\AppointmentReminders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CrmReminderTest extends CrmTestCase
{
    private function appointment(string $companyId, string $branchId, string $leadId, int $staffId, int $minutesAhead): string
    {
        $id = (string) Str::uuid7();
        DB::table('appointments')->insert(['id' => $id, 'company_id' => $companyId, 'branch_id' => $branchId, 'kind' => 'visit', 'lead_id' => $leadId, 'contact_name' => 'Lead',
            'starts_at' => now()->addMinutes($minutesAhead), 'duration_minutes' => 30, 'status' => 'scheduled', 'staff_id' => $staffId, 'remind_before_minutes' => 60,
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_reminder_goes_only_with_consent_once_and_staff_is_notified(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $this->noDefaultRules($c);
        $staff = $this->staff($c->id, $b->id, 'receptionist');

        $consenting = (string) Str::uuid7();
        DB::table('leads')->insert(['id' => $consenting, 'company_id' => $c->id, 'branch_id' => $b->id, 'name' => 'Yes', 'phone' => '+923001230001', 'source' => 'walk_in', 'status' => 'appointment',
            'consent_whatsapp' => true, 'consent_sms' => true, 'consent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $silent = $this->lead($c, $b, 'No', '+923001230002', 'appointment');
        $a1 = $this->appointment($c->id, $b->id, $consenting, $staff->id, 40);
        $a2 = $this->appointment($c->id, $b->id, $silent, $staff->id, 40);
        $far = $this->appointment($c->id, $b->id, $consenting, $staff->id, 60 * 24 * 3);

        $r = app(AppointmentReminders::class)->run();
        $this->assertGreaterThanOrEqual(1, $r['contacts']);
        $this->assertSame(2, $r['staff']);

        $this->assertGreaterThan(0, DB::table('message_outbox')->where('to_address', '+923001230001')->where('status', '<>', 'skipped')->count());
        $this->assertSame(0, DB::table('message_outbox')->where('to_address', '+923001230002')->where('status', '<>', 'skipped')->count());
        $this->assertNotNull(DB::table('appointments')->where('id', $a1)->value('reminder_sent_at'));
        $this->assertNull(DB::table('appointments')->where('id', $far)->value('reminder_sent_at'));

        $again = app(AppointmentReminders::class)->run();
        $this->assertSame(['contacts' => 0, 'staff' => 0], $again);
        $this->assertNotNull(DB::table('appointments')->where('id', $a2)->value('staff_notified_at'));
    }
}
