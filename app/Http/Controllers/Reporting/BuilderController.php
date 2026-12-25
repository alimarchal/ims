<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Reporting\SavedReport;
use App\Services\Audit\AuditLogger;
use App\Services\Dashboard\DashboardScope;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Services\Reporting\Builder\ReportBuilder;
use App\Services\Reporting\Builder\Sources;
use App\Services\Reports\ReportRunner;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Overview > Custom reports: list, design (live preview), run, PDF / CSV. The viewer's branch scope always applies. */
class BuilderController extends Controller
{
    private const CSV_ROWS = 50000;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $f = $request->validate(['filter' => ['nullable', 'array'], 'filter.q' => ['nullable', 'string', 'max:100'], 'filter.source' => ['nullable', 'string', 'max:200'], 'filter.owner' => ['nullable', 'string', 'max:10']])['filter'] ?? [];
        $sources = array_intersect(explode(',', (string) ($f['source'] ?? '')), Sources::KEYS);

        return Inertia::render('Reporting/Builder/Index', [
            'applied' => (object) array_filter($f, fn ($v) => $v !== null && $v !== ''),
            'sources' => array_map(fn ($s) => ['value' => $s, 'label' => Sources::label($s)], Sources::KEYS),
            'reports' => SavedReport::query()->visibleTo($user, $this->branches())
                ->when(trim((string) ($f['q'] ?? '')) !== '', fn ($w) => $w->where('name', Sql::ilike(), '%'.addcslashes(trim((string) $f['q']), '%_\\').'%'))
                ->when($sources !== [], fn ($w) => $w->whereIn('source', $sources))
                ->when(($f['owner'] ?? '') === 'mine', fn ($w) => $w->where('created_by', $user->id))
                ->when(($f['owner'] ?? '') === 'shared', fn ($w) => $w->where('shared', true))
                ->with('author:id,name')->orderBy('name')->get()
                ->map(fn (SavedReport $r) => ['id' => $r->id, 'name' => $r->name, 'source' => $r->source, 'source_label' => Sources::label($r->source),
                    'shared' => $r->shared, 'author' => $r->author?->name, 'mine' => (int) $r->created_by === (int) $user->id,
                    'editable' => $user->can('reports.builder_manage') && $r->editableBy($user), 'updated_at' => $r->updated_at?->toIso8601String()]),
            'can_manage' => $user->can('reports.builder_manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->editor(null, $request);
    }

    public function edit(Request $request, SavedReport $saved): Response
    {
        abort_unless($saved->editableBy($request->user()), 403);

        return $this->editor($saved, $request);
    }

    public function preview(Request $request): JsonResponse
    {
        $b = new ReportBuilder((array) $request->input('definition', []), $this->scope($request));

        return response()->json(['columns' => $b->columns(), 'definition' => $b->def] + $b->page(1, 25));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $def] = $this->validated($request);
        $r = new SavedReport;
        $r->forceFill(['id' => (string) Str::uuid7(), 'created_by' => $request->user()->id, 'name' => $data['name'], 'source' => $def['source'], 'definition' => $def,
            'shared' => (bool) ($data['shared'] ?? false), 'branch_id' => $this->ownerBranch($request)]);
        $this->save($r);
        app(AuditLogger::class)->log('report.builder.saved', $r, ['name' => $r->name, 'source' => $r->source]);

        return redirect("/reporting/builder/run/{$r->id}", 303)->with('success', __('Report saved.'));
    }

    public function update(Request $request, SavedReport $saved): RedirectResponse
    {
        abort_unless($saved->editableBy($request->user()), 403);
        [$data, $def] = $this->validated($request);
        $saved->forceFill(['name' => $data['name'], 'source' => $def['source'], 'definition' => $def, 'shared' => (bool) ($data['shared'] ?? false)]);
        $this->save($saved);
        app(AuditLogger::class)->log('report.builder.saved', $saved, ['name' => $saved->name, 'source' => $saved->source]);

        return redirect("/reporting/builder/run/{$saved->id}", 303)->with('success', __('Report saved.'));
    }

    public function destroy(Request $request, SavedReport $saved): RedirectResponse
    {
        abort_unless($saved->editableBy($request->user()), 403);
        $saved->delete();
        app(AuditLogger::class)->log('report.builder.deleted', null, ['name' => $saved->name]);

        return redirect('/reporting/builder', 303)->with('success', __('Report deleted.'));
    }

    public function run(Request $request, SavedReport $saved): Response
    {
        $saved = $this->visible($request, $saved);
        $b = $this->builder($request, $saved);

        return Inertia::render('Reporting/Builder/Run', [
            'report' => ['id' => $saved->id, 'name' => $saved->name, 'source_label' => Sources::label($saved->source), 'shared' => $saved->shared,
                'editable' => $request->user()->can('reports.builder_manage') && $saved->editableBy($request->user()), 'definition' => $b->def],
            'fields' => $this->fieldMeta($saved->source),
            'columns' => $b->columns(),
            'result' => $b->page((int) $request->query('page', 1), 50),
            'can_export' => $request->user()->can('reports.export'),
        ]);
    }

    public function pdf(Request $request, SavedReport $saved, ListDocument $list): HttpResponse
    {
        abort_unless($request->user()->can('reports.export'), 403);
        $saved = $this->visible($request, $saved);
        $b = $this->builder($request, $saved);
        $cols = $b->columns();
        $rows = $b->query()->limit(ListDocument::MAX_ROWS + 1)->get()->map(fn ($r) => (array) $r)->all();
        $loc = app()->getLocale() === 'ur' ? 'ur' : 'en';
        $columns = array_map(fn ($c) => ['key' => $c['key'], 'text' => $c['label'][$loc] ?? $c['label']['en'], 'type' => $c['type']], $cols);

        $bytes = $list->render([
            'title' => $saved->name, 'lang' => $loc, 'signs' => true, 'details' => array_values(array_filter([Sources::label($saved->source)[$loc], $this->filterLine($b->def)])),
            'currency' => collect($cols)->contains(fn ($c) => $c['type'] === 'money'), 'sections' => [ListDocument::section($columns, $rows, $b->totals(), __('Total'))],
        ], Letterhead::data(app(CurrentTenant::class)->branchId()), (string) $request->query('format'), (string) $request->query('orient', 'auto'), $request->boolean('bw'));
        app(AuditLogger::class)->log('report.printed', $saved, ['report' => 'builder', 'name' => $saved->name]);

        return PdfFactory::inline($bytes, Str::slug($saved->name).'.pdf');
    }

    public function csv(Request $request, SavedReport $saved): StreamedResponse
    {
        abort_unless($request->user()->can('reports.export'), 403);
        $saved = $this->visible($request, $saved);
        $b = $this->builder($request, $saved);
        $cols = $b->columns();
        app(AuditLogger::class)->log('report.exported', $saved, ['report' => 'builder', 'name' => $saved->name]);

        return response()->streamDownload(function () use ($b, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => $c['label']['en'], $cols), ',', '"', '\\');
            foreach ($b->query()->limit(self::CSV_ROWS)->cursor() as $r) {
                $r = (array) $r;
                fputcsv($out, array_map(fn ($c) => ReportRunner::csvCell($r[$c['key']] ?? '', $c['type']), $cols), ',', '"', '\\');
            }
            fclose($out);
        }, Str::slug($saved->name).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function editor(?SavedReport $saved, Request $request): Response
    {
        return Inertia::render('Reporting/Builder/Edit', [
            'saved' => $saved ? ['id' => $saved->id, 'name' => $saved->name, 'shared' => $saved->shared, 'definition' => $saved->definition] : null,
            'sources' => collect(Sources::KEYS)->map(fn ($k) => ['key' => $k, 'label' => Sources::label($k), 'fields' => $this->fieldMeta($k)])->values(),
            'ops' => ReportBuilder::OPS,
            'fns' => ReportBuilder::FNS,
            'source' => in_array($request->query('source'), Sources::KEYS, true) ? $request->query('source') : null,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function fieldMeta(string $source): array
    {
        return collect(Sources::fields($source))->map(fn ($f, $k) => ['key' => $k, 'label' => $f['label'], 'type' => $f['type']] + (isset($f['options']) ? ['options' => $f['options']] : []))->values()->all();
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function validated(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'shared' => ['boolean'], 'definition' => ['required', 'array']]);

        return [$data, ReportBuilder::normalize($data['definition'])];
    }

    private function save(SavedReport $r): void
    {
        try {
            $r->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('A report with this name already exists.')]);
        }
    }

    private function visible(Request $request, SavedReport $saved): SavedReport
    {
        return SavedReport::query()->visibleTo($request->user(), $this->branches())->whereKey($saved->id)->firstOr(fn () => abort(404));
    }

    /** A saved definition is re-validated on every run (the whitelist may have changed since it was saved). */
    private function builder(Request $request, SavedReport $saved): ReportBuilder
    {
        try {
            return new ReportBuilder($saved->definition ?? [], $this->scope($request));
        } catch (ValidationException) {
            abort(422, __('This report uses a field that no longer exists. Edit and save it again.'));
        }
    }

    private function scope(Request $request): DashboardScope
    {
        return DashboardScope::forUser($request->user());
    }

    /** @return list<string> */
    private function branches(): array
    {
        $t = app(CurrentTenant::class);

        return $t->accessibleBranchIds(request()->user());
    }

    /** Branch users' shared reports belong to their branch; head office reports to the whole institute. */
    private function ownerBranch(Request $request): ?string
    {
        return $request->user()->can('branches.view_all') ? null : app(CurrentTenant::class)->branchId();
    }

    /** @param array<string, mixed> $def */
    private function filterLine(array $def): string
    {
        $fields = Sources::fields($def['source']);

        return collect($def['filters'])->map(function ($f) use ($fields) {
            $v = is_array($f['value']) ? implode(' - ', $f['value']) : (string) ($f['value'] ?? '');

            return $fields[$f['field']]['label']['en'].' '.str_replace('_', ' ', $f['op']).($v !== '' ? ' '.$v : '');
        })->implode(' · ');
    }
}
