<?php

namespace App\Console\Commands\Dashboard;

use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;

/**
 * `php artisan ims:demo`: a fresh DEMO install in one step (drops every table, migrates, seeds roles and the demo institute).
 * Destructive by design: it refuses to run in production without --force and asks for confirmation otherwise.
 */
class DemoCommand extends Command
{
    protected $signature = 'ims:demo {--students=300 : number of demo students (1-2000)} {--force : skip the confirmation and allow production}';

    protected $description = 'Wipe the database and install the demo institute (migrate:fresh + roles + demo data)';

    public function handle(): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Refusing to wipe a production database. Re-run with --force if you really mean it.');

            return self::FAILURE;
        }

        $students = max(1, min(2000, (int) $this->option('students')));

        if (! $this->option('force') && $this->input->isInteractive()
            && ! $this->confirm('This DROPS ALL TABLES in "'.config('database.connections.'.config('database.default').'.database').'" and installs demo data. Continue?', false)) {
            $this->warn('Cancelled. Nothing was changed.');

            return self::SUCCESS;
        }

        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        // The seeders and the event/queue listeners must see the freshly created tables, not a stale cache.
        $this->callSilently('cache:clear');

        $seeder = new DemoSeeder;
        $seeder->students = $students;
        $seeder->setContainer(app())->setCommand($this);
        $seeder->run();

        // Books for the demo institute and its documents in the ledger (both idempotent), so Accounts is not empty.
        $this->call('ims:accounting:provision');
        $this->call('ims:accounting:backfill');

        $this->newLine();
        $this->info('Demo institute ready ('.$students.' students). Sign in with:');
        $this->table(['Role', 'E-mail', 'Password'], [
            ['Owner (head office)', 'owner@demo.test', 'password'],
            ['Receptionist (Main)', 'reception.main@demo.test', 'password'],
            ['Teacher', 'teacher1@demo.test', 'password'],
        ]);
        $this->line('Change these passwords before using the system for real data.');

        return self::SUCCESS;
    }
}
