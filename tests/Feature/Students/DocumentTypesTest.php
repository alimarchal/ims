<?php

namespace Tests\Feature\Students;

use App\Models\User;
use App\Services\Students\StudentPresenter;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(DocumentTypesTestHelpers::class);

/** Settings > Form lists > Document types and the student's documents. */
beforeEach(function () {
    $root = sys_get_temp_dir().'/ims-documents-'.bin2hex(random_bytes(6));
    config(['filesystems.disks.private' => ['driver' => 'local', 'root' => $root, 'visibility' => 'private']]);
    Storage::forgetDisk('private');
    $this->admin = $this->staff(['super_admin'], [$this->main]);
});

test('a new document type is offered at once and takes image and pdf files', function () {
    $this->assertSame(['photo', 'cnic_front', 'cnic_back', 'other'], $this->types()->keys()->all());

    $this->actingAs($this->admin)->post('/admin/lists/document_type', ['label_en' => 'Domicile', 'label_ur' => 'ڈومیسائل', 'extra' => '1'])->assertSessionHasNoErrors();
    $this->assertTrue($this->types()['domicile']['required']);

    // the reminder never blocks an admission; files of the type can come with it
    $this->admit(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03001111111']], 'guardians' => []]);
    $id = $this->actingAs($this->admin)->post('/students', [
        'payload' => json_encode($this->payload(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03002222222']], 'guardians' => []])),
        'documents' => [['kind' => 'domicile', 'file' => UploadedFile::fake()->create('domicile.pdf', 40, 'application/pdf')]],
    ], ['Accept' => 'application/json'])->assertCreated()->json('uuid');

    // several files of one type are kept
    $this->post("/students/{$id}/documents", ['kind' => 'domicile', 'file' => UploadedFile::fake()->image('page2.jpg', 300, 400)])->assertSessionHasNoErrors();
    $this->assertSame(2, DB::table('student_documents')->where('student_id', $id)->where('kind', 'domicile')->count());
    $this->get("/students/{$id}")->assertOk()->assertInertia(fn ($p) => $p->where('student.documents.0.label.ur', 'ڈومیسائل'));
});

test('a switched off type refuses new files and keeps its name on old ones', function () {
    $this->actingAs($this->admin)->post('/admin/lists/document_type', ['label_en' => 'Result card', 'extra' => '0'])->assertSessionHasNoErrors();
    $id = $this->admit(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03001111111']], 'guardians' => []]);
    $file = fn (string $name = 'first.jpg') => ['kind' => 'result_card', 'file' => UploadedFile::fake()->image($name, 300, 400)];
    $this->actingAs($this->admin)->post("/students/{$id}/documents", $file())->assertSessionHasNoErrors();

    $type = DB::table('lookups')->where('company_id', $this->company->id)->where('type', 'document_type')->where('code', 'result_card')->value('id');
    $this->put("/admin/lists/document_type/{$type}/status", ['is_active' => false])->assertSessionHasNoErrors();

    $this->post("/students/{$id}/documents", $file('second.jpg'))->assertSessionHasErrors('kind');
    $this->get("/students/{$id}")->assertInertia(fn ($p) => $p->where('student.documents.0.label.en', 'Result card'));
});

test('the types the program uses can be renamed but not switched off, and take images only for photo and cnic', function () {
    $photo = DB::table('lookups')->where('company_id', $this->company->id)->where('type', 'document_type')->where('code', 'photo')->value('id');
    $this->actingAs($this->admin)->putJson("/admin/lists/document_type/{$photo}/status", ['is_active' => false])->assertStatus(422)->assertJsonPath('reason', 'list_fixed');
    $this->put("/admin/lists/document_type/{$photo}", ['label_en' => 'Passport photo', 'extra' => '0'])->assertSessionHasNoErrors();
    $this->assertSame('Passport photo', $this->types()['photo']['en']);

    $id = $this->admit(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03001111111']], 'guardians' => []]);
    $this->actingAs($this->admin)->post("/students/{$id}/documents", ['kind' => 'photo', 'file' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');
    $this->post("/students/{$id}/documents", ['kind' => 'nonsense', 'file' => UploadedFile::fake()->image('x.jpg')])->assertSessionHasErrors('kind');
});

test('a profile with a photo and a custom document type opens with both on the timeline', function () {
    $this->actingAs($this->admin)->post('/admin/lists/document_type', ['label_en' => 'Domicile', 'extra' => '0'])->assertSessionHasNoErrors();
    $id = $this->admit(['cnic' => null, 'contacts' => [['kind' => 'mobile', 'value' => '03001111111']], 'guardians' => []]);
    foreach (['photo', 'domicile'] as $kind) {
        $this->actingAs($this->admin)->post("/students/{$id}/documents", ['kind' => $kind, 'file' => UploadedFile::fake()->image($kind.'.jpg', 300, 400)])->assertSessionHasNoErrors();
    }

    $props = $this->get("/students/{$id}")->assertOk()->viewData('page')['props'];
    $this->assertEqualsCanonicalizing(['photo', 'domicile'], array_column($props['student']['documents'], 'kind'));
    $this->assertStringContainsString('"kind":"domicile"', (string) json_encode($props));
});

trait DocumentTypesTestHelpers
{
    private User $admin;

    private function types(): Collection
    {
        return app(CurrentTenant::class)->runAs($this->company->id, null, fn () => collect(StudentPresenter::options()['document_types'])->keyBy('value'));
    }
}
