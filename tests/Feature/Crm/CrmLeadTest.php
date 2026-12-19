<?php

namespace Tests\Feature\Crm;

use App\Events\Students\StudentAdmitted;
use App\Services\Crm\Phone;
use Illuminate\Support\Facades\DB;

class CrmLeadTest extends CrmTestCase
{
    public function test_phone_normalisation(): void
    {
        $this->assertSame('+923001234567', Phone::normalize('0300-1234567'));
        $this->assertSame('+923001234567', Phone::normalize('+92 300 1234567'));
        $this->assertSame('+923001234567', Phone::normalize('3001234567'));
        $this->assertSame('+923001234567', Phone::normalize('3.001234567E9'));
        $this->assertNull(Phone::normalize('12345'));
        $this->assertNull(Phone::normalize(''));
    }

    public function test_quick_add_detects_duplicates_against_students_leads_and_contacts(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $u = $this->staff($c->id, $b->id, 'receptionist');
        $this->makeStudent($c, $b, 'Sana', [], 'active', '+923211111111');
        $this->lead($c, $b, 'Old Lead', '+923222222222');
        $this->contactRow($c, $b, 'Old Contact', '+923233333333');

        foreach (['0321-1111111' => 'student', '0322 2222222' => 'lead', '03233333333' => 'contact'] as $phone => $type) {
            $r = $this->actingAs($u)->postJson('/crm/leads/check', ['phone' => $phone])->assertOk();
            $this->assertContains($type, collect($r->json('matches'))->pluck('type')->all(), $phone);
        }
        $this->actingAs($u)->postJson('/crm/leads/check', ['phone' => '03009990000'])->assertOk()->assertJsonCount(0, 'matches');
    }

    public function test_create_lead_through_http_and_pipeline(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $u = $this->staff($c->id, $b->id, 'receptionist');

        $resp = $this->actingAs($u)->postJson("/crm/leads", ["name" => "Hina", "phone" => "0300 5550001", "source" => "phone"]); $id = $resp->assertSuccessful()->json("id");
        $this->assertNotNull($id);
        $lead = DB::table('leads')->where('id', $id)->first();
        $this->assertSame('+923005550001', $lead->phone);
        $this->assertSame($b->id, $lead->branch_id);
        $this->assertFalse((bool) $lead->consent_whatsapp);

        $this->actingAs($u)->postJson("/crm/leads/{$id}/status", ['status' => 'lost'])->assertStatus(422);
        $this->actingAs($u)->postJson("/crm/leads/{$id}/status", ['status' => 'lost', 'reason' => 'Too far'])->assertRedirect();
        $this->assertSame('lost', DB::table('leads')->where('id', $id)->value('status'));
        $this->assertGreaterThanOrEqual(2, DB::table('lead_activities')->where('lead_id', $id)->count());
    }

    public function test_convert_redirects_to_admission_with_prefill(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $u = $this->staff($c->id, $b->id, 'branch_manager');
        $id = $this->lead($c, $b, 'Zara Ahmed', '+923001230000');

        $r = $this->actingAs($u)->post("/crm/leads/{$id}/convert");
        $r->assertRedirect();
        $this->assertStringContainsString('/students/create', $r->headers->get('Location'));
        $this->assertStringContainsString('mobile=', $r->headers->get('Location'));
    }

    public function test_admitting_a_student_marks_matching_lead_admitted(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $leadId = $this->lead($c, $b, 'Amna', '+923217654321');
        $student = $this->makeStudent($c, $b, 'Amna', [], 'active', '+923217654321');

        event(new StudentAdmitted($student->id, $c->id, $b->id));

        $row = DB::table('leads')->where('id', $leadId)->first();
        $this->assertSame('admitted', $row->status);
        $this->assertSame($student->id, $row->student_id);
    }

    public function test_appointment_conflict_warning_and_lead_status_link(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $u = $this->staff($c->id, $b->id, 'receptionist');
        $leadId = $this->lead($c, $b);
        $day = now()->addDay()->format('Y-m-d');
        $payload = ['kind' => 'counselling', 'lead_id' => $leadId, 'starts_at' => $day.' 10:00', 'duration_minutes' => 60, 'staff_id' => $u->id];

        $first = $this->actingAs($u)->postJson('/crm/appointments', $payload)->assertSuccessful();
        $this->assertSame('appointment', DB::table('leads')->where('id', $leadId)->value('status'));

        $r = $this->actingAs($u)->postJson('/crm/appointments/conflicts', ['starts_at' => $day.' 10:30', 'duration_minutes' => 30, 'staff_id' => $u->id])->assertOk();
        $this->assertNotEmpty($r->json('conflicts'));
        $r = $this->actingAs($u)->postJson('/crm/appointments/conflicts', ['starts_at' => $day.' 11:00', 'duration_minutes' => 30, 'staff_id' => $u->id])->assertOk();
        $this->assertEmpty($r->json('conflicts'));
        $this->assertNotNull($first->json());
    }
}
