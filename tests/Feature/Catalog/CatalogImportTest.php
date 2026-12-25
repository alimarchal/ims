<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\Import\CatalogSheets;
use App\Services\Catalog\Import\Xlsx;
use App\Services\Catalog\RoomRules;
use Database\Seeders\TechnicalCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

uses(CatalogImportTestHelpers::class);

test('technical seeder is idempotent demo flagged and current', function () {
    TechnicalCatalogSeeder::seedFor($this->company->id);
    $counts = fn () => [DB::table('courses')->count(), DB::table('programs')->count(), DB::table('fee_rates')->count(), DB::table('rooms')->count(), DB::table('program_courses')->count()];
    $first = $counts();
    TechnicalCatalogSeeder::seedFor($this->company->id);
    $this->assertSame($first, $counts(), 'second run must not add rows');

    $this->assertGreaterThanOrEqual(55, $first[0]);
    $this->assertGreaterThanOrEqual(30, $first[1]);
    $py = DB::table('courses')->where('company_id', $this->company->id)->where('code', 'PY')->first();
    $this->assertSame('Python 3.15', $py->software_version);
    $this->assertTrue((bool) $py->is_demo);
    $this->assertSame('programming', $py->category);
    $this->assertSame(3, (int) DB::table('programs')->where('code', 'NV-GD')->value('nvqf_level'));
    $this->assertSame('english_room', DB::table('courses')->where('code', 'ENG-15D')->value('room_kind'));
    $this->assertSame('15', (string) DB::table('courses')->where('code', 'ENG-15D')->value('duration_value'));
    // legacy demo courses got their category once, names untouched
    $this->assertSame('Photoshop 2027 (v28)', DB::table('courses')->where('code', 'PS')->value('software_version'));
    $this->assertSame('Adobe Photoshop', DB::table('courses')->where('code', 'PS')->value('name'));
    // typed rooms with equipment notes
    $this->assertSame(['computer_lab', 'design_lab', 'english_room', 'workshop'], DB::table('rooms')->where('company_id', $this->company->id)->whereNotIn('kind', ['lab', 'classroom'])->distinct()->orderBy('kind')->pluck('kind')->all());
    $this->assertNotNull(DB::table('rooms')->where('name', 'Design Lab')->value('equipment_notes'));
});

test('template and export are valid workbooks and round trip without changes', function () {
    TechnicalCatalogSeeder::seedFor($this->company->id);
    $u = $this->staff(['head_office_admin']);

    $tpl = $this->actingAs($u)->get('/academics/import/template');
    $tpl->assertOk();
    $path = $tpl->baseResponse->getFile()->getPathname();
    $read = Xlsx::read($path);
    $this->assertSame(['Courses', 'Programs', 'Program courses', 'Fee rates'], array_keys($read));
    $this->assertSame(CatalogSheets::headers()['courses'], array_values(array_filter($read['Courses'][1])));

    $exp = $this->actingAs($u)->get('/academics/export');
    $exp->assertOk();
    $file = new UploadedFile($exp->baseResponse->getFile()->getPathname(), 'export.xlsx', null, null, true);
    $token = $this->preview($u, $file);
    $page = $this->actingAs($u)->get("/academics/import/{$token}")->assertOk()->viewData('page')['props'];
    $this->assertSame(0, $page['totals']['error'], json_encode(collect($page['sheets'])->pluck('rows')->flatten(1)->where('action', 'error')->take(3)->all()));
    $this->assertSame(0, $page['totals']['create']);
    $this->assertSame(0, $page['totals']['update']);
    $this->assertGreaterThan(100, $page['totals']['unchanged']);
});

