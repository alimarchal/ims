<?php

namespace App\Http\Controllers\Promotions;

use App\Http\Controllers\Controller;
use App\Models\Promotions\Offer;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

abstract class PromotionsController extends Controller
{
    /** An offer scoped to other branches only is invisible (404) to staff of the branches it does not cover. */
    protected function visible(Offer $offer): Offer
    {
        abort_unless(Offer::query()->visible()->whereKey($offer->id)->exists(), 404);

        return $offer;
    }

    /** Offer status from its scheme dates. */
    protected function status(bool $paused, bool $active, ?string $from, ?string $to): string
    {
        $today = now()->toDateString();

        return match (true) {
            $paused || ! $active => 'paused',
            $from !== null && $from > $today => 'upcoming',
            $to !== null && $to < $today => 'ended',
            default => 'active',
        };
    }

    /** @return array<string, mixed> */
    protected function offerCard(Offer $o, object $scheme, array $kinds, array $stats): array
    {
        return [
            'id' => $o->id, 'name' => $o->name, 'design' => $o->design, 'accent' => $o->accent,
            'type' => $scheme->type, 'value' => (string) $scheme->value, 'kinds' => $kinds,
            'valid_from' => $scheme->valid_from, 'valid_to' => $scheme->valid_to, 'max_redemptions' => $scheme->max_redemptions,
            'one_per_student' => $o->one_per_student, 'stackable' => $o->stackable, 'requires_approval' => (bool) $scheme->requires_approval,
            'status' => $this->status($o->is_paused, (bool) $scheme->is_active, $scheme->valid_from, $scheme->valid_to),
            'stats' => $stats,
        ];
    }

    protected function tenant(): CurrentTenant
    {
        return app(CurrentTenant::class);
    }

    /** @return list<array{value: string, label: string}> */
    protected function options(string $table, string $labelCol = 'name', bool $branchLimited = false): array
    {
        $q = DB::table($table)->where('company_id', $this->tenant()->companyId())->orderBy($labelCol);
        if ($branchLimited) {
            $q->whereIn('id', $this->tenant()->accessibleBranchIds() ?: ['00000000-0000-0000-0000-000000000000']);
        }

        return $q->get(['id', $labelCol])->map(fn ($r) => ['value' => $r->id, 'label' => $r->{$labelCol}])->all();
    }
}
