<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * `php artisan ims:fresh --empty`: same as `migrate:fresh --seed --empty`, with options for the first institute and its owner.
 * Without --empty it is exactly `migrate:fresh --seed`. migrate:fresh asks for the production confirmation.
 */
class FreshInstallCommand extends Command
{
    protected $signature = 'ims:fresh
        {--empty : Master data and the owner login only: no students, no money, no demo staff}
        {--company= : Institute name (with --empty)}
        {--short-name= : Short name used in numbers (with --empty)}
        {--city=}
        {--branch-name=} {--branch-code=}
        {--owner-name=} {--owner-email=}
        {--owner-password= : Leave empty for a random temporary password, printed once}
        {--force : Skip the production confirmation}';

    protected $description = 'Wipe the database and set it up again (--empty: a real, empty institute)';

    public function handle(): int
    {
        foreach (['company', 'short-name', 'city', 'branch-name', 'branch-code', 'owner-name', 'owner-email', 'owner-password'] as $option) {
            if ($this->option($option) !== null) {
                config(['ims.setup.'.str_replace('-', '_', $option) => $this->option($option)]);
            }
        }

        return $this->call('migrate:fresh', array_filter([
            '--seed' => true,
            '--empty' => (bool) $this->option('empty'),
            '--force' => (bool) $this->option('force'),
        ]));
    }
}
