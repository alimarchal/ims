<?php

namespace App\Models\Online;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A public campaign link (short URL `/j/{code}`): which page it opens, the branch it belongs to (NULL = visitor picks), the channel and
 * UTM tags stored on every submission, an optional coupon prefill. The tenant of every public request is resolved from this row.
 */
class OnlineLink extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    public const PAGES = ['register', 'book', 'courses', 'offer'];

    public const CHANNELS = ['facebook', 'whatsapp', 'sms', 'qr', 'instagram', 'website', 'other'];

    public bool $branchOptional = true;

    protected $table = 'online_links';

    protected $fillable = ['name', 'page', 'channel', 'utm_source', 'utm_medium', 'utm_campaign', 'coupon_code', 'expires_on'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean', 'expires_on' => 'immutable_date', 'visits' => 'integer', 'submissions' => 'integer'];
    }

    public function url(?string $page = null): string
    {
        return rtrim((string) config('app.url'), '/').'/j/'.$this->code.($page !== null && $page !== $this->page ? '/'.$page : '');
    }

    public function isLive(): bool
    {
        return $this->is_active && ($this->expires_on === null || $this->expires_on->endOfDay()->isFuture());
    }
}
