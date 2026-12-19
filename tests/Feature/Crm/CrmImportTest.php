<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\Import\ColumnDetector;
use App\Services\Crm\Import\RowReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use ZipArchive;

uses(CrmImportTestHelpers::class);

test('columns are auto detected', function () {
    $m = ColumnDetector::detect(['Student Name', 'Mobile No', 'E-mail', 'Course', 'Remarks']);
    $this->assertSame(0, $m['name']);
    $this->assertSame(1, $m['phone']);
    $this->assertSame(2, $m['email']);
});

test('import flow validates dedupes and respects consent confirmation', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $mgr = $this->staff($c->id, $b->id, 'branch_manager');
    $this->makeStudent($c, $b, 'Sana', [], 'active', '+923211111111');
    $this->contactRow($c, $b, 'Existing', '+923222222222');

    $file = $this->csv("Name,Mobile,Email\nAli,0300-1000001,ali@example.test\nBad Phone,12345,\nStudentDup,03211111111,\nContactDup,0322 2222222,\nFileDup,03001000001,\nNo Contact,,\nNew Two,03001000002,\n");
    $up = $this->actingAs($mgr)->post('/crm/contacts/import', ['file' => $file], ['Accept' => 'application/json'])->assertCreated();
    $id = $up->json('id');
    $mapping = $up->json('mapping');
    $this->assertNotNull($mapping['phone']);

    // consent on without the confirmation tick is refused
    $this->actingAs($mgr)->postJson("/crm/contacts/import/{$id}/preview", ['mapping' => $mapping, 'options' => ['consent_channels' => ['whatsapp']], 'confirm_consent' => false])->assertStatus(422);

    $pv = $this->actingAs($mgr)->postJson("/crm/contacts/import/{$id}/preview", ['mapping' => $mapping, 'options' => ['consent_channels' => []]])->assertOk();
    $this->assertSame(2, $pv->json('scan.new'));
    $this->assertSame(3, $pv->json('scan.duplicate'));
    $this->assertSame(2, $pv->json('scan.invalid'));
    $this->actingAs($mgr)->get("/crm/contacts/import/{$id}/errors.csv")->assertOk();

    $this->actingAs($mgr)->postJson("/crm/contacts/import/{$id}/start", ['mapping' => $mapping, 'options' => ['tags' => ['Batch 2023'], 'source' => 'old_students', 'consent_channels' => ['whatsapp']], 'confirm_consent' => true])->assertOk();

    $imp = DB::table('marketing_imports')->where('id', $id)->first();
    $this->assertSame('done', $imp->status);
    $this->assertNotNull($imp->consent_confirmed_at);
    $this->assertSame($mgr->id, (int) $imp->consent_confirmed_by);
    $this->assertSame(2, (int) $imp->new_count);

    $ali = DB::table('marketing_contacts')->where('phone', '+923001000001')->first();
    $this->assertNotNull($ali);
    $this->assertTrue((bool) $ali->whatsapp_consent);
    $this->assertFalse((bool) $ali->sms_consent);
    $this->assertNotNull($ali->consent_at);
    $this->assertSame(1, DB::table('marketing_contacts')->where('phone', '+923001000001')->count());
    $this->assertSame(1, DB::table('marketing_contact_tags')->where('contact_id', $ali->id)->where('tag', 'batch 2023')->count());
    $this->assertSame(0, DB::table('marketing_contacts')->where('phone', '+923211111111')->count());
});

test('import without consent confirmation stores contacts but never consenting', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $mgr = $this->staff($c->id, $b->id, 'branch_manager');
    $up = $this->actingAs($mgr)->post('/crm/contacts/import', ['file' => $this->csv("Name,Phone\nZed,03007770001\n")], ['Accept' => 'application/json'])->assertCreated();
    $this->actingAs($mgr)->postJson('/crm/contacts/import/'.$up->json('id').'/start', ['mapping' => $up->json('mapping'), 'options' => []])->assertOk();

    $row = DB::table('marketing_contacts')->where('phone', '+923007770001')->first();
    $this->assertFalse((bool) $row->sms_consent || (bool) $row->whatsapp_consent || (bool) $row->email_consent);
    $this->assertNull($row->consent_at);
});

test('foreign import is not visible and receptionist cannot import', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    ['company' => $oc, 'branch' => $ob] = $this->setupInstitute('Other Co');
    $mgr = $this->staff($c->id, $b->id, 'branch_manager');
    $other = $this->staff($oc->id, $ob->id, 'branch_manager');
    $recept = $this->staff($c->id, $b->id, 'receptionist');

    $up = $this->actingAs($other)->post('/crm/contacts/import', ['file' => $this->csv("Name,Phone\nQ,03007770002\n")], ['Accept' => 'application/json'])->assertCreated();
    $this->actingAs($mgr)->getJson('/crm/contacts/import/'.$up->json('id').'/progress')->assertNotFound();
    $this->actingAs($recept)->post('/crm/contacts/import', ['file' => $this->csv("Name,Phone\nQ,03007770003\n")], ['Accept' => 'application/json'])->assertForbidden();
});

test('xlsx reader reads a minimal workbook', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('zip extension missing');
    }

    $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Name</t></si><si><t>Phone</t></si><si><t>Ayan</t></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row><row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2"><v>3001234567</v></c></row></sheetData></worksheet>');
    $zip->close();

    $rows = iterator_to_array(RowReader::rows($path, 'xlsx'), false);
    @unlink($path);
    $this->assertSame(['Name', 'Phone'], array_map('strval', array_slice($rows[0], 0, 2)));
    $this->assertSame('Ayan', (string) $rows[1][0]);
    $this->assertSame('3001234567', (string) $rows[1][1]);
});

trait CrmImportTestHelpers
{
    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('old.csv', $content);
    }
}
