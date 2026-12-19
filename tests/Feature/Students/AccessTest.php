<?php

namespace Tests\Feature\Students;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessTest extends StudentsTestCase
{
    public function test_role_permissions_on_direct_urls(): void
    {
        $id = $this->admit();
        $accountant = $this->staff(['accountant'], [$this->main]);
        $reception = $this->staff(['receptionist'], [$this->main]);
        $viewer = $this->staff(['viewer'], [$this->main]);

        $this->actingAs($accountant)->get("/students/{$id}")->assertOk();
        $this->actingAs($accountant)->get('/students/create')->assertForbidden();
        $this->actingAs($accountant)->get("/students/{$id}/edit")->assertForbidden();
        $this->actingAs($accountant)->postJson('/students', $this->payload(['cnic' => null]))->assertForbidden();
        $this->actingAs($viewer)->post("/students/{$id}/notes", ['body' => 'hello'])->assertForbidden();

        $this->actingAs($reception)->get('/students/export')->assertForbidden();
        $this->actingAs($reception)->delete("/students/{$id}", ['reason' => 'test'])->assertForbidden();
        $this->actingAs($reception)->get("/students/{$id}/transfer")->assertOk();
        $this->actingAs($reception)->get('/students')->assertOk();
    }

    public function test_other_branch_and_other_company_get_404(): void
    {
        $id = $this->admit();
        $gd = $this->staff(['receptionist'], [$this->other]);
        $this->actingAs($gd)->get("/students/{$id}")->assertNotFound();
        $this->actingAs($gd)->put("/students/{$id}", $this->payload())->assertNotFound();
        $this->actingAs($gd)->post("/students/{$id}/notes", ['body' => 'x x x'])->assertNotFound();

        $foreign = $this->institute('Foreign Institute');
        $boss = $this->staff(['head_office_admin'], [$foreign['branch']], $foreign['company']);
        $this->actingAs($boss)->get("/students/{$id}")->assertNotFound();
        $this->actingAs($boss)->get('/students/'.Str::uuid7())->assertNotFound();
    }

    public function test_teacher_sees_only_own_enrolled_students(): void
    {
        $mine = $this->admit();
        $notMine = $this->admit(['first_name' => 'Zara', 'cnic' => '82101-1111111-1', 'contacts' => [['kind' => 'mobile', 'value' => '03215555555']], 'guardians' => []]);
        $teacher = $this->staff(['teacher'], [$this->main]);

        DB::table('enrollments')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'branch_id' => $this->main->id, 'student_id' => $mine,
            'program_id' => DB::table('programs')->where('company_id', $this->company->id)->value('id'),
            'pace_plan_id' => DB::table('pace_plans')->where('company_id', $this->company->id)->value('id'),
            'teacher_id' => $teacher->id, 'enrolled_on' => now()->toDateString(), 'joining_date' => now()->toDateString(), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($teacher)->get("/students/{$mine}")->assertOk();
        $this->actingAs($teacher)->get("/students/{$notMine}")->assertNotFound();
        $page = $this->actingAs($teacher)->get('/students')->assertOk()->viewData('page');
        $ids = collect($page['props']['students']['data'])->pluck('uuid')->all();
        $this->assertSame([$mine], $ids);
    }

    public function test_list_filters_search_and_query_count_is_flat(): void
    {
        $reception = $this->staff(['receptionist'], [$this->main]);
        for ($i = 0; $i < 6; $i++) {
            $this->admit(['first_name' => 'Student'.$i, 'cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '0300765432'.$i]], 'guardians' => [], 'gender' => $i % 2 ? 'male' : 'female'], $reception);
        }

        $count = function (string $url) use ($reception): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($reception)->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $count('/students'); // warm the permission cache
        $this->assertSame($count('/students?page[size]=2'), $count('/students?page[size]=6'), 'no N+1 on the list');

        $page = $this->actingAs($reception)->get('/students?filter[gender]=male')->viewData('page');
        $this->assertCount(3, $page['props']['students']['data']);

        $page = $this->actingAs($reception)->get('/students?filter[q]=7654323')->viewData('page');
        $this->assertSame(['Student3'], collect($page['props']['students']['data'])->pluck('name')->map(fn ($n) => explode(' ', $n)[0])->all());

        $page = $this->actingAs($reception)->get('/students?filter[q]=studentt4')->viewData('page');
        $this->assertContains('Student4 Khan', collect($page['props']['students']['data'])->pluck('name')->all(), 'trigram search tolerates typos');
    }

    public function test_export_streams_csv_for_permitted_roles_only(): void
    {
        $this->admit();
        $manager = $this->staff(['branch_manager'], [$this->main]);
        $res = $this->actingAs($manager)->get('/students/export');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Ayesha', $csv);
        $this->assertStringContainsString('0300-1234567', $csv);
    }
}
