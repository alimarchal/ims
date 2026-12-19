<?php

namespace Tests\Feature\Access;

use App\Support\Access\NavBuilder;
use App\Support\Rbac\PermissionCatalog;
use Tests\Feature\Core\CoreTestCase;

/** The sidebar per role: at most 7 groups, no empty group, every item permitted, tidy grouping, role-based landing page. */
class NavPerRoleTest extends CoreTestCase
{
    /** @return array<string, list<string>> group key => item keys */
    private function navFor(array $roles): array
    {
        $i = $this->institute();
        $user = in_array('owner', $roles, true) ? $i['owner'] : $this->staff($i['company'], $roles, [$i['branch']]);
        $this->actingAs($user);

        $out = [];
        $nav = NavBuilder::build($user->fresh());

        foreach ($nav as $group) {
            $this->assertNotEmpty($group['items'], "empty group {$group['key']}");
            foreach ($group['items'] as $item) {
                if ($item['permission'] !== null) {
                    $this->assertTrue($user->fresh()->can($item['permission']), "{$item['key']} needs {$item['permission']}");
                }
            }
            $out[$group['key']] = array_column($group['items'], 'key');
        }

        $this->assertLessThanOrEqual(7, count($out));
        $keys = array_merge(...array_values($out));
        $this->assertSame(count($keys), count(array_unique($keys)), 'duplicate nav keys');

        return $out;
    }

    public function test_every_manifest_entry_uses_a_known_group_permission_and_icon(): void
    {
        $permissions = PermissionCatalog::names();
        $icons = file_get_contents(resource_path('js/lib/icons.ts'));

        foreach (PermissionCatalog::navEntries() as $entry) {
            $this->assertArrayHasKey($entry['group'], NavBuilder::GROUPS, "{$entry['key']}: unknown group {$entry['group']}");
            foreach ((array) $entry['permission'] as $p) {
                $this->assertContains($p, $permissions, "{$entry['key']}: unknown permission {$p}");
            }
            $this->assertMatchesRegularExpression('/\n\s+'.preg_quote($entry['icon'], '/').':/', $icons, "{$entry['key']}: icon {$entry['icon']} is not in lib/icons.ts");
            $this->assertNotEmpty($entry['label']['ur'] ?? null, "{$entry['key']}: Urdu label missing");
        }
    }

    public function test_every_permission_has_english_and_urdu_labels(): void
    {
        foreach (PermissionCatalog::permissions() as $name => $meta) {
            $this->assertNotSame($name, $meta['label']['en'], "{$name}: English label missing");
            $this->assertNotSame($name, $meta['label']['ur'], "{$name}: Urdu label missing");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $meta['label']['ur'], "{$name}: Urdu label is not in Urdu");
        }
    }

    public function test_owner_sees_all_seven_groups_in_order(): void
    {
        $nav = $this->navFor(['owner']);

        $expected = ['overview', 'students', 'academics', 'fees', 'accounts', 'messages', 'settings'];
        $this->assertSame(config('modules.accounting') ? $expected : array_values(array_diff($expected, ['accounts'])), array_keys($nav));
        $this->assertContains('roles', $nav['settings']);
        $this->assertContains('branches', $nav['settings']);
        $this->assertContains('setup', $nav['academics']);
    }

    public function test_branch_manager_menu(): void
    {
        $nav = $this->navFor(['branch_manager']);

        $this->assertContains('users', $nav['settings']);
        $this->assertContains('roles', $nav['settings']);
        $this->assertNotContains('branches', $nav['settings'], 'branch managers do not manage branches');
        $this->assertNotContains('company', $nav['settings']);
        $this->assertContains('collect', $nav['fees']);
    }

    public function test_receptionist_menu_is_short_and_has_no_admin(): void
    {
        $nav = $this->navFor(['receptionist']);

        $this->assertSame(['overview', 'students', 'academics', 'fees', 'messages'], array_keys($nav));
        $this->assertSame(['students', 'admission', 'crm-inquiries', 'enrollments', 'crm-appointments', 'cert-issued', 'cert-verify'], $nav['students']);
        $this->assertNotContains('setup', $nav['academics']);
        $this->assertNotContains('programs', $nav['academics']);
        $this->assertSame('today_desk', $nav['fees'][0], 'the Today desk comes first');
        $this->assertSame('collect', $nav['fees'][1], 'collect fee follows');
        $this->assertNotContains('fee-revisions', $nav['fees']);
        $this->assertNotContains('discounts', $nav['fees']);
        $this->assertNotContains('messages-settings', $nav['messages']);
        $this->assertLessThanOrEqual(25, count(array_merge(...array_values($nav))));
    }

    public function test_accountant_menu(): void
    {
        $nav = $this->navFor(['accountant']);

        $this->assertArrayNotHasKey('settings', $nav);
        $this->assertArrayNotHasKey('academics', $nav);
        $this->assertContains('daybook', $nav['fees']);
        $this->assertNotContains('collect', $nav['fees']);
        if (config('modules.accounting')) {
            $this->assertArrayHasKey('accounts', $nav);
        }
    }

    public function test_teacher_menu_is_attendance_and_marks(): void
    {
        $nav = $this->navFor(['teacher']);

        $this->assertSame(['overview', 'students', 'academics', 'accounts'], array_keys($nav));
        $this->assertSame(['attendance', 'marks', 'calendar', 'courses'], $nav['academics']);
        $this->assertSame(['my-payslips'], $nav['accounts'], 'a teacher only sees own payslips under accounts');
    }

    public function test_role_based_landing_after_sign_in(): void
    {
        $i = $this->institute();
        $teacher = $this->staff($i['company'], ['teacher'], [$i['branch']], 'teacher.land@example.test');
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']], 'clerk.land@example.test');

        $this->post('/login', ['email' => 'teacher.land@example.test', 'password' => 'secret-123'])->assertRedirect('/attendance');
        $this->post('/logout');
        $this->post('/login', ['email' => 'clerk.land@example.test', 'password' => 'secret-123'])->assertRedirect('/collections');
        $this->assertSame('/dashboard', NavBuilder::landing($i['owner']));
        $this->assertSame('/attendance', NavBuilder::landing($teacher));
        $this->assertSame('/collections', NavBuilder::landing($clerk));
    }
}
