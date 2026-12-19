<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Reports\ReportRegistry;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

/**
 * Every route of `route:list`, programmatically: guest, user without permissions, every default role (expected access computed
 * from the module manifests), another institute's owner and staff of the other branch.
 */
class RouteMatrixTest extends SecurityTestCase
{
    /** Routes that only need a signed-in user (own account, own notifications, branch switch, the role-aware dashboard). */
    private const SIGNED_IN_ONLY = [
        'account/', 'notifications', 'settings', 'profile', 'branch/switch', 'logout', 'dashboard',
    ];

    public function test_guests_are_sent_to_sign_in_on_every_private_route(): void
    {
        $this->world(4);
        $bad = [];

        foreach ($this->appRoutes() as $route) {
            if ($this->isPublic($route)) {
                continue;
            }
            $method = $this->method($route);
            $url = $this->url($route);
            $res = $this->hit($method, $url);
            $ok = ($res->isRedirect() && str_ends_with((string) $res->headers->get('Location'), '/login')) || in_array($res->getStatusCode(), [401, 419], true);

            if (! $ok) {
                $bad[] = "{$method} {$url} -> {$res->getStatusCode()} ".$res->headers->get('Location');
            }
        }

        $this->assertSame([], $bad, "guest reached a private route:\n".implode("\n", $bad));
    }

    public function test_every_private_route_declares_a_permission_and_binds_by_uuid(): void
    {
        $missing = [];

        foreach ($this->appRoutes() as $route) {
            if ($this->isPublic($route) || $this->permissionsOf($route) !== [] || $this->signedInOnly($route)) {
                continue;
            }
            $missing[] = $this->method($route).' '.$route->uri();
        }

        $this->assertSame([], $missing, "routes without permission middleware:\n".implode("\n", $missing));

        $uuidParams = ['student', 'invoice', 'payment', 'enrollment', 'program', 'course', 'room', 'slot', 'holiday', 'scheme', 'rate', 'feeType',
            'revision', 'item', 'rule', 'template', 'message', 'issue', 'document', 'note', 'notification', 'branch', 'user', 'pacePlan'];
        $loose = [];
        foreach ($this->appRoutes() as $route) {
            foreach (array_intersect($route->parameterNames(), $uuidParams) as $name) {
                if (! str_contains((string) ($route->wheres[$name] ?? ''), '[\da-fA-F]{8}')) {
                    $loose[] = "{$route->uri()} {{$name}}";
                }
            }
        }
        $this->assertSame([], $loose, "parameters not constrained to a uuid:\n".implode("\n", $loose));
    }

    public function test_a_user_without_permissions_gets_403_everywhere(): void
    {
        $this->world(4);
        $nobody = $this->member(null);
        $bad = [];

        foreach ($this->appRoutes() as $route) {
            if ($this->isPublic($route) || $this->permissionsOf($route) === []) {
                continue;
            }
            $unresolved = [];
            $url = $this->url($route, $unresolved);
            $res = $this->actingAs($nobody)->hit($this->method($route), $url);
            $allowed = $unresolved === [] ? [403] : [403, 404];

            if (! in_array($res->getStatusCode(), $allowed, true)) {
                $bad[] = $this->method($route)." {$url} -> {$res->getStatusCode()}";
            }
        }

        $this->assertSame([], $bad, "user without permissions was not refused:\n".implode("\n", $bad));
    }

    public function test_role_matrix_follows_the_manifests(): void
    {
        $this->world(4);
        $bad = [];

        foreach (self::ROLES as $role) {
            $grants = PermissionCatalog::grantsFor($role);
            $user = $this->member($role);
            $this->flushSession(); // a session belongs to one user (login regenerates it)

            foreach ($this->appRoutes() as $route) {
                $perms = $this->permissionsOf($route);
                if ($this->isPublic($route) || $perms === []) {
                    continue;
                }
                $method = $this->method($route);
                $granted = array_intersect($perms, $grants) !== [];
                if ($granted !== collect($perms)->contains(fn ($p) => $user->hasPermissionTo($p))) {
                    $bad[] = "{$role}: effective permissions differ from the manifest for {$route->uri()}";
                }

                if (! $granted) {
                    $unresolved = [];
                    $res = $this->actingAs($user)->hit($method, $this->url($route, $unresolved));
                    if (! in_array($res->getStatusCode(), $unresolved === [] ? [403] : [403, 404], true)) {
                        $bad[] = "{$role}: {$method} {$route->uri()} -> {$res->getStatusCode()} (expected 403)";
                    }

                    continue;
                }

                // permitted: GETs only (writes are covered by the module tests); never 403, never a crash, 404 only for dummy params
                if ($method !== 'GET') {
                    continue;
                }
                $unresolved = [];
                $url = $this->url($route, $unresolved);
                $status = $this->actingAs($user)->hit('GET', $url)->getStatusCode();
                if (($status >= 500 || $status === 403 || ($status === 404 && $unresolved === [])) && ! $this->objectLevelRefusal($role, $route, $status)) {
                    $bad[] = "{$role}: GET {$url} -> {$status}";
                }
            }
        }

        $this->assertSame([], $bad, "role matrix mismatches:\n".implode("\n", $bad));
    }

