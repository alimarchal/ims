<?php

namespace App\Http\Controllers\Crm;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Crm\MarketingContact;
use App\Models\Crm\MarketingImport;
use App\Services\Crm\Import\ColumnDetector;
use App\Services\Crm\Import\ImportProcessor;
use App\Services\Crm\Import\ImportService;
use App\Services\Crm\Import\RowReader;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Import wizard: upload -> map -> preview -> consent -> queued import -> summary. Every step re-checks that the import is visible to the user. */
class ImportController extends Controller
{
    use CrmSupport;

    public function __construct(private readonly ImportService $service, private readonly ImportProcessor $processor) {}

    public function index(Request $request): Response
    {
        $imports = $this->visible($request)->with('user:id,name')->orderByDesc('created_at')->limit(30)->get();

        return Inertia::render('Crm/Contacts/Import', ['import' => null, 'history' => $imports->map(fn ($i) => $this->state($i))->all(), 'options' => $this->options(), 'fields' => array_keys(ColumnDetector::FIELDS), 'xlsx' => RowReader::xlsxAvailable()]);
    }

    public function show(Request $request, MarketingImport $import): Response
    {
        $this->authorizeImport($request, $import);
        $import->load('user:id,name');

        return Inertia::render('Crm/Contacts/Import', ['import' => $this->state($import) + $this->service->inspect($import), 'history' => [], 'options' => $this->options(), 'fields' => array_keys(ColumnDetector::FIELDS), 'xlsx' => RowReader::xlsxAvailable()]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:8192']]);
        $import = $this->service->upload($request->file('file'), $request->user());
        $import->load('user:id,name');

        return response()->json($this->state($import) + $this->service->inspect($import), 201);
    }

    /** Saves mapping + options and returns the whole-file dry run (nothing is imported yet). */
    public function preview(Request $request, MarketingImport $import): JsonResponse
    {
        $this->authorizeImport($request, $import);
        $d = $this->validated($request);
        $this->service->configure($import, $d['mapping'], $d['options'] ?? [], (bool) ($d['confirm_consent'] ?? false), $request->user());
        $scan = $this->processor->scan($import);

        return response()->json(['import' => $this->state($import->refresh()), 'scan' => $scan]);
    }

    public function start(Request $request, MarketingImport $import): JsonResponse
    {
        $this->authorizeImport($request, $import);
        $d = $this->validated($request);
        $this->service->configure($import, $d['mapping'], $d['options'] ?? [], (bool) ($d['confirm_consent'] ?? false), $request->user());
        $this->service->start($import);

        return response()->json($this->state($import->refresh()));
    }

    public function progress(Request $request, MarketingImport $import): JsonResponse
    {
        $this->authorizeImport($request, $import);

        return response()->json($this->state($import));
    }

    /** CSV of every row that is invalid or a duplicate, with the reason, for correction and re-upload. */
    public function errors(Request $request, MarketingImport $import): StreamedResponse
    {
        $this->authorizeImport($request, $import);
        $header = $this->service->inspect($import)['header'];

        return response()->streamDownload(function () use ($import, $header): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(['Row', 'Problem'], $header), ',', '"', '\\');

            foreach ($this->processor->problems($import) as $r) {
                fputcsv($out, array_merge([$r['row'], $r['status'].': '.$r['reason']], $r['cells']), ',', '"', '\\');
            }

            fclose($out);
        }, 'import-problems-'.substr((string) $import->id, 0, 8).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Mobile', 'Email', 'Tags', 'Consent', 'Notes'], ',', '"', '\\');
            fputcsv($out, ['Ayesha Khan', '0300-1234567', 'ayesha@example.com', 'old-students, ms-office', 'yes', 'Completed MS Office 2023'], ',', '"', '\\');
            fputcsv($out, ['Bilal Ahmed', '0321 7654321', '', 'walk-in', 'no', ''], ',', '"', '\\');
            fclose($out);
        }, 'contacts-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'integer', 'min:0', 'max:200'],
            'options' => ['nullable', 'array'],
            'options.tags' => ['nullable', 'array', 'max:10'],
            'options.tags.*' => ['string', 'max:40'],
            'options.source' => ['nullable', 'in:'.implode(',', MarketingContact::SOURCES)],
            'options.consent_channels' => ['nullable', 'array'],
            'options.consent_channels.*' => ['in:sms,whatsapp,email'],
            'confirm_consent' => ['nullable', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function state(MarketingImport $i): array
    {
        return [
            'id' => $i->id, 'filename' => $i->filename, 'format' => $i->format, 'status' => $i->status, 'total' => $i->total_rows, 'processed' => $i->processed_rows, 'new' => $i->new_count,
            'duplicate' => $i->duplicate_count, 'invalid' => $i->invalid_count, 'error' => $i->error, 'mapping' => $i->mapping, 'options' => $i->options,
            'consent_confirmed_at' => $i->consent_confirmed_at?->toIso8601String(), 'created_at' => $i->created_at?->toIso8601String(), 'finished_at' => $i->finished_at?->toIso8601String(),
            'by' => $i->relationLoaded('user') ? $i->user?->name : null,
        ];
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return ['sources' => MarketingContact::SOURCES, 'max_rows' => RowReader::MAX_ROWS];
    }

    /** Imports of the user's branches (and institute-wide ones). */
    private function visible(Request $request)
    {
        $tenant = app(CurrentTenant::class);
        $q = MarketingImport::query();
        $current = $tenant->branchId();

        return $current !== null
            ? $q->where(fn ($w) => $w->where('branch_id', $current)->orWhereNull('branch_id'))
            : $q->where(fn ($w) => $w->whereIn('branch_id', $this->accessibleBranches($request))->orWhereNull('branch_id'));
    }

    private function authorizeImport(Request $request, MarketingImport $import): void
    {
        abort_unless($this->visible($request)->whereKey($import->getKey())->exists(), 404);
    }
}
