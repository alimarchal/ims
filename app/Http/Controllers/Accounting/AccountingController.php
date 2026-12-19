<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Accounting\AccountingBridge;
use App\Services\Accounting\AccountingScope;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;

/** Shared helpers: the branch scope of the request (?branch=all|uuid, validated by AccountingScope = 404 outside it) and page props. */
abstract class AccountingController extends Controller
{
    public function __construct(protected readonly AccountingBridge $books) {}

    protected function scope(Request $request): AccountingScope
    {
        $branch = $this->param($request, 'branch');

        return AccountingScope::forUser($this->user($request), is_string($branch) ? $branch : null);
    }

    /** Scope for ONE object (a voucher): head office finds it in any branch; everyone else only in their readable branch. */
    protected function objectScope(Request $request): AccountingScope
    {
        $branch = $this->param($request, 'branch');
        $user = $this->user($request);

        return AccountingScope::forUser($user, is_string($branch) && $branch !== '' ? $branch : (AccountingScope::canConsolidate($user) ? 'all' : null));
    }

    protected function user(Request $request): User
    {
        return $request->user();
    }

    protected function companyId(): string
    {
        return (string) app(CurrentTenant::class)->companyId();
    }

    /** Branch selector props. @return array<string, mixed> */
    protected function branchProps(Request $request, AccountingScope $scope): array
    {
        return [
            'branches' => AccountingScope::options($this->user($request)),
            'selection' => $scope->selection(),
            'can_consolidate' => AccountingScope::canConsolidate($this->user($request)),
        ];
    }

    /** @return array<string, bool> */
    protected function can(Request $request): array
    {
        $u = $this->user($request);

        return [
            'entries' => $u->can('accounting.entries.create'), 'journal' => $u->can('accounting.vouchers.create'),
            'reverse' => $u->can('accounting.vouchers.reverse'), 'reports' => $u->can('accounting.reports.view'),
            'chart' => $u->can('accounting.chart.manage'), 'periods' => $u->can('accounting.periods.manage'),
        ];
    }

    /** A list parameter: DataList sends Spatie style `filter[key]`, links may send `key`. */
    protected function param(Request $request, string $key): mixed
    {
        $filter = $request->query('filter');

        return is_array($filter) && array_key_exists($key, $filter) ? $filter[$key] : $request->query($key);
    }

    /** Validated date filters (bad input is ignored, never an error page). @return array{from?: string, to?: string} */
    protected function dates(Request $request): array
    {
        $out = [];
        foreach (['from', 'to'] as $k) {
            $v = $this->param($request, $k);
            if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
