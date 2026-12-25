<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\DiscountType;
use App\Enums\FeeKind;
use App\Http\Requests\Catalog\DiscountSchemeRequest;
use App\Models\Fee\DiscountScheme;
use App\Models\Fee\DiscountSchemeFeeKind;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class DiscountSchemeController extends CatalogController
{
    public function index(Request $request): Response
    {
        $schemes = QueryBuilder::for(DiscountScheme::query()->with('feeKinds:id,discount_scheme_id,fee_kind')->withCount('redemptions'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('name', Sql::ilike(), '%'.$v.'%')->orWhere('code', Sql::ilike(), '%'.$v.'%')->orWhere('coupon_code', Sql::ilike(), '%'.$v.'%'))),
                AllowedFilter::callback('kind', fn ($q, $v) => $q->whereHas('feeKinds', fn ($w) => $w->whereIn('fee_kind', array_intersect((array) $v, FeeKind::values())))),
                AllowedFilter::callback('coupon', fn ($q) => $q->whereNotNull('coupon_code')),
                AllowedFilter::callback('approval', fn ($q) => $q->where('requires_approval', true)),
                AllowedFilter::callback('validity', fn ($q, $v) => match ($v) {
                    'running' => $q->where(fn ($w) => $w->whereNull('valid_from')->orWhere('valid_from', '<=', today()))->where(fn ($w) => $w->whereNull('valid_to')->orWhere('valid_to', '>=', today())),
                    'upcoming' => $q->where('valid_from', '>', today()),
                    'expired' => $q->where('valid_to', '<', today()),
                    default => $q,
                }),
                $this->statusFilter(),
                AllowedFilter::callback('type', fn ($q, $v) => $q->whereIn('type', array_intersect((array) $v, DiscountType::values()))),
            ])
            ->allowedSorts(['name', 'value', AllowedSort::callback('valid_to', fn ($q, bool $desc) => $q->orderByRaw(Sql::order('valid_to', $desc)))])->defaultSort('name')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Catalog/Fees/Discounts', [
            'schemes' => $this->page($schemes, fn (DiscountScheme $s) => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'type' => $s->type->value, 'value' => (string) $s->value,
                'valid_from' => $s->valid_from?->toDateString(), 'valid_to' => $s->valid_to?->toDateString(), 'coupon_code' => $s->coupon_code,
                'max_redemptions' => $s->max_redemptions, 'redemptions' => $s->redemptions_count, 'requires_approval' => $s->requires_approval, 'is_active' => $s->is_active,
                'fee_kinds' => $s->feeKinds->map(fn ($k) => $k->fee_kind->value)->values(),
            ]),
            'kinds' => FeeKind::values(),
            'can' => ['manage' => $request->user()->can('fees.discounts.manage')],
        ]);
    }

    public function store(DiscountSchemeRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $scheme = DB::transaction(function () use ($data) {
            $scheme = new DiscountScheme;
            $scheme->fill(collect($data)->except('fee_kinds')->all() + ['is_active' => true])->save();
            $this->syncKinds($scheme, $data['fee_kinds']);

            return $scheme;
        });
        $audit->log('discount_scheme.created', $scheme, $data);

        return back()->with('success', __('Discount :name added.', ['name' => $scheme->name]));
    }

    public function update(DiscountSchemeRequest $request, DiscountScheme $scheme, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $old = $scheme->only(['code', 'name', 'type', 'value', 'valid_from', 'valid_to', 'coupon_code', 'max_redemptions', 'requires_approval', 'is_active']);
        DB::transaction(function () use ($scheme, $data) {
            $scheme->fill(collect($data)->except('fee_kinds')->all())->save();
            $this->syncKinds($scheme, $data['fee_kinds']);
        });
        $audit->log('discount_scheme.updated', $scheme, ['old' => $old, 'new' => $data]);

        return back()->with('success', __('Discount saved. Students who already received it keep their granted value.'));
    }

    public function status(Request $request, DiscountScheme $scheme, AuditLogger $audit): RedirectResponse
    {
        return $this->setActive($request, $scheme, 'discount_scheme', $audit);
    }

    /** @param list<string> $kinds */
    private function syncKinds(DiscountScheme $scheme, array $kinds): void
    {
        DiscountSchemeFeeKind::query()->where('discount_scheme_id', $scheme->id)->whereNotIn('fee_kind', $kinds)->delete();
        $have = DiscountSchemeFeeKind::query()->where('discount_scheme_id', $scheme->id)->pluck('fee_kind')->map(fn ($k) => $k->value)->all();
        foreach (array_diff($kinds, $have) as $kind) {
            (new DiscountSchemeFeeKind)->fill(['discount_scheme_id' => $scheme->id, 'fee_kind' => $kind])->save();
        }
    }
}
