<?php

namespace Tests\Feature\Core;

use App\Exceptions\TenantViolationException;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class CoreTestNote extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'core_test_notes';

    protected $guarded = [];
}

class TenantIsolationTest extends CoreTestCase
{
    private array $a;

    private array $b;

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('CREATE TABLE core_test_notes (id uuid PRIMARY KEY, company_id uuid NOT NULL, branch_id uuid NOT NULL, body text NOT NULL,
            created_at timestamptz, updated_at timestamptz, FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id))');

        Route::middleware(['web', 'auth'])->get('/_test/notes', fn () => CoreTestNote::query()->orderBy('body')->pluck('body'));
        Route::middleware(['web', 'auth'])->get('/_test/raw-notes', fn () => DB::table('core_test_notes')->forCompany()->forBranch()->orderBy('body')->pluck('body'));

        $this->a = $this->institute('Alpha Institute', 'ALPHA');
        $this->a['b2'] = $this->branch($this->a['company'], 'B2');
        $this->b = $this->institute('Beta Institute', 'BETA');

        $tenant = app(CurrentTenant::class);
        $tenant->runAs($this->a['company']->id, $this->a['branch']->id, fn () => CoreTestNote::create(['body' => 'a-ho']));
        $tenant->runAs($this->a['company']->id, $this->a['b2']->id, fn () => CoreTestNote::create(['body' => 'a-b2']));
        $tenant->runAs($this->b['company']->id, $this->b['branch']->id, fn () => CoreTestNote::create(['body' => 'b-ho']));
    }

    public function test_no_tenant_context_matches_nothing(): void
    {
        $this->assertSame(0, CoreTestNote::query()->count());
        $this->assertSame(0, DB::table('core_test_notes')->forCompany()->count());
        $this->assertSame(3, app(CurrentTenant::class)->withoutTenancy(fn () => CoreTestNote::query()->count()));
    }

    public function test_branch_locked_user_sees_only_own_branch_and_cannot_switch(): void
    {
        $receptionist = $this->staff($this->a['company'], ['receptionist'], [$this->a['branch']]);

        $this->actingAs($receptionist)->get('/_test/notes')->assertOk()->assertExactJson(['a-ho']);
        $this->actingAs($receptionist)->get('/_test/raw-notes')->assertOk()->assertExactJson(['a-ho']);

        $this->actingAs($receptionist)->post('/branch/switch', ['branch_id' => $this->a['b2']->id])->assertSessionHasErrors('branch_id');
        $this->actingAs($receptionist)->post('/branch/switch', ['branch_id' => null])->assertSessionHasErrors('branch_id');
        $this->actingAs($receptionist)->get('/_test/notes')->assertExactJson(['a-ho']);
    }

    public function test_user_without_any_branch_sees_no_branch_rows(): void
    {
        $orphan = $this->staff($this->a['company'], ['receptionist'], []);

        $this->actingAs($orphan)->get('/_test/notes')->assertOk()->assertExactJson([]);
        $this->actingAs($orphan)->get('/_test/raw-notes')->assertOk()->assertExactJson([]);
    }

    public function test_view_all_user_can_switch_to_all_branches_but_never_another_company(): void
    {
        $owner = $this->a['owner'];

        $this->actingAs($owner)->get('/_test/notes')->assertExactJson(['a-ho']);
        $this->actingAs($owner)->post('/branch/switch', ['branch_id' => $this->a['b2']->id])->assertRedirect();
        $this->actingAs($owner)->get('/_test/notes')->assertExactJson(['a-b2']);
        $this->actingAs($owner)->post('/branch/switch', ['branch_id' => null])->assertRedirect();
        $this->actingAs($owner)->get('/_test/notes')->assertExactJson(['a-b2', 'a-ho']);
        $this->actingAs($owner)->get('/_test/raw-notes')->assertExactJson(['a-b2', 'a-ho']);

        $this->actingAs($owner)->post('/branch/switch', ['branch_id' => $this->b['branch']->id])->assertSessionHasErrors('branch_id');
    }

    public function test_direct_urls_to_other_company_records_are_404(): void
    {
        $owner = $this->a['owner'];

        $this->actingAs($owner)->get('/admin/branches/'.$this->b['branch']->id.'/edit')->assertNotFound();
        $this->actingAs($owner)->get('/admin/users/'.$this->b['owner']->uuid)->assertNotFound();
        $this->actingAs($owner)->put('/admin/users/'.$this->b['owner']->uuid, ['name' => 'x', 'email' => 'x@example.test'])->assertNotFound();

        $this->actingAs($owner)->get('/admin/branches')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Admin/Branches/Index')
            ->has('branches', 2)
            ->where('branches.0.code', 'HO'));
    }

    public function test_branch_manager_cannot_open_users_of_other_branches(): void
    {
        $manager = $this->staff($this->a['company'], ['branch_manager'], [$this->a['b2']]);
        $hoClerk = $this->staff($this->a['company'], ['receptionist'], [$this->a['branch']]);
        $b2Clerk = $this->staff($this->a['company'], ['receptionist'], [$this->a['b2']]);

        $this->actingAs($manager)->get('/admin/users/'.$hoClerk->uuid)->assertNotFound();
        $this->actingAs($manager)->get('/admin/users/'.$b2Clerk->uuid)->assertOk();
        $this->actingAs($manager)->get('/admin/branches/'.$this->a['branch']->id.'/edit')->assertForbidden(); // no branches.update at all
    }

    public function test_writes_into_another_company_are_rejected(): void
    {
        $this->expectException(TenantViolationException::class);

        app(CurrentTenant::class)->runAs($this->a['company']->id, $this->a['branch']->id,
            fn () => CoreTestNote::create(['body' => 'x', 'company_id' => $this->b['company']->id, 'branch_id' => $this->b['branch']->id]));
    }
}
