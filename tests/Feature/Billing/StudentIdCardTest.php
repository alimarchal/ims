<?php

namespace Tests\Feature\Billing;

use App\Models\Academic\EnrollmentItem;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Students\Cards\CardSettings;
use App\Services\Students\Cards\StudentCards;
use App\Services\Students\CardToken;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

/** Student ID cards: 4 designs x colour / B&W x landscape / portrait, A4 sheets, validity from enrolments, public check, settings. */
class StudentIdCardTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
    }

    private static function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    private function enrolled(string $first = 'Ali'): Student
    {
        $s = $this->student(first: $first);
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));

        return $s;
    }

    public function test_every_design_colour_and_orientation_renders_a_front_and_a_back(): void
    {
        $s = $this->enrolled();
        $this->as($this->branchA, function () use ($s) {
            $base = CardSettings::for($this->company->id, $this->branchA->id);
            foreach (CardSettings::DESIGNS as $d) {
                foreach (CardSettings::COLORS as $c) {
                    foreach (CardSettings::ORIENTATIONS as $o) {
                        $pdf = app(StudentCards::class)->single($s, $base->with(['design' => $d, 'color' => $c, 'orientation' => $o, 'bleed' => $d === 'classic']));
                        $this->assertStringStartsWith('%PDF', $pdf);
                        $this->assertSame(2, self::pages($pdf), "{$d}/{$c}/{$o}");
                    }
                }
            }
            // ISO ID-1 page size (85.60 x 53.98 mm = 242.65 x 153.01 pt)
            $pdf = app(StudentCards::class)->single($s, $base->with(['design' => 'minimal']));
            $this->assertMatchesRegularExpression('#/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+242\.6\d*\s+153\.0\d*#', $pdf);
        });
    }

    public function test_a4_sheets_hold_10_landscape_or_9_portrait_cards_with_backs(): void
    {
        $students = collect(range(1, 12))->map(fn ($i) => $this->student(first: 'S'.$i));
        $this->as($this->branchA, function () use ($students) {
            $set = CardSettings::for($this->company->id, $this->branchA->id);
            $this->assertSame(4, self::pages(app(StudentCards::class)->sheet($students, $set)), '12 cards = 2 sheets, front + back each');
            $this->assertSame(4, self::pages(app(StudentCards::class)->sheet($students->take(10), $set->with(['orientation' => 'portrait']))), '10 portrait = 2 sheets');
            $this->assertSame(2, self::pages(app(StudentCards::class)->sheet($students->take(10), $set)));
        });

        $ids = $students->take(3)->map(fn ($s) => 'ids[]='.$s->id)->implode('&');
        $this->actingAs($this->cashier('receptionist'))->get('/students/cards?'.$ids.'&design=modern&color=bw')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_valid_until_is_the_last_course_end_plus_grace_and_status_follows(): void
    {
        $s = $this->enrolled();
        $last = $this->as($this->branchA, fn () => EnrollmentItem::query()->whereHas('enrollment', fn ($q) => $q->where('student_id', $s->id))->max('ends_on'));
        $this->as($this->branchA, function () use ($s, $last) {
            $v = StudentCards::validity($s, 7);
            $this->assertSame(\Carbon\CarbonImmutable::parse($last)->addDays(7)->toDateString(), $v['until']->toDateString());
            $this->assertSame('valid', $v['status']);
        });

        // concurrent programme ending later extends the card
        $p2 = $this->as($this->branchA, function () {
            $id = (string) \Illuminate\Support\Str::uuid7();
            DB::table('programs')->insert(['id' => $id, 'company_id' => $this->company->id, 'code' => 'ENG', 'name' => 'English', 'kind' => 'short_course', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('program_courses')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'company_id' => $this->company->id, 'program_id' => $id,
                'course_id' => DB::table('courses')->where('code', 'T2')->value('id'), 'sequence' => 1, 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['program_id' => $p2, 'joining_date' => '2027-06-01', 'slot_id' => $this->slots[1]->id]), $this->owner));
        $this->as($this->branchA, fn () => $this->assertGreaterThan(\Carbon\CarbonImmutable::parse($last), StudentCards::validity($s->fresh(), 0)['until']));

        $this->travelTo(now()->addYears(2));
        $this->as($this->branchA, fn () => $this->assertSame('expired', StudentCards::validity($s->fresh(), 0)['status']));
    }

    public function test_public_card_check_shows_no_personal_data(): void
    {
        $s = $this->enrolled('Zainab');
        $token = CardToken::make($s->id);
        $page = $this->get('/s/'.$token)->assertOk()->getContent();
        $this->assertStringContainsString('Valid student card', $page);
        $this->assertStringContainsString('Z. K.', $page);
        $this->assertStringContainsString('Test Program', $page);
        foreach (['Zainab', $s->admission_no, $s->id] as $pii) {
            $this->assertStringNotContainsString($pii, $page);
        }

        DB::table('students')->where('id', $s->id)->update(['status_id' => DB::table('student_statuses')->where('company_id', $this->company->id)->where('code', 'dropped')->value('id')]);
        $this->assertStringContainsString('EXPIRED', $this->get('/s/'.$token)->assertOk()->getContent());

        $this->get('/s/'.substr($token, 0, -1).'x')->assertNotFound();
        $this->get('/s/nonsense')->assertNotFound();
    }

    public function test_settings_institute_default_and_branch_override(): void
    {
        $values = CardSettings::defaults();
        $this->actingAs($this->cashier('receptionist'))->put('/students/cards/settings', $values)->assertForbidden();
        $this->actingAs($this->owner)->get('/students/cards/settings')->assertOk();
        $this->actingAs($this->owner)->put('/students/cards/settings', ['design' => 'modern', 'brand_color' => '#0A7D3B'] + $values)->assertRedirect();
        $this->actingAs($this->owner)->put('/students/cards/settings', ['design' => 'compact', 'branch_id' => $this->branchA->id] + $values)->assertRedirect();
        $this->actingAs($this->owner)->put('/students/cards/settings', ['design' => 'fancy'] + $values)->assertSessionHasErrors('design');

        Setting::flush();
        $this->assertSame('compact', CardSettings::for($this->company->id, $this->branchA->id)->design);
        $this->assertSame('modern', CardSettings::for($this->company->id, $this->branchB->id)->design);
        $this->assertSame('#0a7d3b', CardSettings::for($this->company->id, $this->branchB->id)->brand_color);
        $this->assertSame('minimal', CardSettings::for($this->company->id, $this->branchB->id)->with(['design' => 'minimal', 'brand_color' => '#ffffff'])->design);
        $this->assertSame('#0a7d3b', CardSettings::for($this->company->id, $this->branchB->id)->with(['brand_color' => '#ffffff'])->brand_color, 'print-time overrides are limited');
    }

    public function test_profile_card_pdf_accepts_print_time_choices(): void
    {
        $s = $this->enrolled();
        $pdf = $this->actingAs($this->cashier('receptionist'))->get("/students/{$s->id}/id-card.pdf?design=compact&color=bw&orientation=portrait")
            ->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $this->assertSame(2, self::pages($pdf));
    }
}
