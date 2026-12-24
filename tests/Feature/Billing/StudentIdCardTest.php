<?php

namespace Tests\Feature\Billing;

use App\Models\Academic\EnrollmentItem;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Students\Cards\CardFace;
use App\Services\Students\Cards\CardSettings;
use App\Services\Students\Cards\CardText;
use App\Services\Students\Cards\StudentCards;
use App\Services\Students\CardToken;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(StudentIdCardTestHelpers::class);

/** Student ID cards: 4 designs x colour / B&W x landscape / portrait, A4 sheets, validity from enrolments, public check, settings. */
beforeEach(function () {
    DefaultRoles::sync();
});

test('every design colour and orientation renders a front and a back', function () {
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
});

test('a4 sheets hold 10 landscape or 9 portrait cards with backs', function () {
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
});

test('valid until is the last course end plus grace and status follows', function () {
    $s = $this->enrolled();
    $last = $this->as($this->branchA, fn () => EnrollmentItem::query()->whereHas('enrollment', fn ($q) => $q->where('student_id', $s->id))->max('ends_on'));
    $this->as($this->branchA, function () use ($s, $last) {
        $v = StudentCards::validity($s, 7);
        $this->assertSame(CarbonImmutable::parse($last)->addDays(7)->toDateString(), $v['until']->toDateString());
        $this->assertSame('valid', $v['status']);
    });

    // concurrent programme ending later extends the card
    $p2 = $this->as($this->branchA, function () {
        $id = (string) Str::uuid7();
        DB::table('programs')->insert(['id' => $id, 'company_id' => $this->company->id, 'code' => 'ENG', 'name' => 'English', 'kind' => 'short_course', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('program_courses')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'program_id' => $id,
            'course_id' => DB::table('courses')->where('code', 'T2')->value('id'), 'sequence' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    });
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['program_id' => $p2, 'joining_date' => '2027-06-01', 'slot_id' => $this->slots[1]->id]), $this->owner));
    $this->as($this->branchA, fn () => $this->assertGreaterThan(CarbonImmutable::parse($last), StudentCards::validity($s->fresh(), 0)['until']));

    $this->travelTo(now()->addYears(2));
    $this->as($this->branchA, fn () => $this->assertSame('expired', StudentCards::validity($s->fresh(), 0)['status']));
});

test('public card check shows no personal data', function () {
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

    $this->get('/s/'.substr($token, 0, -1).(str_ends_with($token, 'x') ? 'y' : 'x'))->assertNotFound();
    $this->get('/s/nonsense')->assertNotFound();
});

test('settings institute default and branch override', function () {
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
});

test('profile card pdf accepts print time choices', function () {
    $s = $this->enrolled();
    $pdf = $this->actingAs($this->cashier('receptionist'))->get("/students/{$s->id}/id-card.pdf?design=compact&color=bw&orientation=portrait")
        ->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
    $this->assertSame(2, self::pages($pdf));
});

test('long urdu and photoless cards stay inside the card and no text overlaps', function () {
    $this->as($this->branchA, function () {
        $svc = app(StudentCards::class);
        foreach (CardSettings::DESIGNS as $d) {
            foreach (CardSettings::ORIENTATIONS as $o) {
                foreach ([true, false] as $back) {
                    foreach (['photo', 'plain', 'urdu'] as $kind) {
                        $set = CardSettings::from(['design' => $d, 'orientation' => $o, 'back' => $back] + CardSettings::defaults());
                        $card = $svc->sample($set, $kind, $this->company->id, $this->branchA->id);
                        foreach ($back ? ['front', 'back'] : ['front'] as $side) {
                            self::assertTidy(CardFace::render($card, $set, $side, 0, 0), CardFace::size($set), "{$d}/{$o}/{$kind}/{$side}/".(int) $back);
                        }
                    }
                }
            }
        }
    });
});

