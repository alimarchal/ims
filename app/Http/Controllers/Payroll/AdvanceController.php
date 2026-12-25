<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\PayrollAdvance;
use App\Models\Payroll\PayrollProfile;
use App\Services\Payroll\AdvanceLedger;
use App\Services\Payroll\Paisa;
use App\Support\Database\Sql;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Every advance and loan of the visible branches in one list; giving and cancelling stay on the person's page (StaffController). */
class AdvanceController extends PayrollController
{
    public function index(Request $request): Response
    {
        $companyId = (string) $this->tenant()->companyId();
        $list = fn ($v): array => is_array($v) ? $v : explode(',', (string) $v);
        $uuids = fn ($v): array => array_filter($list($v), fn ($id) => Str::isUuid($id));
        $date = fn ($v): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) === 1 ? (string) $v : null;

        $rows = QueryBuilder::for(PayrollAdvance::query()->with('profile:id,name,designation'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('voucher_number', Sql::ilike(), '%'.addcslashes(trim((string) $v), '%_\\').'%')
                    ->orWhereHas('profile', fn ($p) => $p->where('name', Sql::ilike(), '%'.addcslashes(trim((string) $v), '%_\\').'%')))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect($list($v), ['active', 'closed', 'void']))),
                AllowedFilter::callback('kind', fn ($q, $v) => $q->whereIn('kind', array_intersect($list($v), ['advance', 'loan']))),
                AllowedFilter::callback('method', fn ($q, $v) => $q->whereIn('method', array_intersect($list($v), ['cash', 'bank']))),
                AllowedFilter::callback('person', fn ($q, $v) => $q->whereIn('profile_id', $uuids($v))),
                AllowedFilter::callback('branch', fn ($q, $v) => $q->whereIn('branch_id', $uuids($v))),
                AllowedFilter::callback('from', fn ($q, $v) => ($d = $date($v)) ? $q->where('given_on', '>=', $d) : $q),
                AllowedFilter::callback('to', fn ($q, $v) => ($d = $date($v)) ? $q->where('given_on', '<=', $d) : $q),
            ])
            ->allowedSorts(['given_on', 'amount'])->defaultSort('-given_on')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();
        $recoveredOf = AdvanceLedger::recoveredMap($companyId, array_map(fn ($a) => (string) $a->id, $rows->items()));
        $branches = $this->branchOptions($request);
        $names = array_column($branches, 'label', 'value');

        return Inertia::render('Payroll/Advances', [
            'advances' => $this->page($rows, function (PayrollAdvance $a) use ($recoveredOf, $names) {
                $recovered = $recoveredOf[$a->id] ?? 0;

                return ['id' => $a->id, 'profile_id' => $a->profile_id, 'person' => $a->profile?->name, 'designation' => $a->profile?->designation, 'branch' => $names[$a->branch_id] ?? null,
                    'kind' => $a->kind, 'amount' => (string) $a->amount, 'instalment' => (string) $a->instalment, 'given_on' => $a->given_on->toDateString(), 'method' => $a->method,
                    'status' => $a->status, 'voucher' => $a->voucher_number, 'reason' => $a->reason, 'recovered' => Paisa::money($recovered),
                    'outstanding' => $a->status === 'void' ? '0.00' : Paisa::money(max(0, Paisa::of($a->amount) - $recovered))];
            }),
            'people' => PayrollProfile::query()->orderByDesc('is_active')->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all(),
            'branches' => $branches,
            'can' => $this->can($request),
        ]);
    }
}