    public function test_another_institute_and_another_branch_never_reach_uuid_bound_records(): void
    {
        $this->world(4);
        $gdReceptionist = $this->member('receptionist', $this->gd);
        $gdManager = $this->member('branch_manager', $this->gd);
        $branchBound = ['student', 'invoice', 'payment', 'enrollment', 'item', 'note', 'document', 'room', 'slot', 'voucher'];
        $bad = [];
        $before = $this->snapshot();
        // a write may be refused by validation (302 + errors) before the record is even looked up; the snapshot proves nothing changed
        $refused = fn ($res, string $method) => in_array($res->getStatusCode(), [403, 404], true)
            || ($method !== 'GET' && $res->getStatusCode() === 302 && session()->has('errors'));

        foreach ($this->appRoutes() as $route) {
            $names = $route->parameterNames();
            // `role` (global role names) and `month` (own books' period) are not records of another tenant
            if ($this->isPublic($route) || $names === [] || array_intersect($names, ['role', 'month', 'format']) !== []
                || array_diff($names, array_keys($this->params)) !== []) {
                continue;
            }
            $method = $this->method($route);
            $url = $this->url($route);

            $this->flushSession();
            $res = $this->actingAs($this->otherOwner)->hit($method, $url);
            if (! $refused($res, $method)) {
                $bad[] = "other institute: {$method} {$url} -> {$res->getStatusCode()}";
            }
            $this->forgetAuth();

            if (array_intersect($names, $branchBound) !== []) {
                foreach (['receptionist' => $gdReceptionist, 'branch_manager' => $gdManager] as $role => $u) {
                    $res = $this->actingAs($u)->hit($method, $url);
                    if (! $refused($res, $method)) {
                        $bad[] = "other branch ({$role}): {$method} {$url} -> {$res->getStatusCode()}";
                    }
                    $this->forgetAuth();
                }
            }
        }

        $this->assertSame([], $bad, "cross-tenant access:\n".implode("\n", $bad));
        $this->assertSame($before, $this->snapshot(), 'a refused cross-tenant request changed data');
    }

    public function test_sequential_ids_and_injection_in_path_are_never_accepted(): void
    {
        $this->world(2);
        $owner = User::query()->where('email', 'owner@demo.test')->firstOrFail();

        foreach (['/students/1', '/students/1/edit', '/invoices/1', '/payments/1/pdf', '/enrollments/1', '/admin/users/1', '/students/%25', "/students/abc'%20or%201=1--"] as $url) {
            $this->actingAs($owner)->get($url)->assertNotFound();
        }
    }

    /**
     * Documented object-level rules on top of the route permission: teachers only reach their own classes' students, enrolments
     * and mark sheets; non-photo student documents (CNIC scans) also need `students.documents`.
     */
    private function objectLevelRefusal(string $role, Route $route, int $status): bool
    {
        if (! in_array($status, [403, 404], true)) {
            return false;
        }
        if ($role === 'teacher' && preg_match('#^(students/|enrollments/|marks/items/|marks/result-card/)#', $route->uri())) {
            return true;
        }

        // a report has its own permission on top of reports.view (the admissions report needs students.view)
        if (str_starts_with($route->uri(), 'reports/')) {
            return ! in_array(ReportRegistry::find('admissions')->permission(), PermissionCatalog::grantsFor($role), true);
        }

        return str_contains($route->uri(), '/documents/{document}') && ! in_array('students.documents', PermissionCatalog::grantsFor($role), true);
    }

    /** @return array<string, string> fingerprint of the tables a cross-tenant write could touch */
    private function snapshot(): array
    {
        $out = [];
        foreach (['students', 'student_notes', 'student_documents', 'contact_points', 'student_guardians', 'student_transfers', 'invoices', 'payments',
            'refunds', 'enrollments', 'enrollment_items', 'enrollment_marks', 'attendance', 'certificate_issues', 'message_outbox', 'courses', 'programs',
            'rooms', 'time_slots', 'holidays', 'fee_rates', 'fee_types', 'discount_schemes', 'users', 'branches', 'accounting_journal_entries'] as $t) {
            $out[$t] = md5(json_encode(DB::table($t)->orderBy('id')->get()->map(fn ($r) => collect((array) $r)->except(['updated_at', 'last_login_at', 'remember_token', 'accounting_branch_id'])->all())->all()));
        }

        return $out;
    }

    private function signedInOnly(Route $route): bool
    {
        foreach (self::SIGNED_IN_ONLY as $prefix) {
            if (str_starts_with($route->uri(), $prefix)) {
                return true;
            }
        }

        return false;
    }
}
