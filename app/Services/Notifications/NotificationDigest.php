<?php

namespace App\Services\Notifications;

use App\Notifications\ImsNotification;
use Closure;

/**
 * Collects alerts of one request / command / queue job and sends them when it ends: a group with one item sends that item's own alert,
 * a group with more sends ONE summary. So 200 students frozen together are one line in the bell, not 200 (NotificationServiceProvider
 * flushes; in a web request that is after the response was sent).
 */
final class NotificationDigest
{
    /** @var array<string, array{items: array<string, ImsNotification>, send: Closure, summary: Closure}> */
    private array $groups = [];

    /**
     * @param  string  $group  same kind of alert for the same recipients
     * @param  string  $item  what it is about (the same item twice counts once, the last alert wins)
     * @param  Closure(ImsNotification): mixed  $send
     * @param  Closure(int): ImsNotification  $summary  gets the number of items
     */
    public function add(string $group, string $item, ImsNotification $single, Closure $send, Closure $summary): void
    {
        $this->groups[$group]['items'][$item] = $single;
        $this->groups[$group]['send'] = $send;
        $this->groups[$group]['summary'] = $summary;
    }

    public function flush(): void
    {
        $groups = $this->groups;
        $this->groups = [];

        foreach ($groups as $g) {
            Notifier::safely(fn () => ($g['send'])(count($g['items']) === 1 ? reset($g['items']) : ($g['summary'])(count($g['items']))));
        }
    }
}
