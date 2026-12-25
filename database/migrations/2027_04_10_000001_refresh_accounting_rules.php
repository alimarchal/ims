<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Accounting package 3.10: its new database rules (an unbalanced entry is refused) come only with its sync command, not with its
 * migrations, so a database that was built with 3.9 gets them here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Artisan::call('accounting:sync-db-objects') !== 0) {
            throw new RuntimeException(Artisan::output());
        }
    }

    public function down(): void
    {
        // the rules also fit the tables of 3.9
    }
};
