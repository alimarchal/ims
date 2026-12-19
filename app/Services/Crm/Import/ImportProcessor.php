<?php

namespace App\Services\Crm\Import;

use App\Models\Crm\MarketingContact;
use App\Models\Crm\MarketingImport;
use App\Services\Crm\DuplicateFinder;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Classifies rows (new / duplicate / invalid) and, when asked, writes the new ones. The same code path serves the validation preview
 * (write = false, whole file, nothing stored) and the queued job (write = true, chunk by chunk), so the preview never lies.
 */
final class ImportProcessor
{
    public const CHUNK = 500;

    public function __construct(private readonly DuplicateFinder $dupes, private readonly CurrentTenant $tenant) {}

    /** @return array<string, ?int> */
    public function map(MarketingImport $import): array
    {
        return array_replace(array_fill_keys(array_keys(ColumnDetector::FIELDS), null), array_map(fn ($v) => $v === null || $v === '' ? null : (int) $v, (array) $import->mapping));
    }

    /**
     * Whole-file dry run for the preview step.
     *
     * @return array{total: int, new: int, duplicate: int, invalid: int, sample: list<array<string, mixed>>, errors: list<array<string, mixed>>}
     */
    public function scan(MarketingImport $import, int $sample = 12, int $errorLimit = 100): array
    {
        $out = ['total' => 0, 'new' => 0, 'duplicate' => 0, 'invalid' => 0, 'sample' => [], 'errors' => []];

        foreach ($this->chunks($import, 0) as $chunk) {
            foreach ($this->classify($import, $chunk, $seenRef) as $r) {
                $out['total']++;
                $out[$r['status']]++;

                if (count($out['sample']) < $sample) {
                    $out['sample'][] = $r;
                }

                if ($r['status'] !== 'new' && count($out['errors']) < $errorLimit) {
                    $out['errors'][] = $r;
                }
            }
        }

        return $out;
    }

    /** Every non-new row with its reason, for the downloadable error file. @return \Generator<int, array<string, mixed>> */
    public function problems(MarketingImport $import): \Generator
    {
        foreach ($this->chunks($import, 0) as $chunk) {
            foreach ($this->classify($import, $chunk, $seenRef) as $r) {
                if ($r['status'] !== 'new') {
                    yield $r;
                }
            }
        }
    }

    /** Runs (or resumes) the import. Safe to call again after a crash: it continues after `processed_rows`. */
    public function run(MarketingImport $import): void
    {
        $import->forceFill(['status' => 'running', 'started_at' => $import->started_at ?? now(), 'error' => null])->save();
        $seen = [];
        $opts = (array) $import->options;

        foreach ($this->chunks($import, (int) $import->processed_rows) as $chunk) {
            $rows = $this->classify($import, $chunk, $seen);
            DB::transaction(function () use ($import, $rows, $opts): void {
                $this->write($import, $rows, $opts);
                $import->forceFill([
                    'processed_rows' => $import->processed_rows + count($rows),
                    'new_count' => $import->new_count + count(array_filter($rows, fn ($r) => $r['status'] === 'new')),
                    'duplicate_count' => $import->duplicate_count + count(array_filter($rows, fn ($r) => $r['status'] === 'duplicate')),
                    'invalid_count' => $import->invalid_count + count(array_filter($rows, fn ($r) => $r['status'] === 'invalid')),
                ])->save();
            });
        }

        $import->forceFill(['status' => 'done', 'finished_at' => now()])->save();
    }

    /**
     * Data rows of the file in chunks of CHUNK, skipping the first `$skip` data rows (header excluded). Blank lines are ignored.
     *
     * @return \Generator<int, array<int, list<string>>> chunk => [spreadsheet row number => cells]
     */
    private function chunks(MarketingImport $import, int $skip): \Generator
    {
        $path = Storage::disk('local')->path($import->path);
        $buffer = [];
        $i = 0;

        foreach (RowReader::rows($path, $import->format) as $n => $row) {
            if ($n === 1) {
                continue;
            }

            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            if (++$i <= $skip) {
                continue;
            }

            $buffer[$n] = $row;

            if (count($buffer) >= self::CHUNK) {
                yield $buffer;
                $buffer = [];
            }

            if ($i >= RowReader::MAX_ROWS) {
                break;
            }
        }

        if ($buffer !== []) {
            yield $buffer;
        }
    }

