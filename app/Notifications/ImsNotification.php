<?php

namespace App\Notifications;

use App\Notifications\Channels\ImsDatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * Base in-app notification. `level` decides colour, icon and the sound the UI plays:
 *   success | error | warning | info | urgent (urgent = payment received, overdue spikes, anything needing action now).
 * Texts are bilingual ({en, ur}); the UI picks one by the user's language. `dedupeKey` makes sending idempotent per user.
 *
 *     $notifier->toPermission('payments.view', $companyId, $branchId, new ImsNotification(
 *         level: 'urgent', title: ['en' => 'Payment received', 'ur' => 'ادائیگی موصول'], body: [...], url: '/payments/'.$id,
 *         companyId: $companyId, branchId: $branchId, dedupeKey: 'payment:'.$id));
 */
class ImsNotification extends Notification
{
    public const LEVELS = ['success', 'error', 'warning', 'info', 'urgent'];

    /**
     * @param  array{en: string, ur?: string}  $title
     * @param  array{en: string, ur?: string}  $body
     */
    public function __construct(
        public readonly string $level,
        public readonly array $title,
        public readonly array $body = ['en' => ''],
        public readonly ?string $url = null,
        public readonly ?string $icon = null,
        public readonly ?string $companyId = null,
        public readonly ?string $branchId = null,
        public readonly ?string $dedupeKey = null,
    ) {
        if (! in_array($level, self::LEVELS, true)) {
            throw new \InvalidArgumentException('Unknown notification level: '.$level);
        }
    }

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [ImsDatabaseChannel::class];
    }

    /** Payload stored in `notifications.data` (what the UI renders). */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title + ['ur' => $this->title['en']],
            'body' => $this->body + ['ur' => $this->body['en'] ?? ''],
            'url' => $this->url,
            'icon' => $this->icon,
        ];
    }
}
