<?php

namespace App\Http\Controllers\Printing;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Print of any list screen. The screen reads its rows from its OWN list page (same query, filters, permission and branch rules),
 * turns them into the text the user sees and posts that table here; this controller only puts it on paper, so it never reads
 * records itself and needs no permission of its own. The table is kept 30 minutes for this user, so changing the paper or colour
 * in the preview is one short link.
 */
class ListPrintController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'lang' => ['required', Rule::in(['en', 'ur'])],
            'period' => ['nullable', 'string', 'max:200'], 'details' => ['nullable', 'array', 'max:20'], 'details.*' => ['string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'], 'signs' => ['nullable', 'boolean'], 'currency' => ['nullable', 'boolean'], 'wide' => ['nullable', 'boolean'],
            'sections' => ['required', 'array', 'min:1', 'max:20'],
            'sections.*.heading' => ['nullable', 'string', 'max:200'],
            'sections.*.columns' => ['required', 'array', 'min:1', 'max:40'],
            'sections.*.columns.*.header' => ['present', 'nullable', 'string', 'max:200'],
            'sections.*.columns.*.align' => ['nullable', Rule::in(['end'])],
            'sections.*.columns.*.money' => ['nullable', 'boolean'],
            'sections.*.totals' => ['nullable', 'array', 'max:40'], 'sections.*.totals.*' => ['nullable', 'string', 'max:100'],
        ]);
        // thousands of cells: checked by hand, a rule per cell would take longer than the print
        foreach ($data['sections'] as $i => &$section) {
            $rows = $request->input("sections.$i.rows");
            $count = count($section['columns']);
            if (! is_array($rows) || count($rows) > ListDocument::MAX_ROWS + 1) {
                throw ValidationException::withMessages(['rows' => __('This list is too long to print. Use a filter.')]);
            }
            $section['rows'] = array_map(fn ($row) => array_map(
                fn (int $c) => is_array($row) && is_scalar($row[$c] ?? null) ? mb_substr((string) $row[$c], 0, 2000) : '', range(0, $count - 1)), array_values($rows));
        }
        unset($section);
        $key = Str::random(40);
        Cache::put($this->key($request, $key), $data, now()->addMinutes(30));
        app(AuditLogger::class)->log('report.printed', null, ['name' => $data['title'], 'rows' => array_sum(array_map(fn ($s) => count($s['rows']), $data['sections']))]);

        return response()->json(['url' => route('print.list', ['job' => $key], false)]);
    }

    public function show(Request $request, string $job, ListDocument $list): Response
    {
        $doc = Cache::get($this->key($request, $job));
        abort_if(! is_array($doc), 410, __('This print has expired. Close the preview and print again.'));
        $bytes = $list->render($doc, Letterhead::data(app(CurrentTenant::class)->branchId()), (string) $request->query('format', 'a4'), (string) $request->query('orient', 'auto'), $request->boolean('bw'));

        return PdfFactory::inline($bytes, (Str::slug($doc['title']) ?: 'list').'-'.now()->format('Y-m-d').'.pdf');
    }

    /** Only the same person, in the same institute and branch, can open the prepared table. */
    private function key(Request $request, string $job): string
    {
        $tenant = app(CurrentTenant::class);

        return implode(':', ['list-print', $tenant->companyId(), $tenant->branchId() ?? 'all', $request->user()->id, $job]);
    }
}
