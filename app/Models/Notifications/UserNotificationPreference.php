<?php

namespace App\Models\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-user feedback preferences (sound, volume, quiet mode, reduced motion, muted levels). One row per user, owned by that user only.
 *
 * @property int $user_id
 */
class UserNotificationPreference extends Model
{
    protected $table = 'user_notification_preferences';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = ['user_id'];

    public const LEVELS = ['success', 'error', 'warning', 'info', 'urgent'];

    public const DEFAULTS = ['sound_enabled' => true, 'volume' => 70, 'quiet_mode' => false, 'reduced_motion' => false, 'muted_levels' => []];

    protected function casts(): array
    {
        return ['sound_enabled' => 'boolean', 'volume' => 'integer', 'quiet_mode' => 'boolean', 'reduced_motion' => 'boolean', 'muted_levels' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{sound_enabled: bool, volume: int, quiet_mode: bool, reduced_motion: bool, muted_levels: list<string>} */
    public static function forUser(User $user): array
    {
        $row = static::query()->find($user->id);

        return $row === null ? self::DEFAULTS : array_intersect_key($row->toArray(), self::DEFAULTS) + self::DEFAULTS;
    }
}
