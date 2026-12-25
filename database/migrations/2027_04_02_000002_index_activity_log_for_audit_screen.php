<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Audit log screen: newest first per institute, narrowed by date, person, event, branch or record type.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE INDEX IF NOT EXISTS activity_log_company_id_desc_idx ON activity_log (company_id, id DESC);
CREATE INDEX IF NOT EXISTS activity_log_company_causer_idx ON activity_log (company_id, causer_id, id DESC);
CREATE INDEX IF NOT EXISTS activity_log_company_event_idx ON activity_log (company_id, event, id DESC);
CREATE INDEX IF NOT EXISTS activity_log_company_branch_idx ON activity_log (company_id, branch_id, id DESC);
CREATE INDEX IF NOT EXISTS activity_log_company_subject_idx ON activity_log (company_id, subject_type, id DESC);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS activity_log_company_subject_idx;
DROP INDEX IF EXISTS activity_log_company_branch_idx;
DROP INDEX IF EXISTS activity_log_company_event_idx;
DROP INDEX IF EXISTS activity_log_company_causer_idx;
DROP INDEX IF EXISTS activity_log_company_id_desc_idx;
SQL);
    }
};
