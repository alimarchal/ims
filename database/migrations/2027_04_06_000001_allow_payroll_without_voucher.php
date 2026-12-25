<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | A payroll with nothing to book (every fee left out, all amounts zero) is approved without a voucher, so the next month can be made.
 | A draft still never has one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_posted_chk;
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_posted_chk CHECK (status <> 'draft' OR journal_entry_id IS NULL);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        // NOT VALID: payrolls approved without a voucher in the meantime stay readable
        DB::unprepared(<<<'SQL'
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_posted_chk;
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_posted_chk CHECK ((status = 'draft') = (journal_entry_id IS NULL)) NOT VALID;
SQL);
    }
};
