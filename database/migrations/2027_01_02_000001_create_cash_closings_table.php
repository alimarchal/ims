<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Billing module: end-of-day cash close per branch. Totals by method are NOT stored (they are the posted payments of the day);
// the row records the closing act itself: who closed, the cash the cashier counted and the system total at that moment
// (legal snapshot, so a later void on another day cannot silently change what was signed off). Once a day is closed,
// payments/refunds dated on or before it can no longer be posted or voided in that branch (enforced by the service).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE TABLE cash_closings (
    id             uuid PRIMARY KEY,
    company_id     uuid          NOT NULL,
    branch_id      uuid          NOT NULL,
    business_date  date          NOT NULL,
    expected_cash  numeric(14,2) NOT NULL,
    counted_cash   numeric(14,2) NOT NULL CHECK (counted_cash >= 0),
    difference     numeric(14,2) GENERATED ALWAYS AS (counted_cash - expected_cash) STORED,
    note           varchar(255),
    closed_by      bigint        NOT NULL REFERENCES users (id),
    created_at     timestamptz   NOT NULL DEFAULT now(),
    updated_at     timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT cash_closings_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT cash_closings_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT cash_closings_day_uq UNIQUE (branch_id, business_date)
);
-- "last closed day of this branch" and the closings list (also covers the branch FK)
CREATE INDEX cash_closings_branch_fk_idx ON cash_closings (company_id, branch_id, business_date DESC);
CREATE INDEX cash_closings_closed_by_fk_idx ON cash_closings (closed_by);

CREATE OR REPLACE FUNCTION ims_cash_closings_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'day_closed: a cash closing is final and cannot be changed or deleted' USING ERRCODE = 'P0001';
END $$;
CREATE TRIGGER cash_closings_guard_trg BEFORE UPDATE OR DELETE ON cash_closings FOR EACH ROW EXECUTE FUNCTION ims_cash_closings_guard();
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::statement('DROP TABLE IF EXISTS cash_closings CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS ims_cash_closings_guard() CASCADE');
    }
};
