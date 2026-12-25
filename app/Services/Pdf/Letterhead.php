<?php

namespace App\Services\Pdf;

use App\Models\Branch;
use App\Models\Company;
use App\Services\Certificates\AssetPrep;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** What the shared print partials (resources/views/print) need: institute, branch, logo, who printed and when. */
final class Letterhead
{
    /** $branchId null = all branches of the current institute (the institute's own address is printed). @return array<string, mixed> */
    public static function data(?string $branchId, ?string $printedBy = null): array
    {
        $company = Company::query()->find(app(CurrentTenant::class)->companyId());
        $branch = $branchId !== null && $company !== null
            ? Branch::withoutGlobalScopes()->where('company_id', $company->id)->find($branchId) : null;

        return [
            'company' => $company, 'branch' => $branch, 'logo' => self::logo($company),
            'printed_at' => now()->format('d-M-Y H:i'), 'printed_by' => $printedBy ?? auth()->user()?->name,
        ];
    }

    public static function logo(?Company $company): ?string
    {
        if ($company?->logo_path === null) {
            return null;
        }
        try {
            $disk = Storage::disk('public');
            if ($disk->exists($company->logo_path)) {
                $raw = (string) $disk->get($company->logo_path);

                return AssetPrep::rawOnPaper($raw) ?? 'data:'.($disk->mimeType($company->logo_path) ?: 'image/png').';base64,'.base64_encode($raw);
            }
        } catch (Throwable) {
            // a missing logo never blocks a report
        }

        return null;
    }
}
