<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SearchTest extends DashboardTestCase
{
    private function grant(User $user, string ...$permissions): void
    {
        foreach ($permissions as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app->forgetScopedInstances();
    }

    private function aStudent(string $branchId): object
    {
        return DB::table('students')->where('company_id', $this->company->id)->where('branch_id', $branchId)->whereNull('deleted_at')->orderBy('admission_no')->first();
    }

    public function test_groups_are_returned_only_for_permissions_the_user_holds(): void
    {
        $this->demo();
        $viewer = $this->user([], [$this->main, $this->second]);
        $this->grant($viewer, 'search.use');
        $student = $this->aStudent($this->main->id);
        $invoice = DB::table('invoices')->where('company_id', $this->company->id)->where('branch_id', $this->main->id)->whereNotNull('number')->first();

        // search.use alone: nothing is searchable
        $this->actingAs($viewer)->getJson('/search?q='.urlencode($student->first_name))->assertOk()->assertJsonPath('groups', []);

        $this->grant($viewer, 'students.view');
        $res = $this->actingAs($viewer->fresh())->getJson('/search?q='.urlencode($student->first_name))->assertOk();
        $this->assertSame(['students'], array_column($res->json('groups'), 'key'));
        $this->assertContains($student->id, array_column($res->json('groups.0.items'), 'id'));

        $this->actingAs($viewer->fresh())->getJson('/search?q='.urlencode($invoice->number))->assertOk()->assertJsonPath('groups', []);
        $this->grant($viewer, 'invoices.view');
        $res = $this->actingAs($viewer->fresh())->getJson('/search?q='.urlencode($invoice->number))->assertOk();
        $this->assertSame(['invoices'], array_column($res->json('groups'), 'key'));
        $this->assertSame($invoice->number, $res->json('groups.0.items.0.title'));
    }

    public function test_search_finds_students_by_admission_no_cnic_and_phone(): void
    {
        $this->demo();
        $viewer = $this->user([], [$this->main, $this->second]);
        $this->grant($viewer, 'search.use', 'students.view');
        $s = $this->aStudent($this->main->id);
        $phone = DB::table('contact_points')->where('student_id', $s->id)->where('kind', 'mobile')->value('value');

        $ids = fn (string $q) => collect($this->actingAs($viewer->fresh())->getJson('/search?q='.urlencode($q))->json('groups.0.items') ?? [])->pluck('id')->all();

        $this->assertContains($s->id, $ids($s->admission_no));
        $this->assertContains($s->id, $ids(strtolower($s->admission_no)));
        if ($s->cnic) {
            $this->assertContains($s->id, $ids($s->cnic));
        }
        $this->assertNotNull($phone);
        $this->assertContains($s->id, $ids('0'.substr($phone, 3))); // 0300 1234567 style
        $this->assertContains($s->id, $ids(substr($phone, 3, 7)));
        $this->assertSame([], $ids('zzzzqq'));
        $this->assertSame([], $ids('a'), 'queries shorter than two characters are ignored');
    }

    public function test_branch_user_never_finds_another_branches_records_or_another_company(): void
    {
        $this->demo();
        $other = $this->institute('Other Institute');
        $mine = $this->user([], [$this->second]);
        $this->grant($mine, 'search.use', 'students.view', 'invoices.view', 'payments.view');

        $foreign = $this->aStudent($this->main->id);
        $foreignInvoice = DB::table('invoices')->where('branch_id', $this->main->id)->whereNotNull('number')->first();
        $foreignReceipt = DB::table('payments')->where('branch_id', $this->main->id)->first();

        foreach ([$foreign->admission_no, $foreign->first_name.' '.$foreign->last_name, $foreignInvoice->number, $foreignReceipt->number] as $q) {
            $groups = $this->actingAs($mine->fresh())->getJson('/search?q='.urlencode($q))->assertOk()->json('groups');
            $titles = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('id'))->all();
            $this->assertNotContains($foreign->id, $titles);
            $this->assertNotContains($foreignInvoice->id, $titles);
            $this->assertNotContains($foreignReceipt->id, $titles);
        }

        // a user of another company sees none of this institute
        $stranger = $this->staff($other['company'], [], [$other['branch']]);
        $this->grant($stranger, 'search.use', 'students.view');
        $this->actingAs($stranger->fresh())->getJson('/search?q='.urlencode($foreign->admission_no))->assertOk()->assertJsonPath('groups', []);
    }

    public function test_search_is_rate_limited_and_escapes_wildcards(): void
    {
        $this->demo(5);
        $viewer = $this->user([], [$this->main]);
        $this->grant($viewer, 'search.use', 'students.view');
        $this->actingAs($viewer->fresh())->getJson('/search?q='.urlencode('%%'))->assertOk()->assertJsonPath('groups', []);

        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($viewer->fresh())->getJson('/search?q=ab');
        }
        $this->actingAs($viewer->fresh())->getJson('/search?q=ab')->assertStatus(429);
    }

    public function test_at_most_eight_items_per_group(): void
    {
        $this->demo(30);
        $viewer = $this->user([], [$this->main, $this->second]);
        $this->grant($viewer, 'search.use', 'students.view');
        $items = $this->actingAs($viewer->fresh())->getJson('/search?q=an')->assertOk()->json('groups.0.items');
        $this->assertLessThanOrEqual(8, count($items));
    }
}