test('a card without a photo or logo shows the initials and the institute name', function () {
    $s = $this->enrolled('Zainab');
    $this->as($this->branchA, function () use ($s) {
        $set = CardSettings::from(['show_name' => false] + CardSettings::defaults());
        $card = app(StudentCards::class)->card($s, $set);
        $this->assertNull($card['photo']);
        $this->assertSame('ZK', $card['initials']);
        $html = strip_tags(CardFace::render($card, $set, 'front', 0, 0), '<div>');
        $this->assertStringContainsString('>ZK<', $html);
        $this->assertStringContainsString($this->company->name, html_entity_decode($html));
    });
});

test('fields can be switched off and a one sided card carries the qr on the front', function () {
    $s = $this->enrolled();
    DB::table('students')->where('id', $s->id)->update(['cnic' => '8210112345671', 'address' => 'House 9, Test Road']);
    $this->as($this->branchA, function () use ($s) {
        $all = CardSettings::from(CardSettings::defaults());
        $card = app(StudentCards::class)->card($s->fresh(), $all);
        $this->assertStringContainsString('82101-1234567-1', CardFace::render($card, $all, 'back', 0, 0));
        $this->assertStringNotContainsString('82101', base64_decode(substr($card['qr'], 26)));
        $none = CardSettings::from(['fields' => []] + CardSettings::defaults());
        $back = CardFace::render($card, $none, 'back', 0, 0);
        $this->assertStringNotContainsString('82101', $back);
        $this->assertStringNotContainsString('Test Road', $back);

        $one = CardSettings::from(['back' => false] + CardSettings::defaults());
        $this->assertStringContainsString($card['qr'], CardFace::render($card, $one, 'front', 0, 0));
        $this->assertStringNotContainsString($card['qr'], CardFace::render($card, $all, 'front', 0, 0));
        $this->assertSame(1, self::pages(app(StudentCards::class)->single($s, $one)));
        $this->assertSame(1, self::pages(app(StudentCards::class)->sheet(collect([$s]), $one)));
    });
});

test('the back of every card lies behind its front when the sheet is flipped on the long edge', function () {
    $students = collect(['Asad', 'Bilal', 'Cyra'])->map(fn ($n) => $this->student(first: $n));
    $this->as($this->branchA, function () use ($students) {
        foreach (CardSettings::ORIENTATIONS as $o) {
            $set = CardSettings::from(['orientation' => $o] + CardSettings::defaults());
            $svc = app(StudentCards::class);
            [$front, $back] = $svc->sheetPages($students, $set);
            [$w] = CardFace::size($set);
            foreach ($students as $s) {
                $card = $svc->card($s, $set);
                [$fx, $fy] = self::at($front, '>'.$card['initials'].'<');
                [$bx, $by] = self::at($back, $card['qr']);
                $cell = fn (float $x) => (int) floor($x / ($w + 3)); // column on the page, margins are smaller than a card
                $cols = $o === 'portrait' ? 3 : 2;
                $this->assertSame($cols - 1 - $cell($fx - (210 - $cols * ($w + 3) + 3) / 2), $cell($bx - (210 - $cols * ($w + 3) + 3) / 2), "{$o} {$s->first_name}");
                $this->assertSame((int) floor($fy / 60), (int) floor($by / 60));
            }
        }
        $pdf = app(StudentCards::class)->sheet($students, CardSettings::from(CardSettings::defaults()));
        $this->assertStringContainsString('/DuplexFlipLongEdge', $pdf);
        $this->assertStringContainsString('/PrintScaling /None', $pdf);
    });
});

test('live preview renders unsaved settings and needs the settings permission', function () {
    $values = ['design' => 'modern', 'orientation' => 'portrait', 'sample' => 'plain'] + CardSettings::defaults();
    $this->actingAs($this->cashier('receptionist'))->postJson('/students/cards/settings/preview', $values)->assertForbidden();
    $res = $this->actingAs($this->owner)->postJson('/students/cards/settings/preview', $values)->assertOk()->assertJsonCount(2, 'sides')->json();
    $this->assertSame([53.98, 85.6], $res['size']);
    $this->assertStringContainsString('Siddiqui', $res['sides'][0]);
    $this->postJson('/students/cards/settings/preview', ['brand_color' => 'red"><script>'] + $values)->assertUnprocessable();
    $this->postJson('/students/cards/settings/preview', ['fields' => ['password']] + $values)->assertUnprocessable();
    $this->postJson('/students/cards/settings/preview', ['branch_id' => (string) Str::uuid()] + $values)->assertNotFound();
    $this->assertSame('classic', CardSettings::for($this->company->id, null)->design, 'a preview saves nothing');
});

