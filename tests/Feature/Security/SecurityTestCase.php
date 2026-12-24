<?php

namespace Tests\Feature\Security;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\LookupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Cache\ArrayStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Core\CoreTestCase;

/**
 * A small but complete world for the security matrix: the demo institute (two branches MAIN + GD, a few students with
 * enrolments, invoices, receipts and ledger postings) plus a second institute, and one user per default role.
 */
abstract class SecurityTestCase extends CoreTestCase
{
    protected Company $company;

    protected Branch $main;

    protected Branch $gd;

    protected Company $otherCompany;

    protected User $otherOwner;

    /** @var array<string, string> route parameter => a real value of the demo institute's MAIN branch */
    protected array $params = [];

    /** URIs (prefix match) that are public by design. */
    protected const PUBLIC = [
        'login', 'forgot-password', 'reset-password', 'two-factor-challenge', 'c/', 's/', 'o/', 'api/v1/certificates/verify',
        'api/v1/webhooks/whatsapp', 'd/', 'j/', 'r/', 'a/', 'up', 'locale', 'sanctum/csrf-cookie', '_inertia/devtools', 'ui-kit',
    ];

    protected const ROLES = ['owner', 'head_office_admin', 'branch_manager', 'receptionist', 'accountant', 'teacher', 'certificate_officer', 'viewer'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['notifications.sse_seconds' => 0]);
    }

    protected function world(int $students = 6): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $seeder = new DemoSeeder;
        $seeder->students = $students;
        $seeder->setContainer(app())->run();
        Artisan::call('ims:accounting:provision');
        Artisan::call('ims:accounting:backfill');

        $this->company = Company::query()->where('slug', 'demo-institute')->firstOr(fn () => Company::query()->firstOrFail());
        $branches = Branch::withoutGlobalScopes()->where('company_id', $this->company->id)->orderByDesc('is_main')->get();
        $this->main = $branches[0];
        $this->gd = $branches[1];

        $other = $this->institute('Other Institute', 'OTHER');
        $this->otherCompany = $other['company'];
        $this->otherOwner = $other['owner'];
        LookupSeeder::seedFor($this->otherCompany->id);

        $this->params = $this->resolveParams();
    }

    /** One staff user of the demo institute; branch-locked roles get MAIN only (or $branch). */
    protected function member(?string $role, ?Branch $branch = null): User
    {
        return $this->staff($this->company, $role ? [$role] : [], [$branch ?? $this->main]);
    }

    /** @return array<string, string> */
    private function resolveParams(): array
    {
        $c = $this->company->id;
        $b = $this->main->id;
        $first = fn (string $table, array $where = [], string $col = 'id') => DB::table($table)->where($where)->orderBy($col)->value($col);

        $student = $first('students', ['company_id' => $c, 'branch_id' => $b]);
        $p = [
            'student' => $student,
            'invoice' => DB::table('invoices')->where(['company_id' => $c, 'branch_id' => $b])->where('status', '!=', 'scheduled')->orderBy('id')->value('id'),
            'payment' => $first('payments', ['company_id' => $c, 'branch_id' => $b]),
            'enrollment' => $first('enrollments', ['company_id' => $c, 'branch_id' => $b]),
            'item' => DB::table('enrollment_items as i')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')->where('e.company_id', $c)->where('e.branch_id', $b)->orderBy('i.id')->value('i.id'),
            'program' => $first('programs', ['company_id' => $c]),
            'course' => $first('courses', ['company_id' => $c]),
            'pacePlan' => $first('pace_plans', ['company_id' => $c]),
            'room' => $first('rooms', ['company_id' => $c, 'branch_id' => $b]),
            'slot' => $first('time_slots', ['company_id' => $c, 'branch_id' => $b]),
            'holiday' => $first('holidays', ['company_id' => $c]),
            'scheme' => $first('discount_schemes', ['company_id' => $c]),
            'rate' => $first('fee_rates', ['company_id' => $c]),
            'feeType' => $first('fee_types', ['company_id' => $c]),
            'branch' => $b,
            'user' => DB::table('users')->where('company_id', $c)->whereNot('email', 'owner@demo.test')->orderBy('id')->value('uuid'),
            'role' => 'viewer',
            'month' => now()->format('Y-m'),
            'format' => 'csv',
        ];

        // documents, notes and an outbox message of the MAIN student, created through the real code paths
        $owner = User::query()->where('email', 'owner@demo.test')->firstOrFail();
        $this->actingAs($owner)->post("/students/{$student}/notes", ['body' => 'Matrix note'])->assertSessionHasNoErrors();
        $p['note'] = $first('student_notes', ['student_id' => $student]);
        $this->actingAs($owner)->post("/students/{$student}/documents", ['kind' => 'other', 'file' => UploadedFile::fake()->image('doc.jpg', 300, 300)]);
        $p['document'] = $first('student_documents', ['student_id' => $student]);
        $this->actingAs($owner)->post("/payments/{$p['payment']}/attachments", ['file' => UploadedFile::fake()->image('slip.jpg', 300, 300)])->assertSessionHasNoErrors();
        $p['attachment'] = $first('payment_attachments', ['payment_id' => $p['payment']]);
        $this->forgetAuth();

        $ledgerBranch = DB::table('branches')->where('id', $b)->value('accounting_branch_id');
        $p['voucher'] = DB::table('accounting_journal_entries')->where('branch_id', $ledgerBranch)->whereNotNull('voucher_number')->orderBy('id')->value('voucher_number');

        return array_filter($p, fn ($v) => $v !== null && $v !== '');
    }

    /** Throttles would turn the thousands of matrix requests into 429s: reset hit counters (permission cache survives). */
    protected function resetLimits(): void
    {
        $store = app('cache')->store()->getStore();
        if (! $store instanceof ArrayStore) {
            return;
        }
        $storage = (fn () => $this->storage)->call($store);
        foreach (array_keys($storage) as $key) {
            if (! str_starts_with((string) $key, 'spatie.')) {
                $store->forget($key);
            }
        }
    }

    protected function forgetAuth(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();
        $this->flushSession();
    }

    /** @return list<Route> application routes (vendor and framework helper routes excluded) */
    protected function appRoutes(): array
    {
        return array_values(array_filter(app('router')->getRoutes()->getRoutes(), function (Route $r) {
            return ! str_starts_with($r->uri(), 'storage/') && ! str_starts_with($r->uri(), '_inertia/');
        }));
    }

    protected function isPublic(Route $route): bool
    {
        $uri = $route->uri();
        foreach (self::PUBLIC as $prefix) {
            if ($uri === rtrim($prefix, '/') || str_starts_with($uri, $prefix)) {
                return true;
            }
        }

        return $uri === '/';
    }

    /** @return list<string> permission alternatives from `permission:a|b` middleware, [] when none */
    protected function permissionsOf(Route $route): array
    {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'permission:')) {
                return explode('|', substr($m, 11));
            }
        }

        return [];
    }

    protected function method(Route $route): string
    {
        return collect($route->methods())->reject(fn ($m) => in_array($m, ['HEAD', 'OPTIONS'], true))->first() ?? 'GET';
    }

    /** URL for the route with real params (or a random uuid / dummy when the world has none); null = cannot be built. */
    protected function url(Route $route, ?array &$unresolved = null): ?string
    {
        $unresolved = [];
        $uri = $route->uri();
        $values = [];

        foreach ($route->parameterNames() as $name) {
            $value = match (true) {
                $name === 'report' && str_starts_with($uri, 'accounting/') => 'trial-balance',
                $name === 'report' => 'admissions',
                $name === 'key' && str_starts_with($uri, 'certificates/') => 'classic',
                $name === 'key' => 'fee_due',
                $name === 'attachment' => '1',
                $name === 'id' => 'view1',
                $name === 'token' && str_starts_with($uri, 'students/') => 'S1.'.Str::random(22).'.'.Str::random(16),
                $name === 'file' => Str::uuid().'.png',
                default => $this->params[$name] ?? null,
            };

            if ($value === null || in_array($name, ['report', 'key', 'attachment', 'id', 'token', 'file'], true)) {
                $unresolved[] = $name;
                $value ??= (string) Str::uuid();
            }

            // a dummy must still satisfy the route's where() constraint, or the router 404s before auth/permission run
            $pattern = $route->wheres[$name] ?? null;
            if ($pattern !== null && ! preg_match('#^(?:'.$pattern.')$#', (string) $value)) {
                $value = collect(['pdf', 'png', 'csv', 'freeze', 'invoice', 'receipt', 'view1', '1', (string) Str::uuid(), Str::lower(Str::random(40)), 'S1.'.Str::random(22).'.'.Str::random(16)])
                    ->first(fn ($candidate) => preg_match('#^(?:'.$pattern.')$#', $candidate) === 1, $value);
                if (! in_array($name, $unresolved, true)) {
                    $unresolved[] = $name;
                }
            }

            $values[$name] = $value;
        }

        $url = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => rawurlencode((string) $values[$m[1]]), $uri), '/');

        if ($uri === 'reports/views') {
            $url .= '?list=admissions';
        }

        // signed routes (printable PDFs): a fresh valid signature, as the UI hands out
        if (in_array('signed', $route->gatherMiddleware(), true) && $route->getName() !== null) {
            $url = URL::temporarySignedRoute($route->getName(), now()->addMinutes(5), $values);
        }

        return $url;
    }

    protected function hit(string $method, string $url, array $data = []): TestResponse
    {
        // a fresh tenant/permission context per request, as in production (PHP-FPM): scoped services and the controller
        // instances the router caches on each route (they hold scoped services through their constructors)
        $this->app->forgetScopedInstances();
        foreach (app('router')->getRoutes()->getRoutes() as $r) {
            $r->controller = null;
        }
        $this->resetLimits();

        return $this->call($method, $url, $data, [], [], ['HTTP_ACCEPT' => 'text/html']);
    }
}
