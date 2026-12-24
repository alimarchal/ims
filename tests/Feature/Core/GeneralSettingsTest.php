<?php

namespace Tests\Feature\Core;

use App\Models\Platform\Setting;
use Illuminate\Support\Facades\DB;

uses(GeneralSettingsTestHelpers::class);

test('manual discount settings are saved and validated', function () {
    $i = $this->institute();
    $this->actingAs($i['owner']);

    $this->put('/admin/settings', ['branch_id' => '', 'values' => $this->values(['billing.manual_discount_enabled' => false, 'billing.manual_discount_max_percent' => 15])])->assertSessionHasNoErrors();
    $this->assertFalse(Setting::lookup('billing.manual_discount_enabled', true, $i['company']->id));
    $this->assertSame(15, Setting::lookup('billing.manual_discount_max_percent', 100, $i['company']->id));

    $this->put('/admin/settings', ['branch_id' => '', 'values' => $this->values(['billing.manual_discount_max_percent' => 101])])->assertSessionHasErrors();
});

test('a branch only stores what differs from the institute', function () {
    $i = $this->institute();
    $b = $i['branch']->id;
    $own = fn () => DB::table('settings')->where('company_id', $i['company']->id)->where('branch_id', $b)->pluck('key')->all();
    $this->actingAs($i['owner']);

    $this->put('/admin/settings', ['branch_id' => $b, 'values' => $this->values(['calendar.weekly_off_days' => [5]])])->assertSessionHasNoErrors();
    $this->assertSame(['calendar.weekly_off_days'], $own());

    $this->put('/admin/settings', ['branch_id' => $b, 'values' => $this->values([])])->assertSessionHasNoErrors();
    $this->assertSame([], $own());
});

test('the settings hub opens for anyone with one of its areas', function () {
    $i = $this->institute();

    $this->actingAs($i['owner'])->get('/admin/setup')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Settings/Index'));
    $this->actingAs($this->staff($i['company'], ['receptionist'], [$i['branch']]))->get('/admin/setup')->assertForbidden();
});

trait GeneralSettingsTestHelpers
{
    private function values(array $changed): array
    {
        return $changed + config('ims.defaults.settings');
    }
}
