<?php

namespace Tests\Feature\Core;

use App\Exceptions\TenantViolationException;
use App\Http\Middleware\ResolveTenant;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class CoreTestNote extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'core_test_notes';

    protected $guarded = [];
}

uses(TenantIsolationTestHelpers::class);

beforeEach(function () {
    // temporary: creating any other table would commit the test's transaction on MariaDB/MySQL
    Schema::create('core_test_notes', function (Blueprint $t) {
        $t->temporary();
        $t->uuid('id')->primary();
        $t->uuid('company_id');
        $t->uuid('branch_id');
        $t->text('body');
        $t->timestampsTz();
    });

    Route::middleware(['web', 'auth'])->get('/_test/notes', fn () => CoreTestNote::query()->orderBy('body')->pluck('body'));
    Route::middleware(['web', 'auth'])->get('/_test/raw-notes', fn () => DB::table('core_test_notes')->forCompany()->forBranch()->orderBy('body')->pluck('body'));

    $this->a = $this->institute('Alpha Institute', 'ALPHA');
    $this->a['b2'] = $this->branch($this->a['company'], 'B2');
    $this->b = $this->institute('Beta Institute', 'BETA');

    $tenant = app(CurrentTenant::class);
    $tenant->runAs($this->a['company']->id, $this->a['branch']->id, fn () => CoreTestNote::create(['body' => 'a-ho']));
    $tenant->runAs($this->a['company']->id, $this->a['b2']->id, fn () => CoreTestNote::create(['body' => 'a-b2']));
    $tenant->runAs($this->b['company']->id, $this->b['branch']->id, fn () => CoreTestNote::create(['body' => 'b-ho']));
});

test('no tenant context matches nothing', function () {
    $this->assertSame(0, CoreTestNote::query()->count());
    $this->assertSame(0, DB::table('core_test_notes')->forCompany()->count());
    $this->assertSame(3, app(CurrentTenant::class)->withoutTenancy(fn () => CoreTestNote::query()->count()));
});

test('branch locked user sees only own branch and cannot switch', function () {
    $receptionist = $this->staff($this->a['company'], ['receptionist'], [$this->a['branch']]);

    $this->actingAs($receptionist)->get('/_test/notes')->assertOk()->assertExactJson(['a-ho']);
    $this->actingAs($receptionist)->get('/_test/raw-notes')->assertOk()->assertExactJson(['a-ho']);

    $this->actingAs($receptionist)->post('/branch/switch', ['branch_id' => $this->a['b2']->id])->assertSessionHasErrors('branch_id');
    $this->actingAs($receptionist)->post('/branch/switch', ['branch_id' => null])->assertSessionHasErrors('branch_id');
    $this->actingAs($receptionist)->get('/_test/notes')->assertExactJson(['a-ho']);
});

test('a record page opens in the chosen branch, not only in the default branch', function () {
    // asked before any other request, as in a real page load: the branch must be known when {note} is looked up
    Route::middleware(['web', 'auth'])->get('/_test/notes/{note}', fn (CoreTestNote $note) => [$note->body]);
    [$own, $other, $foreign] = app(CurrentTenant::class)->withoutTenancy(fn () => array_map(
        fn (string $body) => CoreTestNote::query()->where('body', $body)->firstOrFail()->id, ['a-ho', 'a-b2', 'b-ho']));
    $owner = $this->a['owner'];
    $open = function (?string $branch, string $note, $user) {
        app()->forgetInstance(CurrentTenant::class);
        app()->forgetInstance(ResolveTenant::class);

        return $this->actingAs($user)->withSession(['current_branch_id' => $branch])->get('/_test/notes/'.$note);
    };

    $open($this->a['b2']->id, $other, $owner)->assertOk()->assertExactJson(['a-b2']);
    $open($this->a['b2']->id, $own, $owner)->assertNotFound();
    $open(null, $other, $owner)->assertOk();
    $open(null, $foreign, $owner)->assertNotFound();

    $receptionist = $this->staff($this->a['company'], ['receptionist'], [$this->a['branch']]);
    $open($this->a['b2']->id, $other, $receptionist)->assertNotFound();
    $open($this->a['branch']->id, $own, $receptionist)->assertOk();
    $open(null, $own, $this->staff($this->a['company'], ['receptionist'], []))->assertNotFound();
});

test('user without any branch sees no branch rows', function () {
    $orphan = $this->staff($this->a['company'], ['receptionist'], []);

    $this->actingAs($orphan)->get('/_test/notes')->assertOk()->assertExactJson([]);
    $this->actingAs($orphan)->get('/_test/raw-notes')->assertOk()->assertExactJson([]);
});

test('view all user can switch to all branches but never another company', function () {
    $owner = $this->a['owner'];

    $this->actingAs($owner)->get('/_test/notes')->assertExactJson(['a-ho']);
    $this->actingAs($owner)->post('/branch/switch', ['branch_id' => $this->a['b2']->id])->assertRedirect();
    $this->actingAs($owner)->get('/_test/notes')->assertExactJson(['a-b2']);
    $this->actingAs($owner)->post('/branch/switch', ['branch_id' => null])->assertRedirect();
    $this->actingAs($owner)->get('/_test/notes')->assertExactJson(['a-b2', 'a-ho']);
    $this->actingAs($owner)->get('/_test/raw-notes')->assertExactJson(['a-b2', 'a-ho']);

    $this->actingAs($owner)->post('/branch/switch', ['branch_id' => $this->b['branch']->id])->assertSessionHasErrors('branch_id');
});

test('direct urls to other company records are 404', function () {
    $owner = $this->a['owner'];

    $this->actingAs($owner)->get('/admin/branches/'.$this->b['branch']->id.'/edit')->assertNotFound();
    $this->actingAs($owner)->get('/admin/users/'.$this->b['owner']->uuid)->assertNotFound();
    $this->actingAs($owner)->put('/admin/users/'.$this->b['owner']->uuid, ['name' => 'x', 'email' => 'x@example.test'])->assertNotFound();

    $this->actingAs($owner)->get('/admin/branches')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Admin/Branches/Index')
        ->has('branches', 2)
        ->where('branches.0.code', 'HO'));
});

test('branch manager cannot open users of other branches', function () {
    $manager = $this->staff($this->a['company'], ['branch_manager'], [$this->a['b2']]);
    $hoClerk = $this->staff($this->a['company'], ['receptionist'], [$this->a['branch']]);
    $b2Clerk = $this->staff($this->a['company'], ['receptionist'], [$this->a['b2']]);

    $this->actingAs($manager)->get('/admin/users/'.$hoClerk->uuid)->assertNotFound();
    $this->actingAs($manager)->get('/admin/users/'.$b2Clerk->uuid)->assertOk();
    $this->actingAs($manager)->get('/admin/branches/'.$this->a['branch']->id.'/edit')->assertForbidden(); // no branches.update at all
});

test('writes into another company are rejected', function () {
    $this->expectException(TenantViolationException::class);

    app(CurrentTenant::class)->runAs($this->a['company']->id, $this->a['branch']->id,
        fn () => CoreTestNote::create(['body' => 'x', 'company_id' => $this->b['company']->id, 'branch_id' => $this->b['branch']->id]));
});

trait TenantIsolationTestHelpers
{
    private array $a;

    private array $b;
}
