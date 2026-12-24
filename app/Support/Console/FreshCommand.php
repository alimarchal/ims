<?php

namespace App\Support\Console;

use Database\Seeders\EmptySetupSeeder;
use Illuminate\Database\Console\Migrations\FreshCommand as BaseFreshCommand;
use Illuminate\Database\Migrations\Migrator;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Laravel's own migrate:fresh with one more switch, `--empty`: seed a real, empty institute (all master data, the owner login,
 * no people and no money) instead of the demo data. Without the switch nothing changes; the production confirmation, `--force`
 * and DB::prohibitDestructiveCommands() are inherited. Bound over the framework command in AppServiceProvider.
 */
#[AsCommand(name: 'migrate:fresh')]
class FreshCommand extends BaseFreshCommand
{
    public function __construct(Migrator $migrator)
    {
        $this->signature .= '
                    {--empty : Seed a ready-to-use institute with master data only (no students, no money, no demo staff)}';

        parent::__construct($migrator);
    }

    public function handle()
    {
        if (! $this->option('empty')) {
            return parent::handle();
        }

        if ($this->option('seeder')) {
            $this->components->error('--empty and --seeder cannot be used together.');

            return self::INVALID;
        }

        try {
            EmptySetupSeeder::setup(); // a wrong owner e-mail or password must fail BEFORE the tables are dropped
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::INVALID;
        }

        config(['ims.setup.empty' => true]); // read by DatabaseSeeder

        try {
            return parent::handle();
        } finally {
            config(['ims.setup.empty' => false]);
        }
    }

    protected function needsSeeding()
    {
        return $this->option('empty') || parent::needsSeeding();
    }
}
