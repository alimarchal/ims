<?php

namespace App\Http\Controllers\Messaging;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\RuleRequest;
use App\Models\Branch;
use App\Models\Messaging\ReminderRule;
use App\Services\Messaging\RuleDefaults;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RuleController extends Controller
{
    use BranchVisibility;

    public function index(Request $request): Response
    {
        $tenant = app(CurrentTenant::class);
        RuleDefaults::ensure($tenant->companyId());
        $branches = $this->accessibleBranches($request);
        $viewAll = $request->user()->can('branches.view_all');

        $rules = ReminderRule::query()->with(['channels', 'branch:id,name,code'])
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branches))
            ->orderByRaw("CASE event WHEN 'fee_due' THEN 1 WHEN 'fee_overdue' THEN 2 WHEN 'payment_received' THEN 3 WHEN 'class_start' THEN 4 ELSE 5 END")->orderBy('offset_days')->get();

        return Inertia::render('Messaging/Rules/Index', [
            'rules' => $rules->map(fn (ReminderRule $r) => [
                'id' => $r->id, 'editable' => $r->branch_id === null ? $viewAll : true, 'event' => $r->event->value, 'offset_days' => $r->offset_days, 'template_key' => $r->template_key,
                'send_time' => substr((string) $r->getRawOriginal('send_time'), 0, 5), 'is_active' => $r->is_active,
                'branch' => $r->branch ? ['id' => $r->branch->id, 'name' => $r->branch->name, 'code' => $r->branch->code] : null,
                'channels' => $r->channels->map(fn ($c) => $c->channel->value)->sort()->values()->all(),
            ])->all(),
            'branches' => Branch::query()->whereIn('id', $branches)->orderBy('name')->get(['id', 'name', 'code']),
            'templates' => collect(TemplateDefaults::KEYS)->map(fn ($k) => ['key' => $k['key'], 'label' => $k['label'], 'event' => $k['event']])->all(),
            'can_all_branches' => $viewAll,
        ]);
    }

    public function store(RuleRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->assertBranch($request, $data['branch_id'] ?? null);

        try {
            DB::transaction(function () use ($data) {
                $rule = new ReminderRule;
                $rule->forceFill(['id' => (string) Str::uuid7()] + $this->columns($data))->save();
                $this->syncChannels($rule, $data['channels']);
            });
        } catch (UniqueConstraintViolationException) {
            throw RuleViolation::because('rule_duplicate', __('A rule for this event, timing and branch already exists.'));
        }

        return back(303)->with('success', __('Rule saved.'));
    }

    public function update(RuleRequest $request, ReminderRule $rule): RedirectResponse
    {
        $data = $request->validated();
        $this->assertBranch($request, $data['branch_id'] ?? null);
        $this->assertBranch($request, $rule->branch_id);

        try {
            DB::transaction(function () use ($data, $rule) {
                $rule->forceFill($this->columns($data))->save();
                $this->syncChannels($rule, $data['channels']);
            });
        } catch (UniqueConstraintViolationException) {
            throw RuleViolation::because('rule_duplicate', __('A rule for this event, timing and branch already exists.'));
        }

        return back(303)->with('success', __('Rule saved.'));
    }

    public function destroy(Request $request, ReminderRule $rule): RedirectResponse
    {
        $this->assertBranch($request, $rule->branch_id);
        $rule->delete();

        return back(303)->with('success', __('Rule deleted.'));
    }

    /** @return array<string, mixed> */
    private function columns(array $d): array
    {
        return ['branch_id' => $d['branch_id'] ?? null, 'event' => $d['event'], 'offset_days' => (int) $d['offset_days'], 'template_key' => $d['template_key'],
            'send_time' => $d['send_time'], 'is_active' => (bool) $d['is_active']]
            + (array_key_exists('program_id', $d) ? ['program_id' => $d['program_id']] : []);
    }

    /** @param  list<string>  $channels */
    private function syncChannels(ReminderRule $rule, array $channels): void
    {
        $channels = array_values(array_unique($channels));
        DB::table('reminder_rule_channels')->where('company_id', $rule->company_id)->where('reminder_rule_id', $rule->id)->whereNotIn('channel', $channels)->delete();
        $have = DB::table('reminder_rule_channels')->where('company_id', $rule->company_id)->where('reminder_rule_id', $rule->id)->pluck('channel')->all();

        foreach (array_diff($channels, $have) as $ch) {
            DB::table('reminder_rule_channels')->insert(['id' => (string) Str::uuid7(), 'company_id' => $rule->company_id, 'reminder_rule_id' => $rule->id, 'channel' => $ch, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** A rule for one branch needs access to it; a company-wide rule needs branches.view_all. */
    private function assertBranch(Request $request, ?string $branchId): void
    {
        $ok = $branchId === null ? $request->user()->can('branches.view_all') : in_array($branchId, $this->accessibleBranches($request), true);

        abort_unless($ok, 403, __('You cannot change rules of this branch.'));
    }
}
