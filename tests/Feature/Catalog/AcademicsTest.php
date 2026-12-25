<?php

namespace Tests\Feature\Catalog;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Academic\Course;
use App\Models\Academic\Program;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('course crud and validation', function () {
    $u = $this->staff(['head_office_admin']);
    $this->actingAs($u)->post('/academics/courses', ['code' => 'py', 'name' => 'Python', 'credit_hours' => 40])->assertSessionHas('success');
    $course = Course::query()->where('code', 'PY')->firstOrFail();
    $this->assertTrue($course->is_active);

    $this->actingAs($u)->post('/academics/courses', ['code' => 'PY', 'name' => 'Dup', 'credit_hours' => 10])->assertSessionHasErrors('code');
    $this->actingAs($u)->post('/academics/courses', ['code' => 'X!', 'name' => 'Bad', 'credit_hours' => 0])->assertSessionHasErrors(['code', 'credit_hours']);
    $this->actingAs($u)->put("/academics/courses/{$course->id}", ['code' => 'PY', 'name' => 'Python 3', 'credit_hours' => 52, 'is_active' => false])->assertSessionHas('success');
    $this->assertSame([52, false], [$course->refresh()->credit_hours, $course->is_active]);

    // a course in use is switched off, never deleted: it leaves the normal list and comes back when activated
    $word = Course::query()->where('code', 'WORD')->firstOrFail();
    $codes = fn (string $qs = '') => array_column($this->actingAs($u)->get('/academics/courses?per_page=100'.$qs)->viewData('page')['props']['courses']['data'], 'code');
    $this->assertContains('WORD', $codes());
    $this->actingAs($u)->patch("/academics/courses/{$word->id}/status", ['is_active' => false])->assertSessionHas('success');
    $this->assertFalse($word->refresh()->is_active);
    $this->assertNotContains('WORD', $codes());
    $this->assertContains('WORD', $codes('&filter[status]=inactive'));
    $this->actingAs($u)->patch("/academics/courses/{$word->id}/status", ['is_active' => true])->assertSessionHas('success');
    $this->assertContains('WORD', $codes());
    $this->actingAs($u)->delete("/academics/courses/{$word->id}")->assertStatus(405);
    $this->actingAs($this->staff(['receptionist']))->patch("/academics/courses/{$word->id}/status", ['is_active' => false])->assertForbidden();
});

test('program course order can be changed added and removed', function () {
    $u = $this->staff(['head_office_admin']);
    $program = Program::withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'CIT')->firstOrFail();
    $ids = fn () => DB::table('program_courses')->where('program_id', $program->id)->orderBy('sequence')->pluck('course_id')->all();
    [$word, $excel, $ppt] = $ids();
    $access = $this->id('courses', 'ACCESS');

    // reverse the order, drop one, add one
    $this->actingAs($u)->put("/academics/programs/{$program->id}/courses", ['course_ids' => [$ppt, $access, $word]])->assertSessionHas('success');
    $this->assertSame([$ppt, $access, $word], $ids());
    $this->assertSame([1, 2, 3], DB::table('program_courses')->where('program_id', $program->id)->orderBy('sequence')->pluck('sequence')->all());

    // a course of another institute is rejected
    $this->actingAs($u)->put("/academics/programs/{$program->id}/courses", ['course_ids' => [(string) Str::uuid()]])->assertSessionHasErrors('course_ids.0');
    $this->assertSame([$ppt, $access, $word], $ids());
});

test('pace plan rooms and slots', function () {
    $u = $this->staff(['head_office_admin']);
    $this->actingAs($u)->post('/academics/pace-plans', ['code' => 'weekend', 'name' => 'Weekend', 'hours_per_day' => 3])->assertSessionHas('success');
    $this->actingAs($u)->post('/academics/pace-plans', ['code' => 'bad', 'name' => 'Too long', 'hours_per_day' => 15])->assertSessionHasErrors('hours_per_day');

    $this->actingAs($u)->post('/academics/rooms', ['name' => 'Lab 9', 'kind' => 'lab', 'capacity' => 30])->assertSessionHas('success');
    $this->assertSame($this->branch->id, Room::query()->where('name', 'Lab 9')->value('branch_id'));
    $this->actingAs($u)->post('/academics/rooms', ['name' => 'Lab 9', 'kind' => 'lab', 'capacity' => 0])->assertSessionHasErrors('capacity');
    $this->actingAs($u)->post('/academics/rooms', ['name' => 'lab 9', 'kind' => 'lab', 'capacity' => 10])->assertSessionHasErrors('name'); // same name in this branch

    // slots of a branch never overlap (friendly modal)
    $this->actingAs($u)->post('/academics/slots', ['label' => 'Late', 'starts_at' => '19:00', 'ends_at' => '20:00'])->assertSessionHas('success');
    $this->actingAs($u)->post('/academics/slots', ['label' => 'Clash', 'starts_at' => '19:30', 'ends_at' => '20:30'])->assertSessionHas('rule.reason', 'slot_overlap');
    $this->actingAs($u)->post('/academics/slots', ['label' => 'Backwards', 'starts_at' => '10:00', 'ends_at' => '09:00'])->assertSessionHasErrors('ends_at');
    $this->assertSame(1, TimeSlot::query()->where('label', 'Late')->count());
});

test('setup checklist reflects a new institute', function () {
    $this->actingAs($this->owner)->get('/academics')->assertOk()->assertInertia(fn ($p) => $p->component('Catalog/Home')
        ->where('progress.done', fn ($n) => $n >= 8)->has('steps', 11));

    DB::table('courses')->where('company_id', $this->company->id)->update(['is_active' => false]);
    $this->actingAs($this->owner)->get('/academics')->assertInertia(fn ($p) => $p->where('steps.1.done', false));
});

test('permissions and tenant isolation', function () {
    $recep = $this->staff(['receptionist']);
    $this->actingAs($recep)->get('/academics/courses')->assertOk();
    $this->actingAs($recep)->get('/academics/programs')->assertOk();
    $this->actingAs($recep)->post('/academics/courses', ['code' => 'ZZ', 'name' => 'Z', 'credit_hours' => 5])->assertForbidden();
    $this->actingAs($recep)->post('/academics/rooms', ['name' => 'R', 'kind' => 'lab', 'capacity' => 5])->assertForbidden();
    $this->actingAs($this->staff(['accountant']))->get('/academics/courses')->assertForbidden();

    $other = app(CreateCompanyWithDefaults::class)(['name' => 'Other', 'short_name' => 'OTH4', 'owner_name' => 'O', 'owner_email' => 'o4@other.test', 'owner_password' => 'secret-123']);
    CatalogSeeder::seedFor($other['company']->id);
    $foreign = Course::withoutGlobalScopes()->where('company_id', $other['company']->id)->first();
    $this->actingAs($this->owner)->put("/academics/courses/{$foreign->id}", ['code' => 'ZZ', 'name' => 'Z', 'credit_hours' => 5])->assertNotFound();
    $this->actingAs($this->owner)->get('/academics/programs/'.Program::withoutGlobalScopes()->where('company_id', $other['company']->id)->value('id'))->assertNotFound();
});

test('course list runs no query per row', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get('/academics/courses?per_page=100')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count();
    $few = $count();
    foreach (range(1, 20) as $i) {
        $this->as($this->branch, fn () => (new Course)->fill(['code' => "Q{$i}", 'name' => "Course $i", 'credit_hours' => 10, 'is_active' => true])->save());
    }
    $this->assertSame($few, $count());
});
