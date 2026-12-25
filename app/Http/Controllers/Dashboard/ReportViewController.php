<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportRegistry;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Saved filter views of reports (the DataList `serverViewStore` contract): private to the user who saved them.
 *   GET /reports/views?list=<report>   POST /reports/views   DELETE /reports/views/{id}
 */
class ReportViewController extends Controller
{
    private const LIMIT = 30;

    public function index(Request $request): JsonResponse
    {
        $report = $this->reportKey($request, (string) $request->query('list'));

        $rows = DB::table('report_views')->where('company_id', $this->company())->where('user_id', $request->user()->id)->where('report', $report)->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn ($v) => [
            'id' => $v->id, 'name' => $v->name, 'createdAt' => CarbonImmutable::parse($v->created_at)->toIso8601String(),
            'query' => ['filters' => (object) json_decode($v->filters, true), 'sort' => $v->sort, 'perPage' => $v->per_page],
        ])->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'list' => ['required', 'string'],
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'query' => ['required', 'array'],
            'query.filters' => ['present', 'array', 'max:20'],
            'query.filters.*' => ['nullable', 'string', 'max:200'],
            'query.sort' => ['nullable', 'string', 'max:40', 'regex:/^-?[a-z0-9_]+$/'],
            'query.perPage' => ['nullable', 'integer', 'between:5,500'],
        ]);
        $report = $this->reportKey($request, $data['list']);
        $user = $request->user();

        $count = DB::table('report_views')->where('company_id', $this->company())->where('user_id', $user->id)->where('report', $report)->count();
        $exists = DB::table('report_views')->where('user_id', $user->id)->where('id', $data['id'])->exists();
        abort_if(! $exists && $count >= self::LIMIT, 422, __('Too many saved views for this report.'));

        DB::table('report_views')->upsert([[
            'id' => $data['id'], 'company_id' => $this->company(), 'user_id' => $user->id, 'report' => $report, 'name' => $data['name'],
            'filters' => json_encode((object) $data['query']['filters']), 'sort' => $data['query']['sort'] ?? null, 'per_page' => $data['query']['perPage'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'id'], ['name', 'filters', 'sort', 'per_page', 'updated_at']);

        return response()->json(['ok' => true], 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        DB::table('report_views')->where('company_id', $this->company())->where('user_id', $request->user()->id)->where('id', $id)->delete();

        return response()->json(['ok' => true]);
    }

    private function company(): string
    {
        return app(CurrentTenant::class)->companyId() ?? abort(403);
    }

    private function reportKey(Request $request, string $key): string
    {
        abort_unless(isset(ReportRegistry::visibleTo($request->user())[$key]), 404);

        return $key;
    }
}
