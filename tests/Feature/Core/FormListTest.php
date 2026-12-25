<?php

namespace Tests\Feature\Core;

use App\Services\Students\StudentPresenter;
use App\Support\Lists\FormLists;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

uses(FormListTestHelpers::class);

/** Settings > Form lists. */
test('every list opens and values can be added renamed and switched off', function () {
    $i = $this->institute();
    $this->actingAs($i['owner']);

    foreach (array_keys(FormLists::all()) as $list) {
        $this->get('/admin/lists?list='.$list)->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Lists/Index')->where('current', $list)->has('rows.0.label_en'));
    }

    $this->post('/admin/lists/referral_source', ['label_en' => 'Radio  advert', 'label_ur' => 'ریڈیو'])->assertSessionHasNoErrors()->assertRedirect();
    $row = $this->value($i, 'lookups', ['label_en' => 'Radio advert']);
    $this->assertSame('referral_source', $row->type);
    $this->assertSame('radio_advert', $row->code);

    $this->post('/admin/lists/referral_source', ['label_en' => 'radio ADVERT'])->assertSessionHasErrors('label_en');
    $this->put("/admin/lists/referral_source/{$row->id}", ['label_en' => 'Radio'])->assertSessionHasNoErrors();
    $this->put("/admin/lists/referral_source/{$row->id}/status", ['is_active' => false])->assertSessionHasNoErrors();

    $row = $this->value($i, 'lookups', ['id' => $row->id]);
    $this->assertSame('Radio', $row->label_en);
    $this->assertFalse((bool) $row->is_active);
    $this->assertSame(3, DB::table('activity_log')->where('company_id', $i['company']->id)->where('event', 'like', 'form\_list.%')->count());
});

test('a switched off value leaves the forms but stays for records that use it', function () {
    $i = $this->institute();
    $district = $this->value($i, 'districts', ['name' => 'Mirpur']) ?? $this->value($i, 'districts', []);
    $this->actingAs($i['owner'])->put("/admin/lists/districts/{$district->id}/status", ['is_active' => false])->assertSessionHasNoErrors();

    $values = fn (array $keep) => app(CurrentTenant::class)->runAs($i['company']->id, null, fn () => array_column(StudentPresenter::options(keepIds: $keep)['districts'], 'value'));
    $this->assertNotContains($district->id, $values([]));
    $this->assertContains($district->id, $values([$district->id]));
});

test('system lists refuse what would break the program', function () {
    $i = $this->institute();
    $this->actingAs($i['owner']);
    $status = $this->value($i, 'student_statuses', ['code' => 'active']);
    $group = $this->value($i, 'blood_groups', []);

    $this->postJson('/admin/lists/student_statuses', ['label_en' => 'New', 'extra' => 'red'])->assertStatus(422)->assertJsonPath('reason', 'list_fixed');
    $this->putJson("/admin/lists/student_statuses/{$status->id}/status", ['is_active' => false])->assertStatus(422);
    $this->putJson("/admin/lists/blood_groups/{$group->id}", ['label_en' => 'X'])->assertStatus(422);
    $this->put("/admin/lists/student_statuses/{$status->id}", ['label_en' => 'Studying', 'label_ur' => 'زیر تعلیم', 'extra' => 'teal'])->assertSessionHasNoErrors();

    $after = $this->value($i, 'student_statuses', ['id' => $status->id]);
    $this->assertSame(['active', 'Studying', 'teal'], [$after->code, $after->label_en, $after->color]);
});

test('reordering needs the complete list', function () {
    $i = $this->institute();
    $this->actingAs($i['owner']);
    $ids = DB::table('qualifications')->where('company_id', $i['company']->id)->orderBy('sort')->pluck('id')->all();
    $reversed = array_reverse($ids);

    $this->putJson('/admin/lists/qualifications/order', ['ids' => array_slice($ids, 1)])->assertStatus(422)->assertJsonPath('reason', 'list_changed');
    $this->put('/admin/lists/qualifications/order', ['ids' => $reversed])->assertSessionHasNoErrors();
    $this->assertSame($reversed, DB::table('qualifications')->where('company_id', $i['company']->id)->orderBy('sort')->pluck('id')->all());
});

test('form lists are private to the institute and need settings.manage', function () {
    $a = $this->institute('Alpha');
    $b = $this->institute('Beta');
    $foreign = $this->value($b, 'districts', []);

    $this->actingAs($a['owner'])->put("/admin/lists/districts/{$foreign->id}/status", ['is_active' => false])->assertNotFound();
    $this->actingAs($a['owner'])->get('/admin/lists/nonsense')->assertStatus(405);
    $this->actingAs($this->staff($a['company'], ['receptionist'], [$a['branch']]))->get('/admin/lists')->assertForbidden();
});

trait FormListTestHelpers
{
    private function value(array $i, string $table, array $where): ?object
    {
        return DB::table($table)->where('company_id', $i['company']->id)->where($where)->first();
    }
}