test('reset removes the branch values first and then the institute values', function () {
    $this->actingAs($this->owner)->put('/students/cards/settings', ['design' => 'modern'] + CardSettings::defaults())->assertSessionHasNoErrors();
    $this->put('/students/cards/settings', ['design' => 'compact', 'branch_id' => $this->branchA->id] + CardSettings::defaults())->assertSessionHasNoErrors();
    $this->actingAs($this->cashier('receptionist'))->delete('/students/cards/settings')->assertForbidden();
    $this->actingAs($this->owner)->delete('/students/cards/settings', ['branch_id' => $this->branchA->id])->assertRedirect();
    $this->assertSame('modern', CardSettings::for($this->company->id, $this->branchA->id)->design);
    $this->delete('/students/cards/settings')->assertRedirect();
    $this->assertSame('classic', CardSettings::for($this->company->id, $this->branchA->id)->design);
});

test('a card of a student of another branch cannot be printed', function () {
    $other = $this->student($this->branchB, 'Omar');
    $clerk = $this->cashier('receptionist');
    $this->actingAs($clerk)->get("/students/{$other->id}/id-card.pdf")->assertNotFound();
    $this->actingAs($clerk)->get('/students/cards?ids[]='.$other->id)->assertNotFound();
});

trait StudentIdCardTestHelpers
{
    /** Position (mm) of the box that holds $needle. @return array{0: float, 1: float} */
    private static function at(string $html, string $needle): array
    {
        $before = substr($html, 0, (int) strpos($html, $needle));
        preg_match('/left: ([\d.]+)mm; top: ([\d.]+)mm/', substr($before, (int) strrpos($before, 'position: absolute')), $m);

        return [(float) $m[1], (float) $m[2]];
    }

    /** Every line of text is at least 5.5 pt, inside the 2 mm safe edge and clear of every other line. @param array{0: float, 1: float} $size */
    private static function assertTidy(string $html, array $size, string $what): void
    {
        preg_match_all('/<div[^>]*left: ([\d.]+)mm; top: ([\d.]+)mm; width: ([\d.]+)mm; white-space: nowrap; font-family: (\w+); font-size: ([\d.]+)pt; line-height: ([\d.]+)mm; text-align: (\w+);([^>]*)>([^<]*)</u', $html, $rows, PREG_SET_ORDER);
        self::assertNotEmpty($rows, $what);
        $boxes = [];
        foreach ($rows as [, $x, $y, $w, $font, $pt, $h, $align, $rest, $text]) {
            $text = html_entity_decode($text, ENT_QUOTES);
            $pt = $font === 'urdu' ? $pt / 1.3 : (float) $pt;
            $tw = CardText::width($text, $pt, str_contains($rest, 'bold'));
            self::assertGreaterThanOrEqual(5.49, $pt, "{$what}: {$text}");
            self::assertLessThanOrEqual($w + 0.3, $tw, "{$what}: {$text}");
            self::assertStringNotContainsString('…', $text, $what);
            $left = $x + ['left' => 0, 'center' => ($w - $tw) / 2, 'right' => $w - $tw][$align];
            $box = [$left, (float) $y, $left + $tw, $y + $h, $text];
            self::assertTrue($box[0] >= 1.7 && $box[1] >= 2 && $box[2] <= $size[0] - 1.7 && $box[3] <= $size[1] - 1, "{$what}: {$text} is too close to the edge");
            foreach ($boxes as $b) {
                self::assertFalse($box[0] < $b[2] && $b[0] < $box[2] && $box[1] < $b[3] - 0.25 && $b[1] < $box[3] - 0.25, "{$what}: \"{$text}\" overlaps \"{$b[4]}\"");
            }
            $boxes[] = $box;
        }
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
}
