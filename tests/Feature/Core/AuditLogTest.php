<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditVocabulary;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(AuditLogTestHelpers::class);

/** Audit log screen: sentences, filters, isolation, secrets, CSV. */
test('every event the program writes has a sentence', function () {
    $unknown = [];
    foreach (File::allFiles(app_path()) as $file) {
        preg_match_all("/->log\\((?:\\$\\w+ \\? )?'([a-z_]+\\.[a-z_.]+)'(?: : '([a-z_]+\\.[a-z_.]+)')?/", $file->getContents(), $m);
        foreach (array_filter([...$m[1], ...$m[2]]) as $event) {
            if (! AuditVocabulary::isKnown($event)) {
                $unknown[] = $event.' ('.$file->getRelativePathname().')';
            }
        }
    }

    $this->assertSame([], array_values(array_unique($unknown)), 'add these to App\Services\Audit\AuditVocabulary');
    $this->assertSame('Ayesha changed the fee type Tuition', AuditVocabulary::sentence('fee_type.updated', 'Ayesha', 'Tuition')['en']);
    $this->assertSame('Ayesha moved the advance of a student to another branch RCT-1', AuditVocabulary::sentence('payment.advance_moved', 'Ayesha', 'RCT-1')['en']);
    $this->assertStringContainsString('نے', AuditVocabulary::sentence('fee_type.updated', 'عائشہ', 'Tuition')['ur']);
});

test('entries show the change before and after with a link to the record', function () {
    $i = $this->institute();
    $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
    $this->write($i['owner'], 'user.updated', $clerk, ['old' => ['name' => 'Old Name', 'password' => 'hunter-one'], 'new' => ['name' => 'New Name', 'password' => 'hunter-two']]);

    $this->actingAs($i['owner'])->get('/admin/audit?filter[action]=updated&filter[area]=access')->assertOk()->assertInertia(fn ($p) => $p
        ->component('Admin/Audit/Index')->has('entries.data', 1)
        ->where('entries.data.0.record.href', '/admin/users/'.$clerk->uuid)
        ->where('entries.data.0.changes.0.old', 'Old Name')->where('entries.data.0.changes.0.new', 'New Name')
        ->has('tiles.today')->has('options.users'));
    $this->assertStringNotContainsString('hunter-two', $this->actingAs($i['owner'])->get('/admin/audit')->getContent());
});

test('filters narrow the list', function () {
    $i = $this->institute();
    DB::table('activity_log')->where('company_id', $i['company']->id)->delete();
    $this->write($i['owner'], 'payment.voided', null, ['number' => 'R-77', 'reason' => 'typed twice']);
    $this->write($i['owner'], 'course.created', null, ['name' => 'Typing']);

    $count = fn (string $query) => $this->actingAs($i['owner'])->get('/admin/audit?'.$query)->assertOk()->viewData('page')['props']['entries']['meta']['total'];
    $this->assertSame(2, $count(''));
    $this->assertSame(1, $count('filter[q]=typed twice'));
    $this->assertSame(1, $count('filter[sensitive]=1'));
    $this->assertSame(1, $count('filter[area]=academics'));
    $this->assertSame(2, $count('filter[user]='.$i['owner']->uuid));
    $this->assertSame(0, $count('filter[to]=2020-01-01'));
    $this->assertSame(2, $count('filter[from]=2020-01-01'));
    $this->assertSame(0, $count('filter[branch]=nonsense'));
});

test('another institute and other branches stay hidden', function () {
    $a = $this->institute('Alpha');
    $b = $this->institute('Beta');
    $north = $this->branch($a['company'], 'NO');
    DB::table('activity_log')->delete();
    $this->write($b['owner'], 'course.created', null, ['name' => 'Beta course']);
    $this->write($a['owner'], 'branch.updated', $north, ['name' => 'North']);

    // sees the log of the head office only
    $auditor = $this->staff($a['company'], ['receptionist'], [$a['branch']]);
    $auditor->givePermissionTo('audit.view');

    $this->assertStringNotContainsString('Beta course', $this->actingAs($a['owner'])->get('/admin/audit')->assertOk()->getContent());
    $this->assertStringNotContainsString('branch.updated', $this->actingAs($auditor)->get('/admin/audit')->assertOk()->getContent());
    $csv = $this->actingAs($auditor)->get('/admin/audit/export')->assertOk()->streamedContent();
    $this->assertStringNotContainsString('North', $csv);
    $this->assertStringNotContainsString('Beta course', $csv);
});

test('the csv export cannot run formulas and is logged', function () {
    $i = $this->institute();
    $evil = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
    $evil->forceFill(['name' => '=HYPERLINK("http://x")'])->save();
    $this->write($evil, 'course.created', null, ['name' => 'X']);

    $csv = $this->actingAs($i['owner'])->get('/admin/audit/export')->assertOk()->streamedContent();
    $this->assertStringContainsString("'=HYPERLINK", $csv);
    $this->assertSame(1, DB::table('activity_log')->where('company_id', $i['company']->id)->where('event', 'audit.exported')->count());
    $this->actingAs($this->staff($i['company'], ['receptionist'], [$i['branch']]))->get('/admin/audit/export')->assertForbidden();
});

trait AuditLogTestHelpers
{
    private function write(User $by, string $event, $subject, array $properties): void
    {
        $this->actingAs($by);
        app(CurrentTenant::class)->runAs($by->company_id, null, fn () => app(AuditLogger::class)->log($event, $subject, $properties));
        // the entry must belong to this person whatever the tenant context resolved
        DB::table('activity_log')->orderByDesc('id')->limit(1)->update(['causer_type' => $by->getMorphClass(), 'causer_id' => (string) $by->id]);
    }
}