test('csv import creates updates never deletes and is audited', function () {
    $u = $this->staff(['head_office_admin']);
    $before = DB::table('courses')->where('company_id', $this->company->id)->count();
    $csv = $this->csv(['code', 'name', 'credit_hours', 'category', 'duration_value', 'duration_unit', 'room_kind', 'nvqf_level'], [
        ['NEW-1', 'Brand New Course', 40, 'programming', null, null, 'computer_lab', 3],
        ['WORD', 'Microsoft Word', 30, 'office', null, null, null, null],   // update hours
        ['BAD!', 'Bad code', 10, 'office', null, null, null, null],        // error
        ['NEW-2', 'Half duration', 10, 'language', 15, null, null, null],  // error: value without unit
        ['NEW-3', 'Wrong category', 10, 'cooking', null, null, null, null], // error
    ]);
    $token = $this->preview($u, $this->upload('c.csv', $csv));
    $page = $this->actingAs($u)->get("/academics/import/{$token}")->assertOk()->viewData('page')['props'];
    $this->assertSame(['create' => 1, 'update' => 1, 'unchanged' => 0, 'error' => 3], $page['sheets'][0]['counts']);
    $this->assertArrayNotHasKey('_op', $page['sheets'][0]['rows'][0]);

    $this->actingAs($u)->post("/academics/import/{$token}/apply")->assertRedirect('/academics/import')->assertSessionHas('success');
    $this->assertSame($before + 1, DB::table('courses')->where('company_id', $this->company->id)->count(), 'rows are created, nothing is deleted');
    $this->assertSame(40, (int) $this->id2('courses', 'NEW-1', 'credit_hours'));
    $this->assertSame(30, (int) $this->id2('courses', 'WORD', 'credit_hours'));
    $this->assertTrue(Activity::query()->where('event', 'catalog.imported')->exists());
    // the token is single use
    $this->actingAs($u)->post("/academics/import/{$token}/apply")->assertSessionHas('rule.reason', 'import_expired');
});

test('a new row needs its required columns, a known code only what changes', function () {
    $u = $this->staff(['head_office_admin']);
    $csv = fn (string $code) => $this->upload('c.csv', $this->csv(['code', 'name'], [[$code, 'Typing']]));
    DB::table('courses')->where('code', 'NEW-9')->delete();
    $known = DB::table('courses')->where('company_id', $this->company->id)->value('code');

    foreach ([['NEW-9', 'error'], [$known, 'update']] as [$code, $action]) {
        $token = $this->preview($u, $csv($code), 'courses');
        $this->actingAs($u)->get("/academics/import/{$token}")->assertInertia(fn ($p) => $p->where('sheets.0.rows.0.action', $action));
    }
});

test('programs links and dated fee rows', function () {
    $u = $this->staff(['head_office_admin']);
    $wb = $this->csv(['program_code', 'course_code', 'sequence'], [['CIT', 'ACCESS', 4], ['CIT', 'WORD', 1], ['CIT', 'EXCEL', 1]]);
    $token = $this->preview($u, $this->upload('pc.csv', $wb), 'program_courses');
    $rows = $this->actingAs($u)->get("/academics/import/{$token}")->viewData('page')['props']['sheets'][0]['rows'];
    $this->assertSame('create', $rows[0]['action']);
    $this->assertSame('error', $rows[2]['action'], 'sequence 1 is claimed twice');

    $this->actingAs($u)->post("/academics/import/{$token}/apply")->assertSessionHas('success');
    $this->assertSame(['WORD', 'EXCEL', 'PPT', 'ACCESS'], DB::table('program_courses as pc')->join('courses as c', 'c.id', '=', 'pc.course_id')
        ->where('pc.program_id', $this->id('programs', 'CIT'))->orderBy('pc.sequence')->pluck('c.code')->all());

    // a dated fee row closes the rate it interrupts
    $fees = $this->csv(['fee_type', 'course_code', 'amount', 'effective_from', 'reason'], [['tuition', 'PS', 4000, '2027-06-01', 'import']]);
    $token = $this->preview($u, $this->upload('f.csv', $fees), 'fee_rates');
    $this->actingAs($u)->post("/academics/import/{$token}/apply")->assertSessionHas('success');
    $new = $this->rate('tuition', 'PS', null, null, '2027-06-02');
    $this->assertSame('4000.00', (string) $new->amount);
    $old = DB::table('fee_rates')->where('course_id', $this->id('courses', 'PS'))->where('fee_type_id', $this->id('fee_types', 'tuition'))->where('effective_from', '<', '2027-06-01')->orderByDesc('effective_from')->first();
    $this->assertSame('2027-05-31', substr((string) $old->effective_to, 0, 10));

    // changing the amount of an already used start date is refused as history
    $s = $this->student();
    $this->billed($s, $new, '2027-07-01');
    $fees = $this->csv(['fee_type', 'course_code', 'amount', 'effective_from'], [['tuition', 'PS', 4500, '2027-06-01']]);
    $token = $this->preview($u, $this->upload('f2.csv', $fees), 'fee_rates');
    $row = $this->actingAs($u)->get("/academics/import/{$token}")->viewData('page')['props']['sheets'][0]['rows'][0];
    $this->assertSame('error', $row['action']);
});

