<?php

namespace Tests\Feature\Crm;

use Illuminate\Support\Facades\DB;

class CrmAccessTest extends CrmTestCase
{
    public function test_permission_matrix(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $recept = $this->staff($c->id, $b->id, 'receptionist');
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $acct = $this->staff($c->id, $b->id, 'accountant');

        foreach (['crm.view', 'crm.manage', 'appointments.view', 'appointments.manage'] as $p) {
            $this->assertTrue($recept->can($p), $p);
        }
        $this->assertFalse($recept->can('crm.campaigns') || $recept->can('crm.import'));
        foreach (['crm.view', 'crm.manage', 'crm.import', 'crm.campaigns', 'appointments.view', 'appointments.manage'] as $p) {
            $this->assertTrue($mgr->can($p), $p);
        }
        $this->assertFalse($acct->can('crm.view') || $acct->can('appointments.manage'));

        $this->actingAs($recept)->get('/crm/leads')->assertOk();
        $this->actingAs($recept)->get('/crm/appointments')->assertOk();
        $this->actingAs($recept)->get('/crm/today')->assertOk();
        $this->actingAs($recept)->get('/crm/contacts')->assertOk();
        foreach (['/crm/campaigns', '/crm/campaigns/create', '/crm/contacts/import', '/crm/contacts/export', '/crm/contacts/import/template.csv'] as $u) {
            $this->actingAs($recept)->get($u)->assertForbidden();
        }
        $this->actingAs($recept)->postJson('/crm/campaigns', [])->assertForbidden();
        foreach (['/crm/leads', '/crm/appointments', '/crm/contacts'] as $u) {
            $this->actingAs($acct)->get($u)->assertForbidden();
        }
        foreach (['/crm/campaigns', '/crm/contacts/import', '/crm/campaigns/create'] as $u) {
            $this->actingAs($mgr)->get($u)->assertOk();
        }
    }

    public function test_leads_are_isolated_by_branch_and_company(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $b2 = $this->branch($c, 'B2');
        ['company' => $oc, 'branch' => $ob] = $this->setupInstitute('Other Co');
        $recept = $this->staff($c->id, $b->id, 'receptionist');

        $mine = $this->lead($c, $b, 'Mine');
        $sibling = $this->lead($c, $b2, 'Sibling', '+923009998877');
        $foreign = $this->lead($oc, $ob, 'Foreign', '+923005554433');

        $this->actingAs($recept)->get("/crm/leads/{$mine}")->assertOk();
        $this->actingAs($recept)->get("/crm/leads/{$sibling}")->assertNotFound();
        $this->actingAs($recept)->get("/crm/leads/{$foreign}")->assertNotFound();
        $this->actingAs($recept)->postJson("/crm/leads/{$sibling}/status", ['status' => 'contacted'])->assertNotFound();
        $this->actingAs($recept)->deleteJson("/crm/leads/{$foreign}")->assertNotFound();
        $this->assertSame(0, DB::table('leads')->whereIn('id', [$sibling, $foreign])->where('status', '<>', 'new')->count());

        $names = collect($this->actingAs($recept)->get('/crm/leads')->assertOk()->viewData('page')['props']['leads']['data'] ?? [])->pluck('name')->all();
        $this->assertContains('Mine', $names);
        $this->assertNotContains('Sibling', $names);
        $this->assertNotContains('Foreign', $names);
    }

    public function test_contacts_are_isolated_and_list_uses_few_queries(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        ['company' => $oc, 'branch' => $ob] = $this->setupInstitute('Other Co');
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        for ($i = 0; $i < 30; $i++) {
            $this->contactRow($c, $b, 'C'.$i, '+92300'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT));
        }
        $foreign = $this->contactRow($oc, $ob, 'Foreign', '+923330000001');

        $this->actingAs($mgr)->putJson("/crm/contacts/{$foreign}", ['name' => 'X', 'phone' => '03330000001', 'source' => 'other'])->assertNotFound();

        DB::enableQueryLog();
        $r = $this->actingAs($mgr)->get('/crm/contacts')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(40, $n, "contacts list ran {$n} queries");
        $this->assertGreaterThanOrEqual(25, count($r->viewData('page')['props']['contacts']['data']));
    }

    public function test_leads_list_has_no_n_plus_one(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $u = $this->staff($c->id, $b->id, 'receptionist');
        $count = function () use ($u): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($u)->get('/crm/leads')->assertOk();
            $n = count(DB::getQueryLog());

            DB::disableQueryLog();

            return $n;
        };
        $count(); // warm the permission cache
        for ($i = 0; $i < 3; $i++) {
            $this->lead($c, $b, 'L'.$i, '+92300111000'.$i);
        }
        $few = $count();
        for ($i = 3; $i < 25; $i++) {
            $this->lead($c, $b, 'L'.$i, '+9230011100'.(10 + $i));
        }
        $this->assertSame($few, $count(), 'query count must not grow with rows');
    }
}
