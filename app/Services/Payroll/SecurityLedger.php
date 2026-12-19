<?php

namespace App\Services\Payroll;

use Illuminate\Support\Facades\DB;

/** Security deposit balances: retained (posted runs) - released (posted runs) - refunded (cash). */
final class SecurityLedger
{
    public static function balanceCents(string $companyId, string $profileId, ?string $branchId = null): int
    {
        $rows = DB::table('payroll_security_entries')->where('company_id', $companyId)->where('profile_id', $profileId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('kind')->selectRaw('kind, SUM(amount) AS total')->pluck('total', 'kind');

        return Paisa::of($rows['retain'] ?? 0) - Paisa::of($rows['release'] ?? 0) - Paisa::of($rows['refund'] ?? 0);
    }
}
