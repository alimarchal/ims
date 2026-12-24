<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ResolveTenant;
use App\Models\Branch;
use App\Models\User;
use App\Services\Accounting\Concerns\ReadsLedger;
use App\Services\Reports\ReportRegistry;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\AwkwardDemo;

uses(EveryPageOpensHelpers::class);

/**
 * Opens every GET route of the router as every role, in every branch the role can choose (and "all branches"), on data that includes
 * a transferred and an archived student, switched-off catalog entries, a removed teacher and an empty branch (AwkwardDemo).
 * A page the role may open answers 200 / a redirect (422 for a JSON lookup without its input), any other page 403, and nothing ever
 * answers 5xx. Files (PDF, CSV ...) are made once per branch, for the owner.
 */
test('every page opens for every role in every branch', function () {
    $dir = sys_get_temp_dir().'/ims-pages-'.getmypid(); // own folder: Storage::fake() is emptied by any other test run
    config(['filesystems.disks.local.root' => $dir]);
    Storage::forgetDisk('local');
    config(['app.debug' => false]);
    ini_set('memory_limit', '512M'); // PDFs of every kind in one process
    $this->world(8);
    $owner = User::query()->where('email', 'owner@demo.test')->firstOrFail();
    $demo = (new AwkwardDemo($this->main, $this->gd, $owner))->build();
    $routes = array_values(array_filter($this->appRoutes(), fn (Route $r) => $this->method($r) === 'GET' && ! $this->isPublic($r)));
    $branches = ['MAIN' => $this->main, 'GD' => $this->gd, 'EMPTY' => $demo->empty];
    $bad = $missing = $refused = [];
    $exception = null;
    Log::listen(function ($m) use (&$exception) {
        $exception ??= isset($m->context['exception']) ? mb_substr($m->context['exception']->getMessage(), 0, 160) : null;
    });
    $open = function (User $user, ?Branch $branch, string $url) use (&$exception) {
        $exception = null;

        return $this->actingAs($user)->withSession([ResolveTenant::SESSION_BRANCH => $branch?->id])->hit('GET', $url)->getStatusCode();
    };

    foreach (self::ROLES as $role) {
        $everywhere = match ($role) {
            'owner' => $owner, 'head_office_admin' => $this->member($role), default => null
        };
        $choices = match ($role) {
            'owner' => [...$branches, 'ALL' => null],
            'head_office_admin' => ['GD' => $this->gd, 'ALL' => null], // same reach as the owner, who has gone through every branch
            default => $branches,
        };
        foreach ($choices as $code => $branch) {
            $user = $everywhere ?? $this->member($role, $branch);
            $this->flushSession();
            foreach ($routes as $route) {
                $perms = $this->permissionsOf($route);
                $allowed = $perms === [] || collect($perms)->contains(fn ($p) => $user->can($p));
                $record = $route->parameterNames() !== [];
                $file = preg_match('#pdf|export|csv|poster|qr|print|sheet|card|thumbnail#', $route->uri()) === 1;
                if (! $allowed && isset($refused[$role][$route->uri()])) {
                    continue; // a permission does not depend on the branch: refused once is enough
                }
                $refused[$role][$route->uri()] = $allowed ? null : true;
                if (($record && ! isset($demo->ids[$code])) || ($file && $allowed && $role !== 'owner')) {
                    continue; // the empty branch has no records; "all branches" shows the same ones
                }
                foreach ($this->urls($route, $demo->ids[$code] ?? [], $role === 'owner') as $url) {
                    if ($url === null) {
                        $missing[$route->uri()] = true;

                        continue;
                    }
                    $status = $open($user, $branch, $url);
                    $ok = match (true) {
                        ! $allowed => $status === 403,
                        in_array($status, [403, 404], true) => $this->ownRule($route, $role, $code),
                        default => $status < 400 || $status === 422,
                    };
                    if (! $ok) {
                        $bad[] = "{$role} / {$code}: {$url} -> {$status} {$exception}";
                    }
                }
            }
        }
    }

    // lists: page 2, a search, and a hand-typed address with nonsense in it
    $this->flushSession();
    foreach ($routes as $route) {
        if ($route->parameterNames() !== [] || preg_match('#pdf|print|stream#', $route->uri())) {
            continue;
        }
        foreach (['page=2&per_page=5&filter[q]=a&q=a', self::NONSENSE] as $query) {
            DB::beginTransaction(); // a failed query must not spoil the next page
            $status = $open($owner, $this->main, '/'.$route->uri().'?'.$query);
            DB::rollBack();
            if ($status >= 500) {
                $bad[] = "owner / MAIN: /{$route->uri()}?".substr($query, 0, 20)." -> {$status} {$exception}";
            }
        }
    }

    File::deleteDirectory($dir);
    $this->assertSame([], array_keys(array_diff_key($missing, array_flip(self::NO_REAL_ID))), 'no real id for these routes: add one to AwkwardDemo::records()');
    $this->assertSame([], $bad, "pages that do not open:\n".implode("\n", $bad));
});

