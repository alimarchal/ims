<?php

namespace App\Services\Crm\Import;

use App\Exceptions\RuleViolation;
use App\Jobs\Crm\ProcessMarketingImport;
use App\Models\Crm\MarketingImport;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Upload -> auto-detect columns -> mapping -> preview -> (consent confirmation) -> queued job. */
final class ImportService
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private readonly CurrentTenant $tenant, private readonly ImportProcessor $processor) {}

    public function upload(UploadedFile $file, User $by): MarketingImport
    {
        try {
            $format = RowReader::formatOf((string) $file->getClientOriginalName());
        } catch (\RuntimeException) {
            throw RuleViolation::because('import_format', __('Upload a .csv or .xlsx file. (Old .xls files: save as .xlsx or .csv first.)'));
        }

        if ($format === 'xlsx' && ! RowReader::xlsxAvailable()) {
            throw RuleViolation::because('import_xlsx_unavailable', __('Reading Excel files needs the PHP zip extension on this server. Save the sheet as CSV and upload that instead.'));
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw RuleViolation::because('import_too_big', __('The file is larger than 8 MB. Split it into smaller files.'));
        }

        $company = (string) $this->tenant->companyId();
        $id = (string) Str::uuid7();
        $path = Storage::disk('local')->putFileAs('crm/imports/'.$company, $file, $id.'.'.$format);

        if ($format === 'xlsx' && ! $this->looksLikeZip(Storage::disk('local')->path((string) $path))) {
            Storage::disk('local')->delete((string) $path);

            throw RuleViolation::because('import_format', __('This does not look like a real .xlsx file.'));
        }

        $import = new MarketingImport;
        $import->forceFill(['id' => $id, 'branch_id' => $this->tenant->branchId(), 'user_id' => $by->id, 'filename' => mb_substr((string) $file->getClientOriginalName(), 0, 190),
            'path' => $path, 'format' => $format, 'status' => 'uploaded', 'mapping' => [], 'options' => ['tags' => [], 'source' => 'import', 'consent_channels' => []]]);

        $info = $this->inspect($import);

        if ($info['header'] === []) {
            Storage::disk('local')->delete((string) $path);

            throw RuleViolation::because('import_empty', __('The file is empty.'));
        }

        $import->mapping = ColumnDetector::detect($info['header']);
        $import->total_rows = $info['total'];
        $import->save();

        return $import;
    }

    /** @return array{header: list<string>, sample: list<list<string>>, total: int} */
    public function inspect(MarketingImport $import): array
    {
        $header = [];
        $sample = [];
        $total = 0;

        try {
            foreach (RowReader::rows(Storage::disk('local')->path($import->path), $import->format) as $n => $row) {
                if ($n === 1) {
                    $header = $row;

                    continue;
                }

                $total++;

                if (count($sample) < 5) {
                    $sample[] = $row;
                }
            }
        } catch (\Throwable) {
            throw RuleViolation::because('import_unreadable', __('This file could not be read. Check that it is a normal CSV or XLSX sheet.'));
        }

        return ['header' => $header, 'sample' => $sample, 'total' => min($total, RowReader::MAX_ROWS)];
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @param  array<string, mixed>  $options  tags[], source, consent_channels[]
     */
    public function configure(MarketingImport $import, array $mapping, array $options, bool $confirmConsent, User $by): MarketingImport
    {
        if ($import->status !== 'uploaded') {
            throw RuleViolation::because('import_started', __('This import has already been started.'));
        }

        $clean = [];

        foreach (array_keys(ColumnDetector::FIELDS) as $f) {
            $v = $mapping[$f] ?? null;
            $clean[$f] = $v === null || $v === '' ? null : (int) $v;
        }

        if ($clean['phone'] === null && $clean['email'] === null) {
            throw RuleViolation::because('import_no_columns', __('Choose which column holds the mobile number or the e-mail.'));
        }

        $channels = array_values(array_intersect((array) ($options['consent_channels'] ?? []), ['sms', 'whatsapp', 'email']));

        if ($channels !== [] && ! $confirmConsent) {
            throw RuleViolation::because('import_consent_required', __('Tick the confirmation that these contacts agreed to receive messages, or switch every channel off. Contacts without consent are stored but never messaged.'));
        }

        $import->forceFill([
            'mapping' => $clean,
            'options' => ['tags' => array_values(array_filter(array_map(fn ($t) => RowParser::tag((string) $t), (array) ($options['tags'] ?? [])))), 'source' => (string) ($options['source'] ?? 'import'), 'consent_channels' => $channels],
            'consent_confirmed_at' => $channels !== [] ? now() : null,
            'consent_confirmed_by' => $channels !== [] ? $by->id : null,
        ])->save();

        return $import;
    }

    public function start(MarketingImport $import): MarketingImport
    {
        if ($import->status !== 'uploaded') {
            throw RuleViolation::because('import_started', __('This import has already been started.'));
        }

        $import->forceFill(['status' => 'queued', 'processed_rows' => 0, 'new_count' => 0, 'duplicate_count' => 0, 'invalid_count' => 0])->save();
        ProcessMarketingImport::dispatch((string) $import->company_id, (string) $import->id);

        return $import;
    }

    private function looksLikeZip(string $path): bool
    {
        return (string) @file_get_contents($path, false, null, 0, 2) === 'PK';
    }
}
