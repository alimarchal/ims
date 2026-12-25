<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// spatie/laravel-activitylog table. subject_id/causer_id are varchar so both uuid models and the bigint users fit.
// company_id/branch_id let the audit viewer filter per tenant. Name ends in `create_activity_log_table.php` (no re-publish).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        if (Schema::hasTable('activity_log')) {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE TABLE activity_log (
    id            bigserial PRIMARY KEY,
    company_id    uuid REFERENCES companies (id) ON DELETE CASCADE,
    branch_id     uuid,
    log_name      varchar(64),
    description   text NOT NULL,
    subject_type  varchar(255),
    subject_id    varchar(64),
    event         varchar(64),
    causer_type   varchar(255),
    causer_id     varchar(64),
    properties    jsonb,
    batch_uuid    uuid,
    ip_address    varchar(45),
    created_at    timestamptz,
    updated_at    timestamptz
);
CREATE INDEX activity_log_company_fk_idx ON activity_log (company_id, created_at DESC);
CREATE INDEX activity_log_log_name_index ON activity_log (log_name);
CREATE INDEX subject ON activity_log (subject_type, subject_id);
CREATE INDEX causer ON activity_log (causer_type, causer_id);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::statement('DROP TABLE IF EXISTS activity_log CASCADE');
    }
};
