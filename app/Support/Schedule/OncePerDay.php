<?php

namespace App\Support\Schedule;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/**
 * Work of the night on a PC that is switched off at night. `dailyAt('02:10')` runs at that minute or not at all; here a command runs once a day at its
 * time, or as soon after it as the computer is on. After a failure it is tried again an hour later. The commands can be repeated without harm,
 * so a cleared cache costs nothing.
 */
final class OncePerDay
{
    private const RETRY_SECONDS = 3600;

    public static function command(string $command, string $at, int $overlapMinutes = 120): Event
    {
        $key = 'schedule:day:'.strtok($command, ' ');

        return Schedule::command($command)->everyFiveMinutes()->withoutOverlapping($overlapMinutes)->onOneServer()
            ->when(fn (): bool => now()->format('H:i') >= $at && Cache::get($key) !== now()->toDateString() && ! Cache::has($key.':wait'))
            ->onSuccess(fn () => Cache::forever($key, now()->toDateString()))
            ->onFailure(fn () => Cache::put($key.':wait', true, self::RETRY_SECONDS));
    }
}
