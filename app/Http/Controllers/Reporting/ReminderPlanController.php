<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\TemplateDefaults;
use App\Services\Reporting\ReminderPlan;
use App\Services\Students\StudentAccess;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fees > Fee reminders: what goes out when (planned), what went out (sent), the rules (institute / branch / programme) and
 * students with their own setting (muted / fewer channels). Rule CRUD is Messaging\RuleController (routes/reporting.php).
 */
class ReminderPlanController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = array_filter(array_intersect_key((array) $request->query('filter', []), array_flip(['q', 'event', 'channel', 'status', 'setting', 'branch', 'program'])), fn ($v) => is_string($v) && $v !== '');
        $plan = (new ReminderPlan($user))->filter($filter);
        $tab = in_array($request->query('tab'), ['plan', 'sent', 'rules', 'students'], true) ? $request->query('tab') : 'plan';
        $days = max(1, min(60, (int) $request->query('days', 14)));
        $tenant = app(CurrentTenant::class);

        return Inertia::render('Reporting/Reminders', [
            'tab' => $tab,
            'days' => $days,
            'applied' => (object) $filter,
            'rules' => $plan->rules(),
            // heavy lists only for the tab on screen
            'planned' => $tab === 'plan' ? $plan->planned($days) : [],
            'sent' => $tab === 'sent' ? $plan->sent($days) : [],
            'students' => $tab === 'students' ? $plan->students() : [],
            'branches' => Branch::query()->whereIn('id', $tenant->accessibleBranchIds($user))->orderBy('name')->get(['id', 'name', 'code']),
            'programs' => DB::table('programs')->where('company_id', $tenant->companyId())->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'templates' => collect(TemplateDefaults::KEYS)->whereIn('event', ReminderPlan::EVENTS)->map(fn ($k) => ['key' => $k['key'], 'event' => $k['event'], 'label' => $k['label']])->values(),
            'can' => ['manage' => $user->can('reminders.manage'), 'all_branches' => $user->can('branches.view_all')],
        ]);
    }

    /** One student's own reminder setting (mute until / channels). Clearing both removes the row. */
    public function student(Request $request, string $student): RedirectResponse
    {
        $student = StudentAccess::billed($student);
        StudentAccess::assertHere($student);
        $tenant = app(CurrentTenant::class);
        abort_unless(in_array($student->branch_id, $tenant->accessibleBranchIds($request->user()), true), 403);
        $data = $request->validate([
            'muted' => ['required', 'boolean'],
            'muted_until' => ['nullable', 'date', 'after_or_equal:today'],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(['sms', 'whatsapp', 'email'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $channels = isset($data['channels']) ? implode(',', array_values(array_unique($data['channels']))) : null;
        $where = ['company_id' => $student->company_id, 'student_id' => $student->id];

        if (! $data['muted'] && $channels === null) {
            DB::table('student_reminder_settings')->where($where)->delete();
        } else {
            $row = ['branch_id' => $student->branch_id, 'muted' => $data['muted'], 'muted_until' => $data['muted'] ? ($data['muted_until'] ?? null) : null,
                'channels' => $channels === '' ? null : $channels, 'note' => $data['note'] ?? null, 'updated_by' => $request->user()->id, 'updated_at' => now()];
            $exists = DB::table('student_reminder_settings')->where($where)->exists();
            $exists ? DB::table('student_reminder_settings')->where($where)->update($row)
                : DB::table('student_reminder_settings')->insert($where + $row + ['id' => (string) Str::uuid7(), 'created_at' => now()]);
        }
        app(AuditLogger::class)->log('reminders.student', $student, ['muted' => $data['muted'], 'muted_until' => $data['muted_until'] ?? null, 'channels' => $channels]);

        return back(303)->with('success', __('Reminder setting saved.'));
    }
}