    /**
     * @param  array<int, list<string>>  $chunk
     * @param  array<string, true>|null  $seen  in-file duplicate memory (by reference, lives for the whole run)
     * @return list<array<string, mixed>>
     */
    private function classify(MarketingImport $import, array $chunk, ?array &$seen): array
    {
        $seen ??= [];
        $map = $this->map($import);
        $parsed = [];

        foreach ($chunk as $n => $row) {
            $parsed[$n] = RowParser::parse($row, $map) + ['row' => $n, 'cells' => $row];
        }

        $existing = $this->dupes->existing(
            array_values(array_filter(array_column($parsed, 'phone'))),
            array_values(array_filter(array_column($parsed, 'email'))),
        );
        $out = [];

        foreach ($parsed as $n => $p) {
            $status = 'new';
            $reason = null;

            if ($p['errors'] !== []) {
                $status = 'invalid';
                $reason = $p['errors'][0];
            } else {
                $keys = array_values(array_filter([$p['phone'], $p['email']]));

                if (collect($keys)->contains(fn ($k) => isset($existing['student'][$k]))) {
                    [$status, $reason] = ['duplicate', 'student'];
                } elseif (collect($keys)->contains(fn ($k) => isset($existing['contact'][$k]))) {
                    [$status, $reason] = ['duplicate', 'contact'];
                } elseif (collect($keys)->contains(fn ($k) => isset($seen[$k]))) {
                    [$status, $reason] = ['duplicate', 'file'];
                } else {
                    foreach ($keys as $k) {
                        $seen[$k] = true;
                    }
                }
            }

            $out[] = ['row' => $n, 'status' => $status, 'reason' => $reason, 'name' => $p['name'], 'phone' => $p['phone'], 'email' => $p['email'], 'tags' => $p['tags'],
                'consent' => $p['consent'], 'notes' => $p['notes'], 'cells' => $p['cells'], 'existing' => $reason === 'contact'];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $opts
     */
    private function write(MarketingImport $import, array $rows, array $opts): void
    {
        $now = now();
        $channels = array_values(array_intersect((array) ($opts['consent_channels'] ?? []), ['sms', 'whatsapp', 'email']));
        $confirmed = $import->consent_confirmed_at !== null;
        $baseTags = array_values(array_filter(array_map(fn ($t) => RowParser::tag((string) $t), (array) ($opts['tags'] ?? []))));
        $source = in_array($opts['source'] ?? '', MarketingContact::SOURCES, true) ? $opts['source'] : 'import';
        $contacts = [];
        $tags = [];

        foreach ($rows as $r) {
            $rowTags = array_values(array_unique(array_merge($baseTags, $r['tags'])));

            if ($r['status'] === 'new') {
                $id = (string) Str::uuid7();
                // consent: only when the person confirmed it for this import; a consent column (yes/no per row) narrows it down
                $agreed = $confirmed && $channels !== [] && ($r['consent'] ?? true) !== false;
                $contacts[] = [
                    'id' => $id, 'company_id' => $import->company_id, 'branch_id' => $import->branch_id, 'name' => $r['name'], 'phone' => $r['phone'], 'email' => $r['email'], 'source' => $source,
                    'notes' => $r['notes'], 'sms_consent' => $agreed && in_array('sms', $channels, true) && $r['phone'] !== null,
                    'whatsapp_consent' => $agreed && in_array('whatsapp', $channels, true) && $r['phone'] !== null, 'email_consent' => $agreed && in_array('email', $channels, true) && $r['email'] !== null,
                    'consent_at' => $agreed ? $now : null, 'consent_source' => $agreed ? 'import:'.$import->id : null, 'import_id' => $import->id, 'created_by' => $import->user_id,
                    'created_at' => $now, 'updated_at' => $now,
                ];

                foreach ($rowTags as $t) {
                    $tags[] = ['company_id' => $import->company_id, 'contact_id' => $id, 'tag' => $t];
                }
            } elseif ($r['status'] === 'duplicate' && $r['reason'] === 'contact' && $rowTags !== []) {
                // the person is already a contact: keep their consent, just add the tags of this import
                $id = DB::table('marketing_contacts')->where('company_id', $import->company_id)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->when($r['phone'], fn ($x) => $x->orWhere('phone', $r['phone']))->when($r['email'], fn ($x) => $x->orWhere('email', $r['email'])))->value('id');

                foreach ($id ? $rowTags : [] as $t) {
                    $tags[] = ['company_id' => $import->company_id, 'contact_id' => $id, 'tag' => $t];
                }
            }
        }

        foreach (array_chunk($contacts, 200) as $part) {
            DB::table('marketing_contacts')->insertOrIgnore($part);
        }

        foreach (array_chunk($tags, 500) as $part) {
            DB::table('marketing_contact_tags')->insertOrIgnore($part);
        }
    }
}
