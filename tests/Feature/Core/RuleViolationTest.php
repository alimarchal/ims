<?php

namespace Tests\Feature\Core;

use App\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Route;

class RuleViolationTest extends CoreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_test/rule', fn () => throw new RuleViolation('seat_full', 'The 10:00 slot is full.'));
    }

    public function test_json_gets_422_with_reason(): void
    {
        $this->postJson('/_test/rule')->assertStatus(422)->assertExactJson(['message' => 'The 10:00 slot is full.', 'reason' => 'seat_full']);
    }

    public function test_inertia_and_browser_get_flash_rule(): void
    {
        $this->from('/somewhere')->post('/_test/rule', [], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertRedirect('/somewhere')
            ->assertSessionHas('rule', ['reason' => 'seat_full', 'message' => 'The 10:00 slot is full.']);
    }

    public function test_rule_is_shared_to_the_next_page(): void
    {
        $i = $this->institute();

        $this->actingAs($i['owner'])->from('/admin/branches')
            ->put('/admin/branches/'.$i['branch']->id, ['code' => 'HO', 'name' => 'Head Office', 'is_active' => false])
            ->assertSessionHas('rule.reason', 'main_branch_inactive');

        $this->actingAs($i['owner'])->withSession(['rule' => ['reason' => 'main_branch_inactive', 'message' => 'x']])
            ->get('/admin/branches')->assertInertia(fn ($p) => $p->where('flash.rule.reason', 'main_branch_inactive'));
    }
}
