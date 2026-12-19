<?php

namespace App\Jobs\Crm;

use App\Models\Crm\MarketingImport;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Crm\Import\ImportProcessor;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Imports one uploaded file in chunks of 500 rows, updating progress after every chunk (resumable). */
class ProcessMarketingImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public readonly string $companyId, public readonly string $importId) {}

    public function handle(CurrentTenant $tenant, ImportProcessor $processor, Notifier $notifier): void
    {
        $tenant->runAs($this->companyId, null, function () use ($processor, $notifier): void {
            $import = MarketingImport::query()->find($this->importId);

            if ($import === null || in_array($import->status, ['done', 'cancelled'], true)) {
                return;
            }

            try {
                $processor->run($import);
            } catch (\Throwable $e) {
                $import->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 480), 'finished_at' => now()])->save();
                $this->tell($notifier, $import, 'error', 'Import failed', 'استیراد ناکام');
                report($e);

                return;
            }

            $this->tell($notifier, $import->refresh(), 'success', 'Import finished', 'امپورٹ مکمل');
        });
    }

    private function tell(Notifier $notifier, MarketingImport $import, string $level, string $en, string $ur): void
    {
        Notifier::safely(function () use ($notifier, $import, $level, $en, $ur): void {
            $user = $import->user_id ? User::query()->forCompany((string) $import->company_id)->find($import->user_id) : null;

            if ($user !== null) {
                $notifier->toUsers([$user], new ImsNotification(
                    level: $level, title: ['en' => $en, 'ur' => $ur], body: ['en' => $import->filename.': '.$import->new_count.' new, '.$import->duplicate_count.' duplicates, '.$import->invalid_count.' invalid', 'ur' => $import->filename],
                    url: '/crm/contacts/import/'.$import->id, companyId: (string) $import->company_id, branchId: $import->branch_id ? (string) $import->branch_id : null, dedupeKey: 'import:'.$import->id.':'.$level));
            }
        });
    }
}