test('a day that does not exist is refused, not moved to the next month', function () {
    $u = $this->staff(['head_office_admin']);
    $dates = ['2027-02-31', '31-04-2027', '31 Jun 2027', '2027-09-30', '30-11-2027', '1 Dec 2027'];
    $token = $this->preview($u, $this->upload('d.csv', $this->csv(['fee_type', 'course_code', 'amount', 'effective_from', 'reason'], array_map(fn ($d) => ['tuition', 'PS', 4000, $d, 'import'], $dates))), 'fee_rates');
    $rows = $this->actingAs($u)->get("/academics/import/{$token}")->viewData('page')['props']['sheets'][0]['rows'];
    $this->assertSame(['error', 'error', 'error', 'create', 'create', 'create'], array_column($rows, 'action'));
});

test('permissions and cross user tokens', function () {
    $rec = $this->staff(['receptionist']);
    $acc = $this->staff(['accountant']);
    $admin = $this->staff(['head_office_admin']);

    $this->actingAs($rec)->get('/academics/import')->assertForbidden();
    $this->actingAs($rec)->post('/academics/import/preview', ['file' => $this->upload('a.csv', 'code,name')])->assertForbidden();
    $this->actingAs($rec)->get('/academics/export')->assertOk();           // catalog.view
    $this->actingAs($acc)->get('/academics/export')->assertForbidden();    // fees.view only
    $this->actingAs($acc)->get('/academics/import/template')->assertForbidden();

    $token = $this->preview($admin, $this->upload('c.csv', $this->csv(['code', 'name', 'credit_hours'], [['ZZ1', 'Zed', 5]])));
    $other = $this->staff(['head_office_admin']);
    $this->actingAs($other)->get("/academics/import/{$token}")->assertSessionHas('rule.reason', 'import_expired');

    $this->actingAs($admin)->post('/academics/import/preview', ['file' => $this->upload('x.exe', 'MZ')])->assertSessionHasErrors('file');
});

test('fee rows need the fee permission', function () {
    $manager = $this->staff(['branch_manager']); // catalog.view only: cannot import at all
    $this->actingAs($manager)->get('/academics/import')->assertForbidden();
});

test('room rules restrict room kinds per category', function () {
    $u = $this->staff(['head_office_admin']);
    $rules = app(RoomRules::class);
    $this->as($this->branch, function () use ($rules) {
        $this->assertTrue($rules->allows('language', 'lab'));   // no rule = unrestricted
    });
    $this->actingAs($u)->put('/academics/rooms/rules', ['rules' => ['language' => ['english_room', 'classroom'], 'design' => []]])->assertSessionHas('success');
    $this->as($this->branch, function () use ($rules) {
        $this->assertTrue($rules->allows('language', 'english_room'));
        $this->assertFalse($rules->allows('language', 'workshop'));
        $this->assertTrue($rules->allows('design', 'workshop'));
    });
    $this->actingAs($u)->put('/academics/rooms/rules', ['rules' => ['language' => ['bogus']]])->assertSessionHasErrors('rules.language.0');
    $this->actingAs($u)->post('/academics/rooms', ['name' => 'Design Lab X', 'kind' => 'design_lab', 'capacity' => 10, 'equipment_notes' => '10 PCs'])->assertSessionHas('success');
});

trait CatalogImportTestHelpers
{
    private function upload(string $name, string $content, ?string $type = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function id2(string $table, string $code, string $col)
    {
        return DB::table($table)->where('company_id', $this->company->id)->where('code', $code)->value($col);
    }

    private function csv(array $headers, array $rows): string
    {
        return Xlsx::csv($headers, $rows);
    }

    /** Upload, follow to the preview, return the token. */
    private function preview($user, UploadedFile $file, ?string $type = null): string
    {
        $r = $this->actingAs($user)->post('/academics/import/preview', ['file' => $file] + ($type ? ['type' => $type] : []));
        $r->assertRedirect();
        preg_match('~/academics/import/([a-z0-9]{40})~', $r->headers->get('Location'), $m);

        return $m[1];
    }
}
