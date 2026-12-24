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

    $this->put('/admin/settings', ['branch_id' => '', 'values' => $this->values(['billing.manual_discount_max_percent' => 101])])->assertSessionHasErrors(['values.billing.manual_discount_max_percent' => 'The Highest manual discount (%) field must be between 0 and 100.']);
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

test('required two-factor sign-in keeps every other page closed until it is set up', function () {
    $i = $this->institute();
    $this->actingAs($i['owner'])->get('/admin/users')->assertOk();

    Setting::put('security.two_factor_required', true, companyId: $i['company']->id);
    $this->get('/admin/users')->assertRedirect('/settings/two-factor');
    $this->getJson('/admin/users')->assertForbidden()->assertJsonPath('reason', 'two_factor_required');
    $this->get('/settings/two-factor')->assertOk()->assertInertia(fn ($p) => $p->where('required', true));
    $this->post('/account/two-factor')->assertRedirect('/settings/two-factor');

    $i['owner']->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
    $this->get('/admin/users')->assertOk();
});

test('a new user starts with the language of the institute', function () {
    $i = $this->institute();
    Setting::put('locale.default_language', 'ur', companyId: $i['company']->id);

    $this->actingAs($i['owner'])->get('/admin/users/create')->assertInertia(fn ($p) => $p->where('default_locale', 'ur'));
});

test('the web address of the institute may be typed without https', function () {
    $i = $this->institute();
    $this->actingAs($i['owner'])->post('/admin/company', ['name' => 'Institute', 'website' => 'www.example.com'])->assertSessionHasNoErrors();
    $this->assertSame('https://www.example.com', $i['company']->fresh()->website);
});

test('the branch form keeps the shared branch of the menu', function () {
    $i = $this->institute();
    $this->actingAs($i['owner']);

    $this->get('/admin/branches/create')->assertInertia(fn ($p) => $p->where('record', null)->has('branch.accessible'));
    $this->get('/admin/branches/'.$i['branch']->id.'/edit')->assertInertia(fn ($p) => $p->where('record.id', $i['branch']->id)->has('branch.accessible'));
});

test('off, on and off again within seconds all count, a double click counts once', function () {
    config(['ims.security.duplicate_window' => 15]);
    $i = $this->institute();
    $this->actingAs($i['owner']);
    $save = fn (bool $on) => $this->put('/admin/settings', ['branch_id' => '', 'values' => ['billing.manual_discount_enabled' => $on]]);
    $now = fn () => Setting::lookup('billing.manual_discount_enabled', true, $i['company']->id);

    foreach ([false, true, false] as $on) {
        $save($on)->assertHeaderMissing('X-Idempotent-Replay');
        $this->assertSame($on, $now());
    }
    $save(false)->assertHeader('X-Idempotent-Replay', '1');
});

test('messages name the fields in plain words', function () {
    $i = $this->institute();
    $this->actingAs($i['owner'])->post('/admin/roles', [])->assertSessionHasErrors(['label_en' => 'The name field is required.']);
});

test('a role cannot be renamed to a name that is in use', function () {
    $i = $this->institute();
    $this->actingAs($i['owner'])->post('/admin/roles', ['label_en' => 'Helper']);
    $role = DB::table('roles')->where('label_en', 'Helper')->value('name');

    $this->put("/admin/roles/{$role}", ['label_en' => 'accountant'])->assertSessionHasErrors('label_en');
    $this->put("/admin/roles/{$role}", ['label_en' => 'Helper', 'label_ur' => 'مددگار'])->assertSessionHasNoErrors();
});

trait GeneralSettingsTestHelpers
{
    private function values(array $changed): array
    {
        return $changed + config('ims.defaults.settings');
    }
}
