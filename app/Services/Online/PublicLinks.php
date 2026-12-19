<?php

namespace App\Services\Online;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Online\OnlineLink;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the tenant of a public request from the link code ONLY (never from a company / branch id sent by the browser) and lists the
 * branches a link may serve: its own branch, or (company-wide link) every active branch that switched the page on.
 */
final class PublicLinks
{
    public static function find(string $code): ?OnlineLink
    {
        if (preg_match('/^[A-Za-z0-9]{4,16}$/', $code) !== 1) {
            return null;
        }

        $link = app(CurrentTenant::class)->withoutTenancy(fn () => OnlineLink::withoutGlobalScopes()->where('code', $code)->first());

        if ($link === null || ! $link->isLive()) {
            return null;
        }

        $companyActive = DB::table('companies')->where('id', $link->company_id)->value('is_active');

        return $companyActive === false ? null : $link;
    }

    /**
     * Branches of the link where `$page` is switched on, in display order.
     *
     * @return list<array{id: string, name: string, city: ?string, address: ?string, phone: ?string}>
     */
    public static function branches(OnlineLink $link, string $page): array
    {
        $rows = app(CurrentTenant::class)->withoutTenancy(fn () => Branch::withoutGlobalScopes()->where('company_id', $link->company_id)->where('is_active', true)->whereNull('deleted_at')
            ->when($link->branch_id, fn ($q) => $q->where('id', $link->branch_id))
            ->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'city', 'address', 'phone']));

        return $rows->filter(fn (Branch $b) => OnlineSettings::enabled((string) $link->company_id, (string) $b->id, $page))
            ->map(fn (Branch $b) => ['id' => (string) $b->id, 'name' => (string) $b->name, 'city' => $b->city, 'address' => $b->address, 'phone' => $b->phone])->values()->all();
    }

    /** The branch the visitor chose, if the link may serve it for this page. */
    public static function branchFor(OnlineLink $link, string $page, ?string $chosen): ?string
    {
        $ids = array_column(self::branches($link, $page), 'id');

        if ($link->branch_id !== null || count($ids) === 1) {
            return $ids[0] ?? null;
        }

        return is_string($chosen) && in_array($chosen, $ids, true) ? $chosen : null;
    }

    /** @return array{name: string, short_name: ?string, logo_url: ?string, phone: ?string} */
    public static function institute(string $companyId): array
    {
        $c = app(CurrentTenant::class)->withoutTenancy(fn () => Company::withoutGlobalScopes()->find($companyId));

        return ['name' => (string) $c?->name, 'short_name' => $c?->short_name, 'logo_url' => $c?->logoUrl(), 'phone' => $c?->phone ?? null];
    }

    /** UTM / channel captured with a submission (link tags win; query tags of the visit fill the gaps; values are clipped). @return array<string, string> */
    public static function utm(OnlineLink $link, array $query): array
    {
        $out = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $k) {
            $v = $link->getAttribute($k) ?? ($query[$k] ?? null);
            if (is_string($v) && trim($v) !== '') {
                $out[$k] = mb_substr(preg_replace('/[^\pL\pN _.\-]/u', '', trim($v)) ?? '', 0, 80);
            }
        }

        return array_filter($out, fn ($v) => $v !== '');
    }
}
