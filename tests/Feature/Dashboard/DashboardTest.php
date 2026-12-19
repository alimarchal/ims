<?php

namespace Tests\Feature\Dashboard;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

class DashboardTest extends DashboardTestCase
{
    public function test_each_role_gets_its_own_dashboard(): void
    {
        $this->demo();
        $owner = $this->user(['owner'], [$this->main, $this->second]);
        $manager = $this->user(['branch_manager'], [$this->main]);
        $accountant = $this->user(['accountant'], [$this->main]);
        $reception = $this->user(['receptionist'], [$this->main]);
        $teacher = $this->user(['teacher'], [$this->main]);

        $this->allBranches($owner)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Dashboard/Index')
            ->where('dashboard.kind', 'owner')->has('dashboard.branches', 2)->has('dashboard.students.status')->has('dashboard.occupancy.rooms')->where('ai', false));

        $this->actingAs($manager)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->where('dashboard.kind', 'manager')->missing('dashboard.branches')->has('dashboard.top_programs'));

        $this->actingAs($accountant)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->where('dashboard.kind', 'accountant')
            ->has('dashboard.kpis.receivable')->has('dashboard.month_by_method')->has('dashboard.defaulters')->missing('dashboard.students'));

        $this->actingAs($reception)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->where('dashboard.kind', 'reception')
            ->has('dashboard.kpis.admissions_today')->has('dashboard.dues')->has('dashboard.starting_today')->missing('dashboard.fees'));

        $this->actingAs($teacher)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->where('dashboard.kind', 'teacher')
            ->has('dashboard.classes')->has('dashboard.kpis.classes_today')->missing('dashboard.kpis.receivable'));
    }

    public function test_dashboard_stays_within_the_query_budget(): void
    {
        $this->demo();
        $owner = $this->user(['owner'], [$this->main, $this->second]);
        $this->allBranches($owner)->get('/dashboard')->assertOk(); // warm per-request memos

        Cache::flush();
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $this->allBranches($owner->fresh())->get('/dashboard')->assertOk();

        $this->assertLessThanOrEqual(25, $count, "dashboard ran {$count} queries");

        $count = 0;
        $this->allBranches($owner->fresh())->get('/dashboard')->assertOk();
        $this->assertLessThanOrEqual(12, $count, 'a cached dashboard only pays for the framework overhead');
    }

    public function test_numbers_are_right_and_a_branch_user_never_sees_another_branch(): void
    {
        $this->demo();
        $owner = $this->user(['owner'], [$this->main, $this->second]);
        $manager = $this->user(['branch_manager'], [$this->second]);

        $all = $this->allBranches($owner)->get('/dashboard')->viewData('page')['props']['dashboard'];
        $mine = $this->actingAs($manager)->get('/dashboard')->viewData('page')['props']['dashboard'];

        $this->assertEqualsWithDelta((float) $this->paymentsThisMonth(null), (float) $all['kpis']['collected_month'], 0.01);
        $this->assertEqualsWithDelta((float) $this->paymentsThisMonth($this->second->id), (float) $mine['kpis']['collected_month'], 0.01);
        $this->assertSame(
            DB::table('students')->where('company_id', $this->company->id)->where('branch_id', $this->second->id)->count(),
            array_sum($mine['students']['status']),
        );
        $this->assertCount(1, $mine['students']['branch']);
        $this->assertSame($this->second->id, $mine['students']['branch'][0]['id']);
        $this->assertLessThan(array_sum($all['students']['status']), array_sum($mine['students']['status']));

        // every room of the heat map belongs to the manager's branch
        foreach ($mine['occupancy']['rooms'] as $room) {
            $this->assertSame($this->second->code, $room['branch']);
        }
        // not even by forging the branch in the session or the URL
        $this->actingAs($manager)->withSession(['current_branch_id' => $this->main->id])->get('/dashboard?branch='.$this->main->id)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('dashboard.branch_id', $this->second->id));
    }

    public function test_dashboard_requires_the_permission(): void
    {
        $this->demo(5);
        $nobody = $this->user([], [$this->main]);
        $this->actingAs($nobody)->get('/dashboard')->assertForbidden();
        $this->actingAs($nobody)->get('/reports')->assertForbidden();
        $this->actingAs($nobody)->get('/search?q=ali')->assertForbidden();
    }

    public function test_empty_database_is_safe_for_every_role(): void
    {
        $i = $this->institute('Empty Institute');
        $company = $i['company'];

        foreach ([['owner'], ['branch_manager'], ['accountant'], ['receptionist'], ['teacher']] as $roles) {
            $user = $this->staff($company, $roles, [$i['branch']]);
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Dashboard/Index')->has('dashboard.kpis'));
        }

        $owner = $this->staff($company, ['owner'], [$i['branch']]);
        $this->actingAs($owner)->getJson('/search?q=anything')->assertOk()->assertExactJson(['q' => 'anything', 'groups' => []]);
        $this->actingAs($owner)->get('/reports')->assertOk();
        $this->actingAs($owner)->get('/reports/fee-collection')->assertOk()->assertInertia(fn (Assert $p) => $p->where('meta.total', 0)->where('totals.amount', '0.00'));
    }

    public function test_ai_card_only_appears_when_a_provider_exists_and_is_enabled(): void
    {
        $this->demo(5);
        $owner = $this->user(['owner'], [$this->main, $this->second]);

        config(['modules.dashboard.ai_provider' => AiStub::class]);
        AiStub::$enabled = false;
        $this->actingAs($owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('ai', false));

        AiStub::$enabled = true;
        $this->actingAs($owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('ai', true));
        $this->actingAs($owner)->getJson('/dashboard/insights')->assertOk()->assertJsonPath('lines.0', 'Admissions are up.');

        $reception = $this->user(['receptionist'], [$this->main]);
        $this->actingAs($reception)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('ai', false));
        $this->actingAs($reception)->getJson('/dashboard/insights')->assertOk()->assertJsonPath('lines', []);
    }

    public function test_demo_command_is_registered_and_refuses_production(): void
    {
        $this->assertArrayHasKey('ims:demo', \Illuminate\Support\Facades\Artisan::all());
        $this->app['env'] = 'production';
        $this->artisan('ims:demo')->expectsOutputToContain('Refusing to wipe a production database')->assertExitCode(1);
    }
}

class AiStub
{
    public static bool $enabled = true;

    public function enabled(): bool
    {
        return self::$enabled;
    }

    /** @return list<string> */
    public function insights(array $summary, string $locale): array
    {
        return ['Admissions are up.'];
    }
}
