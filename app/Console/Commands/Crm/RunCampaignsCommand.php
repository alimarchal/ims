<?php

namespace App\Console\Commands\Crm;

use App\Jobs\Crm\SendCampaign;
use App\Models\Crm\Campaign;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;

class RunCampaignsCommand extends Command
{
    protected $signature = 'ims:crm:run-campaigns';

    protected $description = 'Start campaigns whose scheduled time has come.';

    public function handle(CurrentTenant $tenant): int
    {
        $n = 0;

        $tenant->withoutTenancy(function () use (&$n): void {
            foreach (Campaign::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->limit(20)->get() as $c) {
                // claim it first: two schedulers must not start the same campaign
                $claimed = Campaign::withoutGlobalScopes()->whereKey($c->id)->where('status', 'scheduled')->update(['status' => 'running', 'started_at' => now()]);

                if ($claimed === 1) {
                    SendCampaign::dispatch((string) $c->company_id, (string) $c->id, $c->branch_id ? (string) $c->branch_id : null);
                    $n++;
                }
            }
        });

        $this->info("started: {$n}");

        return self::SUCCESS;
    }
}
