<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Spatie\QueryBuilder\AllowedFilter;

/** Shared helpers for the assessment + certificate screens. */
abstract class CertificatesController extends Controller
{
    protected function user(Request $request): User
    {
        return $request->user();
    }

    protected function tenant(): CurrentTenant
    {
        return app(CurrentTenant::class);
    }

    protected function perPage(Request $request): int
    {
        return max(5, min(100, (int) $request->query('per_page', 25)));
    }

    /** Date bound filter (Y-m-d; anything else is ignored). */
    protected static function dateFilter(string $name, string $column, string $op): AllowedFilter
    {
        return AllowedFilter::callback($name, fn ($q, $v) => is_string($v) && Carbon::hasFormat($v, 'Y-m-d') ? $q->whereDate($column, $op, $v) : $q);
    }

    /** @return array{current_page: int, last_page: int, per_page: int, total: int, from: ?int, to: ?int} */
    protected function meta(LengthAwarePaginator $p): array
    {
        return ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()];
    }
}
