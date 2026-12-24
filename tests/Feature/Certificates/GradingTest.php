<?php

namespace Tests\Feature\Certificates;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Platform\Setting;
use App\Services\Certificates\Assessment\Grading;
use App\Services\Certificates\Assessment\MarksService;
use App\Services\Certificates\Assessment\ResultCalculator;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateSettings;
use Illuminate\Support\Facades\DB;

uses(GradingTestHelpers::class);

/** Grading modes, per-course / per-component pass marks, retake history, result card, certificate display by mode. */
test('course pass mark and component pass mark decide the result', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => 0.6]);
    $item = $this->item($fx['items'][0]);
    $calc = fn () => $this->asTenant(fn () => (new ResultCalculator(new CertificateSettings))->course($this->item($fx['items'][0])));

    $this->assertTrue($calc()['passed'], '60% passes the default 40% mark');

    $this->setting('assessment.course_pass', [$item->course_id => 70]);
    $r = $calc();
    $this->assertFalse($r['passed'], 'the course has its own 70% pass mark');
    $this->assertSame(70.0, $r['pass_percent']);
    $this->assertSame('F', $r['grade']);

    $this->setting('assessment.course_pass', []);
    $componentId = $item->marks->first()->component_id;
    $this->setting('assessment.component_pass', [$componentId => 75]);
    $r = $calc();
    $this->assertFalse($r['passed'], 'a failed component fails the course even if the total passes');
    $this->assertSame([$componentId], $r['failed_components']);
});

test('teachers enter in the programme mode and storage stays marks', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => null]);
    $svc = app(MarksService::class);
    $comps = DB::table('assessment_components')->where('company_id', $this->company->id)->pluck('id')->take(2)->all();

    $this->setting('assessment.grading_mode', 'percent');
    $this->asTenant(fn () => $svc->save($this->item($fx['items'][0]), [['component_id' => $comps[0], 'obtained' => 80]], $this->owner));
    $this->assertSame(['80.00', '100.00'], [DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->value('obtained'), DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->value('max_marks')]);

    $this->setting('assessment.grading_mode', 'letter');
    $this->asTenant(fn () => $svc->save($this->item($fx['items'][0]), [['component_id' => $comps[0], 'grade' => 'B']], $this->owner));
    $this->assertSame('70.00', DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->value('obtained'));

    $this->setting('assessment.grading_mode', 'passfail');
    $this->asTenant(fn () => $svc->save($this->item($fx['items'][0]), [['component_id' => $comps[0], 'pass' => 'fail']], $this->owner));
    $this->assertSame('0.00', DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->value('obtained'));
    $sheet = $this->asTenant(fn () => $svc->sheet($this->item($fx['items'][0])));
    $this->assertSame('passfail', $sheet['mode']);
    $this->assertTrue($sheet['can_retake']);

    $this->assertSame('3.70', number_format((new CertificateSettings)->gpaFor('A'), 2));
    $this->assertSame('Pass', Grading::cell(['passed' => true, 'percent' => 50, 'obtained' => 50, 'max' => 100, 'grade' => 'D', 'gpa' => 1.0], 'passfail'));
});

test('retake archives the failed attempt and clears marks', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => 0.2]);
    $svc = app(MarksService::class);
    $out = $this->asTenant(fn () => $svc->retake($this->item($fx['items'][0]), $this->owner, 'absent in exam'));

    $this->assertSame(1, $out['attempt_no']);
    $this->assertSame(0, DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->count());
    $row = DB::table('enrollment_attempts')->where('enrollment_item_id', $fx['items'][0])->first();
    $this->assertSame('absent in exam', $row->note);
    $this->assertFalse((bool) $row->passed);
    $this->assertNotEmpty(json_decode($row->marks, true));
    $this->assertSame(1, count($this->asTenant(fn () => $svc->attempts($this->item($fx['items'][0])))));

    // a passed course cannot be retaken
    $ok = $this->finishedEnrollment(opts: ['marks' => 0.9]);
    $this->expectException(RuleViolation::class);
    $this->asTenant(fn () => $svc->retake($this->item($ok['items'][0]), $this->owner));
});

test('result card pdf and http flow', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => 0.7]);
    foreach (['en', 'ur', 'bilingual'] as $lang) {
        $res = $this->actingAs($this->owner)->get('/marks/result-card/'.$fx['enrollment'].'?lang='.$lang)->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    $this->actingAs($this->owner)->postJson('/marks/items/'.$fx['items'][0].'/retake', [])->assertStatus(422);
    $this->actingAs($this->owner)->getJson('/certificates/settings/grading')->assertOk()->assertJsonPath('mode', 'marks')->assertJsonStructure(['programs', 'courses', 'components', 'gpa']);
    $this->actingAs($this->owner)->putJson('/certificates/settings/grading', ['mode' => 'gpa', 'programs' => [], 'courses' => [], 'components' => [], 'gpa' => ['A' => 3.9]])->assertOk()->assertJsonPath('mode', 'gpa')->assertJsonPath('gpa.A', 3.9);
    $this->actingAs($this->teacher())->putJson('/certificates/settings/grading', ['mode' => 'gpa', 'programs' => [], 'courses' => [], 'components' => [], 'gpa' => []])->assertForbidden();
});

test('result card says pending until every course has marks', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => 0.7, 'program' => 'DIT']);
    $overall = function () use ($fx) {
        $f = tempnam(sys_get_temp_dir(), 'rc');
        file_put_contents($f, $this->actingAs($this->owner)->get('/marks/result-card/'.$fx['enrollment'])->assertOk()->getContent());
        preg_match('/Overall result.*/', (string) shell_exec('pdftotext -layout '.escapeshellarg($f).' -'), $m);
        unlink($f);

        return $m[0] ?? '';
    };
    $this->assertStringContainsString('Pass', $overall());
    DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->delete();
    $this->assertStringNotContainsString('Pass', $overall());
    $this->assertStringContainsString('Pending', $overall());
});

test('certificate shows the grade in the programme mode', function () {
    $this->setting('assessment.grading_mode', 'passfail');
    $fx = $this->finishedEnrollment(opts: ['marks' => 0.8]);
    $issue = $this->asTenant(fn () => app(CertificateIssuer::class)->issue(Enrollment::query()->findOrFail($fx['enrollment']), 'classic_gold', 'en', false, $this->owner, null, null, ['result_mode' => 'table']));

    $this->assertSame('Pass', $issue->snapshot['grade']);
    $this->assertNull($issue->snapshot['percentage']);
    $this->assertNull($issue->snapshot['results'][0]['obtained']);
    $this->assertSame('Pass', $issue->snapshot['results'][0]['result']);
});

trait GradingTestHelpers
{
    private function setting(string $key, mixed $value): void
    {
        $this->asTenant(fn () => Setting::put($key, $value, 'assessment'));
    }

    private function item(string $id): EnrollmentItem
    {
        return $this->asTenant(fn () => EnrollmentItem::query()->with(['marks', 'course', 'enrollment'])->findOrFail($id));
    }
}
