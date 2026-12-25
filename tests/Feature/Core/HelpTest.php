<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/** The help inside the app (resources/help, built by scripts/guide/build_help.py from docs/guides). */
$help = fn (string $lang): array => json_decode(File::get(resource_path("help/{$lang}.json")), true, flags: JSON_THROW_ON_ERROR);

/** Screens without the app's top bar: sign-in, the public pages, errors, a developer page. */
const PAGES_WITHOUT_HELP = ['Auth/Login', 'Auth/ForgotPassword', 'Auth/ResetPassword', 'Auth/TwoFactorChallenge', 'Errors/Error', 'UiKit/Index'];

test('every screen has a help topic in both languages', function () use ($help) {
    $code = collect([...File::allFiles(app_path()), ...File::allFiles(base_path('routes'))])->map(fn ($f) => $f->getContents())->join("\n");
    preg_match_all("/(?:Inertia::render|inertia)\\(\\s*'([^']+)'/", $code, $m);
    $screens = collect($m[1])->unique()->reject(fn ($p) => str_starts_with($p, 'Public/') || in_array($p, PAGES_WITHOUT_HELP, true));
    $this->assertGreaterThan(100, $screens->count());

    foreach (['en', 'ur'] as $lang) {
        $data = $help($lang);
        $topics = array_column($data['topics'], 'id');
        $this->assertSame([], $screens->diff(array_keys($data['pages']))->values()->all(), "{$lang}: add these screens to `pages` in resources/help/map.json, then run scripts/guide/build_help.py");
        $this->assertSame([], array_values(array_diff(array_keys($data['pages']), $screens->all())), "{$lang}: screens that no longer exist");
        $this->assertSame([], array_values(array_diff($data['pages'], $topics)), "{$lang}: topics that do not exist");
    }
});

test('both languages have the same topics, and the built files are up to date with the map', function () use ($help) {
    $shape = fn (array $d) => array_map(fn ($t) => [$t['id'], $t['chapter'], $t['href'] ?? null, $t['can'] ?? null, substr_count($t['html'], '<figure')], $d['topics']);
    $this->assertSame($shape($help('en')), $shape($help('ur')));

    $map = json_decode(File::get(resource_path('help/map.json')), true, flags: JSON_THROW_ON_ERROR);
    $this->assertSame($map['pages'], $help('en')['pages']);
    foreach ($help('en')['topics'] as $t) {
        $this->assertSame($map['topics'][$t['id']]['href'] ?? null, $t['href'] ?? null, $t['id']);
        $this->assertSame($map['topics'][$t['id']]['can'] ?? null, $t['can'] ?? null, $t['id']);
    }
    foreach (['en', 'ur'] as $lang) { // pages in the printed manual: in order, after the cover and the contents
        $pages = array_column($help($lang)['topics'], 'page');
        $this->assertSame($pages, collect($pages)->sort()->values()->all(), $lang);
        $this->assertGreaterThan(2, $pages[0]);
    }
    $this->assertMatchesRegularExpression('/\p{Arabic}/u', $help('ur')['topics'][0]['html']);
    $this->assertDoesNotMatchRegularExpression('/\p{Arabic}{3}/u', strip_tags(collect($help('en')['topics'])->firstWhere('id', 'rooms')['html']));
});

test('"open this page" asks for the permission of that page', function () use ($help) {
    foreach ($help('en')['topics'] as $t) {
        if (! isset($t['href'])) {
            continue;
        }
        $route = Route::getRoutes()->match(request()->create($t['href']));
        $needed = collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))->map(fn ($m) => substr($m, 11))->join('&');
        $this->assertSame($needed, $t['can'] ?? '', "{$t['id']}: {$t['href']}");
    }
});

test('the help has no installation, server or demo content and no missing picture', function () use ($help) {
    foreach (['en', 'ur'] as $lang) {
        $text = json_encode($help($lang), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach (['artisan', 'composer', 'localhost', '127.0.0.1', 'ims.test', '.env', 'demo.test'] as $word) {
            $this->assertStringNotContainsString($word, $text, $lang);
        }
        preg_match_all('/picture\?id=([\w-]+)/', $text, $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $id) {
            $this->assertFileExists(resource_path("help/pictures/{$id}.webp"));
        }
    }
});

test('signed-in users read the help in their language, others do not', function () {
    foreach (['/help/topics', '/help/picture?id=en-22-rooms', '/help/manual'] as $url) {
        $this->get($url)->assertRedirect('/login');
    }

    $i = $this->institute();
    $this->actingAs($this->staff($i['company'], ['teacher'], [$i['branch']]));
    $title = fn (string $lang) => collect(json_decode($this->get("/help/topics?lang={$lang}")->assertOk()->streamedContent(), true)['topics'])->firstWhere('id', 'rooms')['title'];
    $this->assertSame('Rooms, labs and class hours', $title('en'));
    $this->assertMatchesRegularExpression('/\p{Arabic}/u', $title('ur'));

    $picture = $this->get('/help/picture?id=en-22-rooms')->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->assertStringContainsString('immutable', $picture->headers->get('Cache-Control'));
    $this->get('/help/picture?id=no-such-picture')->assertNotFound();
    $this->getJson('/help/picture?id=../en')->assertUnprocessable();

    $this->get('/help/manual?lang=ur')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="IMS-User-Manual-Urdu.pdf"');
    $this->get('/help/manual?lang=xx')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="IMS-User-Manual-English.pdf"');
});
