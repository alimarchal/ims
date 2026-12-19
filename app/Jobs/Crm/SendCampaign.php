<?php

namespace App\Jobs\Crm;

use App\Models\Crm\Campaign;
use App\Services\Crm\Campaigns\CampaignRunner;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Expands a campaign into outbox rows (restart-safe: recipients already recorded are skipped). */
class SendCampaign implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public readonly string $companyId, public readonly string $campaignId, public readonly ?string $branchId) {}

    public function handle(CurrentTenant $tenant, CampaignRunner $runner): void
    {
        $tenant->runAs($this->companyId, $this->branchId, function () use ($runner): void {
            $campaign = Campaign::query()->find($this->campaignId);

            if ($campaign !== null && in_array($campaign->status, ['scheduled', 'running'], true)) {
                $runner->run($campaign);
            }
        });
    }

    public function failed(\Throwable $e): void
    {
        app(CurrentTenant::class)->withoutTenancy(fn () => Campaign::withoutGlobalScopes()->whereKey($this->campaignId)->update(['status' => 'failed']));
    }
}
