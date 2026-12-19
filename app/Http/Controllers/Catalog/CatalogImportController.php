<?php

namespace App\Http\Controllers\Catalog;

use App\Exceptions\RuleViolation;
use App\Services\Catalog\Import\CatalogImporter;
use App\Services\Catalog\Import\CatalogSheets;
use App\Services\Catalog\Import\CatalogWorkbook;
use App\Services\Catalog\Import\ImportParser;
use App\Services\Catalog\Import\Xlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Excel / CSV template, export, and import with validation preview of courses, programs, programme composition and effective-dated fees. */
class CatalogImportController extends CatalogController
{
    private const TTL_MINUTES = 30;

    public function index(Request $request): Response
    {
        $recent = Activity::query()->where('log_name', 'audit')->where('event', 'catalog.imported')->latest()->limit(5)->get()
            ->map(fn (Activity $a) => ['at' => $a->created_at?->toIso8601String(), 'by' => $a->causer?->name, 'file' => $a->properties['file'] ?? null,
                'created' => $a->properties['created'] ?? 0, 'updated' => $a->properties['updated'] ?? 0, 'skipped' => $a->properties['skipped'] ?? 0]);

        return Inertia::render('Catalog/Import/Index', [
            'sheets' => collect(CatalogSheets::ORDER)->map(fn ($k) => ['key' => $k, 'title' => CatalogSheets::TITLES[$k], 'columns' => CatalogSheets::headers()[$k],
                'required' => CatalogSheets::required($k), 'lists' => (object) CatalogSheets::lists($k)])->values(),
            'recent' => $recent,
            'can' => ['fees' => $request->user()->can('fees.rates.manage')],
        ]);
    }

    /** Template with sample rows (catalog.manage) or the export of the current data (catalog.view). */
    public function download(Request $request, CatalogWorkbook $book): BinaryFileResponse|HttpResponse
    {
        $withData = $request->routeIs('catalog.export');
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $sheets = $book->sheets($withData, $withData ? $request->user()->can('fees.view') : $request->user()->can('fees.rates.manage'));
        $name = ($withData ? 'catalogue-export-' : 'catalogue-template-').now()->format('Y-m-d');

        if ($format === 'csv') {
            $key = (string) $request->query('sheet', CatalogSheets::COURSES);
            $sheet = collect($sheets)->first(fn ($s) => $s['key'] === $key) ?? abort(404);

            return response(Xlsx::csv($sheet['headers'], $sheet['rows']), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$name.'-'.$key.'.csv"']);
        }

        $path = tempnam(sys_get_temp_dir(), 'ims');
        Xlsx::write($sheets, $path);

        return response()->download($path, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    public function preview(Request $request, ImportParser $parser, CatalogImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt'],
            'type' => ['nullable', 'in:'.implode(',', CatalogSheets::ORDER)],
        ], ['file.extensions' => __('Upload an .xlsx or .csv file.'), 'file.max' => __('The file is larger than 5 MB.')]);

        $file = $request->file('file');
        $parsed = $parser->parse($file->getRealPath(), $file->getClientOriginalExtension(), $request->input('type'));
        $importer->analyse($parsed, $request->user()); // fail early on a hopeless file; the preview page analyses again

        $token = Str::lower(Str::random(40));
        Cache::put($this->cacheKey($token), ['user' => $request->user()->getKey(), 'company' => $this->companyId(), 'file' => mb_substr($file->getClientOriginalName(), 0, 120), 'parsed' => $parsed], now()->addMinutes(self::TTL_MINUTES));

        return redirect()->route('catalog.import.show', $token);
    }

    public function show(Request $request, string $token, CatalogImporter $importer): Response
    {
        $stored = $this->stored($request, $token);
        $analysis = $importer->analyse($stored['parsed'], $request->user());
        foreach ($analysis['sheets'] as &$sheet) {
            $sheet['title'] = null;
            $sheet['rows'] = array_map(fn ($r) => array_diff_key($r, ['_op' => 1]), $sheet['rows']);
        }
        unset($sheet);

        return Inertia::render('Catalog/Import/Preview', [
            'token' => $token, 'file' => $stored['file'], 'warnings' => $stored['parsed']['warnings'],
            'sheets' => collect($analysis['sheets'])->map(fn ($s, $k) => ['key' => $k, 'title' => CatalogSheets::TITLES[$k]] + $s)->values(),
            'totals' => $analysis['totals'], 'expires_minutes' => self::TTL_MINUTES,
        ]);
    }

    public function apply(Request $request, string $token, CatalogImporter $importer): RedirectResponse
    {
        $stored = $this->stored($request, $token);
        $done = $importer->commit($stored['parsed'], $request->user(), $stored['file']);
        Cache::forget($this->cacheKey($token));

        return redirect()->route('catalog.import')->with('success', __('Import finished: :c created, :u updated, :s rows skipped because of errors.', ['c' => $done['created'], 'u' => $done['updated'], 's' => $done['skipped']]));
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $this->stored($request, $token);
        Cache::forget($this->cacheKey($token));

        return redirect()->route('catalog.import');
    }

    private function cacheKey(string $token): string
    {
        return 'catalog-import:'.$token;
    }

    /** @return array{user: mixed, company: string, file: string, parsed: array<string, mixed>} */
    private function stored(Request $request, string $token): array
    {
        $stored = preg_match('/^[a-z0-9]{40}$/', $token) ? Cache::get($this->cacheKey($token)) : null;
        if (! is_array($stored) || (string) $stored['user'] !== (string) $request->user()->getKey() || $stored['company'] !== $this->companyId()) {
            throw new RuleViolation('import_expired', __('This preview has expired. Upload the file again.'));
        }

        return $stored;
    }
}
