<?php

namespace App\Models\Promotions;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Fee\DiscountScheme;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * A marketing offer: wording, scope and card design around ONE billing discount scheme. Table `offers`.
 * Scope lists (offer_branches / offer_programs / offer_courses): no rows = no restriction.
 */
class Offer extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    public const DESIGNS = ['classic', 'bold', 'ticket', 'minimal'];

    protected $table = 'offers';

    protected $fillable = ['name', 'headline_en', 'headline_ur', 'terms_en', 'terms_ur', 'design', 'accent', 'one_per_student', 'stackable', 'is_paused'];

    protected function casts(): array
    {
        return ['one_per_student' => 'boolean', 'stackable' => 'boolean', 'is_paused' => 'boolean'];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DiscountScheme::class, 'discount_scheme_id');
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    /** Offers the signed-in user may see: for everywhere, or for at least one of the branches they can access. */
    public function scopeVisible(Builder $q): Builder
    {
        $mine = app(CurrentTenant::class)->accessibleBranchIds();

        return $q->where(fn ($w) => $w->whereNotExists(fn ($s) => $s->from('offer_branches as ob')->whereColumn('ob.offer_id', 'offers.id'))
            ->orWhereExists(fn ($s) => $s->from('offer_branches as ob')->whereColumn('ob.offer_id', 'offers.id')->whereIn('ob.branch_id', $mine ?: ['00000000-0000-0000-0000-000000000000'])));
    }

    /** @return list<string> */
    public function scopeIds(string $table, string $column): array
    {
        return DB::table($table)->where('offer_id', $this->id)->pluck($column)->all();
    }
}
