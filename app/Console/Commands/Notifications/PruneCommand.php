<?php

namespace App\Console\Commands\Notifications;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneCommand extends Command
{
    protected $signature = 'ims:notifications:prune {--read-days= : keep read notifications this many days} {--unread-days= : keep unread ones this many days}';

    protected $description = 'Delete old in-app notifications (read ones sooner than unread ones).';

    public function handle(): int
    {
        $read = (int) ($this->option('read-days') ?: config('notifications.keep_read_days'));
        $unread = (int) ($this->option('unread-days') ?: config('notifications.keep_unread_days'));

        $a = DB::table('notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays($read))->delete();
        $b = DB::table('notifications')->where('created_at', '<', now()->subDays($unread))->delete();

        $this->info("Pruned {$a} read and {$b} old notifications.");

        return self::SUCCESS;
    }
}
