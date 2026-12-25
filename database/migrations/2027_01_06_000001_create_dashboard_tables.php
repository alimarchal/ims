<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Saved report filter views (per user) and the two search indexes that the global search needs on tables owned by billing.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- id is the id the browser generated (DataList saved views; not necessarily a uuid), so the key is (user, id): it can never collide across people.
CREATE TABLE report_views (
    id          varchar(64)  NOT NULL,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    user_id     bigint       NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    report      varchar(40)  NOT NULL CHECK (report ~ '^[a-z0-9._-]+$'),
    name        varchar(60)  NOT NULL,
    filters     jsonb        NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(filters) = 'object'),
    sort        varchar(40),
    per_page    smallint     CHECK (per_page BETWEEN 5 AND 500),
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, id)
);
CREATE INDEX report_views_user_idx ON report_views (company_id, user_id, report, name);

-- Prefix lookups by document number across the branches of one company (the existing unique indexes lead with branch_id).
CREATE INDEX invoices_number_search_idx ON invoices (company_id, lower(number) text_pattern_ops) WHERE number IS NOT NULL;
CREATE INDEX payments_number_search_idx ON payments (company_id, lower(number) text_pattern_ops);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS payments_number_search_idx;
DROP INDEX IF EXISTS invoices_number_search_idx;
DROP TABLE IF EXISTS report_views;
SQL);
    }
};