trait EveryPageOpensHelpers
{
    /** Routes whose parameter is an uploaded file or a one-time token. */
    private const NO_REAL_ID = ['accounting/vouchers/{voucher}/attachments/{file}', 'payments/{payment}/attachments/{attachment}', 'academics/import/{token}',
        'certificates/branding/{file}', 'students/card/{token}', 'print/list/{job}', 'online/{registration}/photo'];

    private const NONSENSE = 'page=x&per_page=-1&sort=x&date=x&month=2026-99&from=2026-13-45&to=x&days=x&year=x&group=x&key=x&student=x&course=x&branch=x&filter[q][]=x&filter[from]=x&filter[to]=2026-13-45'
        .'&filter[date]=x&filter[branch]=x&filter[program]=x&filter[status]=x&filter[teacher]=x&filter[room]=x&filter[template]=x&filter[month]=x&filter[method]=x&filter[course]=x&filter[kind]=x&filter[user]=x&filter[pace]=x&filter[slot]=x&filter[fee_type]=x&filter[scheme]=x&filter[category]=x&filter[student]=x&filter[min_days]=x&filter[level]=x&filter[event]=x&filter[channel][]=x';

    /** @param array<string, string> $ids @return list<string|null> null = the demo has no record for a parameter */
    private function urls(Route $route, array $ids, bool $everyReport): array
    {
        $uri = $route->uri();
        $reports = str_starts_with($uri, 'accounting/') ? (new class
        {
            use ReadsLedger;
        })::REPORTS : array_keys(ReportRegistry::all());
        $ids += ['key' => str_starts_with($uri, 'certificates/') ? 'classic_gold' : 'fee_due_soon', 'format' => 'csv', 'ext' => 'png'];

        return array_map(function ($report) use ($route, $ids) {
            $values = array_intersect_key(['report' => $report] + $ids, array_flip($route->parameterNames()));
            if (in_array($route->uri(), self::NO_REAL_ID, true) || count($values) < count($route->parameterNames())) {
                return null;
            }

            return in_array('signed', $route->gatherMiddleware(), true)
                ? URL::temporarySignedRoute($route->getName(), now()->addMinutes(5), $values)
                : route($route->getName() ?? 'home', $values, false).($route->uri() === 'reports/views' ? '?list=admissions' : '');
        }, in_array('report', $route->parameterNames(), true) && $everyReport ? $reports : [$reports[0]]);
    }

    /** Pages with a rule of their own on top of the route's permission. */
    private function ownRule(Route $route, string $role, string $branch): bool
    {
        return match ($route->uri()) {
            'students/cards' => $branch === 'EMPTY',                                   // nothing to print
            'reporting/builder/{saved}/edit' => $role !== 'owner',                      // only its author
            'payroll/my/{line}/pdf', 'teaching/classes/{course}' => true,               // only one's own
            'reports/{report}' => ! in_array($role, ['owner', 'head_office_admin'], true), // each report has its own permission
            default => $role === 'teacher' && $route->parameterNames() !== [],          // only the teacher's own students
        };
    }
}
