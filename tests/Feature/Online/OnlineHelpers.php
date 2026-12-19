<?php

namespace Tests\Feature\Online;

use App\Models\Branch;
use App\Models\Company;
use App\Services\Online\OnlineSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Builds an institute with public pages switched on and a campaign link; fetches form tokens the way a browser does. */
trait OnlineHelpers
{
    /** @return array{company: Company, branch: Branch, link: string} */
    protected function onlineInstitute(string $name = 'Online Institute', array $config = []): array
    {
        $i = $this->setupInstitute($name);
        $this->enable($i['company'], $i['branch'], $config);
        $code = $this->makeLink($i['company'], $i['branch']);

        return $i + ['link' => $code];
    }

    /** @param array<string, mixed> $config */
    protected function enable(Company $c, Branch $b, array $config = []): void
    {
        $hours = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], ['08:00', '20:00']);
        OnlineSettings::save($c->id, $b->id, $config + ['register' => true, 'book' => true, 'courses' => true, 'hours' => $hours, 'min_notice_hours' => 0,
            'fields' => ['cnic' => true, 'photo' => true]]);
    }

    protected function makeLink(Company $c, ?Branch $b, string $page = 'register', array $extra = []): string
    {
        $code = 'T'.Str::random(7);
        $code = preg_replace('/[^A-Za-z0-9]/', 'x', $code);
        DB::table('online_links')->insert($extra + ['id' => (string) Str::uuid7(), 'company_id' => $c->id, 'branch_id' => $b?->id, 'code' => $code, 'name' => 'Test link',
            'page' => $page, 'channel' => 'facebook', 'utm_campaign' => 'summer', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $code;
    }

    /** Opens the page (like a visitor), returns its props, and waits past the time trap. */
    protected function props(string $url): array
    {
        $res = $this->get($url);
        $res->assertOk();
        $props = $res->viewData('page')['props'];
        $this->travel(5)->seconds();

        return $props;
    }

    /** @param array<string, mixed> $over */
    protected function register(string $code, array $over = [], ?string $token = null): TestResponse
    {
        $token ??= $this->props("/j/{$code}/register")['form_token'];

        return $this->post("/j/{$code}/register", $over + [
            'name' => 'Ayesha Khan', 'father_name' => 'Imran Khan', 'gender' => 'female', 'mobile' => '0300-1234567', 'whatsapp_opt_in' => '1',
            'cnic' => '', 'email' => 'ayesha@example.test', 'city' => 'Muzaffarabad', 'consent' => '1', 'website' => '', 'form_token' => $token, 'locale' => 'en',
        ]);
    }

    protected function flushLimits(): void
    {
        app('cache')->store()->flush();
    }
}
