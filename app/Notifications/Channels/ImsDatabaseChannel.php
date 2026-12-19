<?php

namespace App\Notifications\Channels;

use App\Notifications\ImsNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the Laravel `notifications` row including the IMS columns (company, branch, level, dedupe key).
 * ON CONFLICT DO NOTHING on (user, dedupe_key): the same alert is never stored twice for one user.
 */
class ImsDatabaseChannel
{
    public function send(object $notifiable, ImsNotification $notification): void
    {
        $now = now();

        DB::table('notifications')->insertOrIgnore([
            'id' => $notification->id ?? (string) Str::uuid(),
            'company_id' => $notification->companyId ?? $notifiable->company_id,
            'branch_id' => $notification->branchId,
            'type' => $notification::class,
            'level' => $notification->level,
            'dedupe_key' => $notification->dedupeKey,
            'notifiable_type' => $notifiable->getMorphClass(),
            'notifiable_id' => (string) $notifiable->getKey(),
            'data' => json_encode($notification->toArray($notifiable), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
