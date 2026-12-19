<?php

namespace App\Http\Controllers\Online;

use App\Http\Controllers\Controller;
use App\Models\Online\OnlineLink;
use App\Services\Audit\AuditLogger;
use App\Services\Online\OnlineSettings;
use App\Services\Online\OnlineTokens;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public pages per branch: which pages are on, form fields, booking hours and capacity, daily limits, auto-reply texts. */
class SettingsController extends Controller
{
    public function show(Request $request): Response
    {
        $branches = $this->branches($request);
        $branchId = in_array($request->query('branch'), array_column($branches, 'id'), true) ? (string) $request->query('branch') : ($branches[0]['id'] ?? null);
        $companyId = (string) app(CurrentTenant::class)->companyId();

        return Inertia::render('Online/Settings', [
            'branches' => $branches,
            'branch_id' => $branchId,
            'config' => $branchId ? OnlineSettings::for($companyId, $branchId) : null,
            'defaults' => OnlineSettings::defaults(),
            'links' => $branchId ? OnlineLink::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('branch_id', $branchId)->where('is_default', true)
                ->get(['id', 'code', 'page'])->mapWithKeys(fn (OnlineLink $l) => [$l->page => $l->url()])->all() : [],
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $ids = array_column($this->branches($request), 'id');
        $time = ['required', 'date_format:H:i'];
        $tpl = ['nullable', 'string', 'max:600'];
        $d = $request->validate([
            'branch_id' => ['required', 'uuid', Rule::in($ids)],
            'register' => ['required', 'boolean'], 'book' => ['required', 'boolean'], 'courses' => ['required', 'boolean'], 'show_fees' => ['required', 'boolean'],
            'fields' => ['required', 'array:'.implode(',', OnlineSettings::FIELDS)],
            'fields.*' => ['boolean'],
            'purposes' => ['required', 'array', 'min:1'],
            'purposes.*' => [Rule::in(['counselling', 'demo_class', 'admission', 'test'])],
            'hours' => ['present', 'array:0,1,2,3,4,5,6'],
            'hours.*' => ['array', 'size:2'],
            'hours.*.0' => $time, 'hours.*.1' => $time,
            'slot_minutes' => ['required', 'integer', Rule::in([15, 20, 30, 45, 60, 90, 120])],
            'slot_capacity' => ['required', 'integer', 'between:1,50'],
            'days_ahead' => ['required', 'integer', 'between:1,60'],
            'min_notice_hours' => ['required', 'integer', 'between:0,72'],
            'daily_registrations' => ['required', 'integer', 'between:1,1000'],
            'daily_bookings' => ['required', 'integer', 'between:1,500'],
            'remind_before_minutes' => ['nullable', 'integer', Rule::in([60, 180, 1440])],
            'auto_reply' => ['required', 'boolean'], 'notify_staff' => ['required', 'boolean'],
            'templates' => ['required', 'array:'.implode(',', OnlineSettings::TEMPLATES)],
            'templates.*' => ['array:en,ur'],
            'templates.*.en' => $tpl, 'templates.*.ur' => $tpl,
        ]);

        foreach ($d['hours'] as $day => [$open, $close]) {
            if ($close <= $open) {
                return back(303)->withErrors(['hours.'.$day => __('Closing time must be after opening time.')]);
            }
        }

        $branchId = $d['branch_id'];
        unset($d['branch_id']);
        $companyId = (string) app(CurrentTenant::class)->companyId();

        DB::transaction(function () use ($companyId, $branchId, $d, $request, $audit) {
            OnlineSettings::save($companyId, $branchId, $d);
            foreach (['register', 'book', 'courses'] as $page) {
                if ($d[$page]) {
                    $this->ensureDefaultLink($companyId, $branchId, $page, $request->user()->id);
                }
            }
            $audit->log('online.settings_updated', null, ['branch_id' => $branchId, 'pages' => array_intersect_key($d, array_flip(['register', 'book', 'courses']))]);
        });

        Flash::success(__('Public page settings saved.'));

        return redirect('/online/settings?branch='.$branchId, 303);
    }

    /** One permanent short link per branch and page, made the first time the page is switched on. */
    private function ensureDefaultLink(string $companyId, string $branchId, string $page, int $userId): void
    {
        $exists = DB::table('online_links')->where('company_id', $companyId)->where('branch_id', $branchId)->where('page', $page)->where('is_default', true)->exists();
        if ($exists) {
            return;
        }

        $name = (string) DB::table('branches')->where('id', $branchId)->value('name');
        $link = new OnlineLink;
        $link->forceFill(['id' => (string) Str::uuid7(), 'branch_id' => $branchId, 'code' => $this->code(), 'name' => mb_substr($name.' · '.ucfirst($page), 0, 120), 'page' => $page,
            'channel' => 'website', 'is_default' => true, 'is_active' => true, 'created_by' => $userId])->save();
    }

    public static function code(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $c = OnlineTokens::linkCode();
            if (! DB::table('online_links')->where('code', $c)->exists()) {
                return $c;
            }
        }

        throw new \RuntimeException('Could not make a unique link code.');
    }

    /** @return list<array{id: string, name: string}> */
    private function branches(Request $request): array
    {
        $tenant = app(CurrentTenant::class);
        $ids = $tenant->branchId() !== null ? [$tenant->branchId()] : $tenant->accessibleBranchIds($request->user());

        return DB::table('branches')->whereIn('id', $ids)->where('company_id', $tenant->companyId())->where('is_active', true)->orderByDesc('is_main')->orderBy('name')
            ->get(['id', 'name'])->map(fn ($b) => ['id' => (string) $b->id, 'name' => (string) $b->name])->all();
    }
}
