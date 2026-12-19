<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Reports\Definitions\AdmissionsReport;
use App\Services\Reports\Definitions\BranchComparisonReport;
use App\Services\Reports\Definitions\CollectionEfficiencyReport;
use App\Services\Reports\Definitions\CourseProfitabilityReport;
use App\Services\Reports\Definitions\DefaultersReport;
use App\Services\Reports\Definitions\DiscountsReport;
use App\Services\Reports\Definitions\EnrolmentTrendReport;
use App\Services\Reports\Definitions\FeeCollectionReport;
use App\Services\Reports\Definitions\FeeRevisionImpactReport;
use App\Services\Reports\Definitions\PromotionsReport;
use App\Services\Reports\Definitions\SlotOccupancyReport;
use App\Services\Reports\Definitions\StrengthReport;

final class ReportRegistry
{
    /** @return array<string, Report> */
    public static function all(): array
    {
        $reports = [
            new FeeCollectionReport, new DefaultersReport, new AdmissionsReport, new StrengthReport,
            new SlotOccupancyReport, new DiscountsReport, new FeeRevisionImpactReport, new BranchComparisonReport, new PromotionsReport,
            // reporting module (docs/guides/reports.md)
            new CollectionEfficiencyReport, new EnrolmentTrendReport, new CourseProfitabilityReport,
        ];

        return collect($reports)->keyBy(fn (Report $r) => $r->key())->all();
    }

    /** @return array<string, Report> the reports this user may open */
    public static function visibleTo(User $user): array
    {
        return array_filter(self::all(), fn (Report $r) => $user->can('reports.view') && $user->can($r->permission()));
    }

    public static function find(string $key): ?Report
    {
        return self::all()[$key] ?? null;
    }
}
