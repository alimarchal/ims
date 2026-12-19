<?php

namespace Tests\Feature\Students;

use App\Services\Students\StudentPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Legacy admission-form fields (certification required, applied for) are captured and every legacy field is printed. */
class AdmissionFormTest extends StudentsTestCase
{
    private function lookup(string $type, string $label): string
    {
        $id = DB::table('lookups')->where('company_id', $this->company->id)->where('type', $type)->where('label_en', $label)->value('id');
        if ($id) {
            return $id;
        }
        $id = (string) Str::uuid7();
        DB::table('lookups')->insert(['id' => $id, 'company_id' => $this->company->id, 'type' => $type, 'code' => Str::slug($label, '_'), 'label_en' => $label,
            'is_active' => true, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function program(string $name): string
    {
        $id = (string) Str::uuid7();
        DB::table('programs')->insert(['id' => $id, 'company_id' => $this->company->id, 'code' => Str::upper(Str::random(5)), 'name' => $name, 'kind' => 'certificate',
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_admission_stores_certification_and_applied_for_and_prints_every_legacy_field(): void
    {
        $navttc = $this->lookup('certification_required', 'NAVTTC');
        $this->lookup('certification_required', 'AJK-TEVTA');
        $orphan = $this->lookup('admission_type', 'Orphan');
        $expert = $this->lookup('computer_knowledge', 'Expert');
        $dit = $this->program('Diploma in IT');
        $eng = $this->program('Spoken English');
        $this->program('Graphic Design');

        $id = $this->admit([
            'certification_required_id' => $navttc, 'admission_type_id' => $orphan, 'computer_knowledge_id' => $expert,
            'applied_program_ids' => [$dit, $eng], 'address' => 'House 7, Street 3, Muzaffarabad',
        ]);
        $this->assertSame($navttc, DB::table('students')->where('id', $id)->value('certification_required_id'));
        $this->assertEqualsCanonicalizing([$dit, $eng], DB::table('student_applied_programs')->where('student_id', $id)->pluck('program_id')->all());

        // editing replaces the ticks
        $owner = $this->owner;
        $this->actingAs($owner)->put("/students/{$id}", $this->payload(['applied_program_ids' => [$eng], 'certification_required_id' => $navttc]))->assertRedirect();
        $this->assertSame([$eng], DB::table('student_applied_programs')->where('student_id', $id)->pluck('program_id')->all());

        $pdf = $this->actingAs($owner)->get(URL::temporarySignedRoute('students.pdf.profile', now()->addMinutes(5), ['student' => $id]))->assertOk()->getContent();
        $file = tempnam(sys_get_temp_dir(), 'adm').'.pdf';
        file_put_contents($file, $pdf);
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' - 2>/dev/null');
        @unlink($file);
        if ($text === '') {
            $this->markTestSkipped('pdftotext not available');
        }
        foreach (['ADMISSION FORM', 'Ms. Ayesha Khan', 'Father name', 'Muhammad Khan', '82101-1234567-1', 'Date of birth', 'Blood group', 'Qualification',
            'District', 'House 7, Street 3', '0300', '0345', 'ayesha@example.test', 'SMS alerts', 'WhatsApp', 'Applied for', 'Spoken English', 'Diploma in IT',
            'Admission type', 'Orphan', 'Certification required', 'NAVTTC', 'AJK-TEVTA', 'Computer knowledge', 'Expert', 'Student signature',
            'Guardian signature', 'Fee schedule', 'Terms and conditions', 'Page 1 of 2', 'Page 2 of 2'] as $needle) {
            $this->assertStringContainsStringIgnoringCase($needle, $text, "missing: {$needle}");
        }
        $this->assertStringNotContainsString('داخلہ', $text, 'English only');
    }

    public function test_photo_is_cropped_to_35_by_45_and_grayscale(): void
    {
        $id = $this->admit(['photo' => UploadedFile::fake()->image('p.jpg', 800, 400)]);
        $pdf = new \ReflectionClass(StudentPdf::class);
        $m = $pdf->getMethod('passportPhoto');
        $img = imagecreatetruecolor(800, 400);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        $path = tempnam(sys_get_temp_dir(), 'ph');
        imagepng($img, $path);
        $uri = $m->invoke(new StudentPdf, $path, 'image/png');
        @unlink($path);
        $out = imagecreatefromstring(base64_decode(substr($uri, strlen('data:image/jpeg;base64,'))));
        $this->assertSame([413, 531], [imagesx($out), imagesy($out)]);
        $c = imagecolorsforindex($out, imagecolorat($out, 200, 260));
        $this->assertLessThanOrEqual(3, abs($c['red'] - $c['green']), 'grayscale');
        $this->assertNotEmpty($id);
    }
}
