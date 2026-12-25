<?php

use App\Support\Rbac\DefaultRoles;
use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Corrections of billing records, each with a reason and without losing the original:
//  * refunds: why a refund was cancelled;
//  * cash_closings: a closed day can be opened again. The closing stays as history (reopened_*), a new closing is a new row;
//  * payments / refunds: method 'transfer' = advance that moves with a student to another branch. No cash changes hands: a refund at the
//    old branch and a receipt at the new one, tied together by payments.from_refund_id.
return new class extends Migration
{
    private const METHODS = "'cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card'";

    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        $methods = self::METHODS.", 'transfer'";
        DB::unprepared(<<<SQL
ALTER TABLE refunds ADD COLUMN void_reason varchar(255);
ALTER TABLE refunds DROP CONSTRAINT refunds_method_check, ADD CONSTRAINT refunds_method_check CHECK (method IN ({$methods}));

ALTER TABLE payments ADD COLUMN from_refund_id uuid;
ALTER TABLE payments DROP CONSTRAINT payments_method_check, ADD CONSTRAINT payments_method_check CHECK (method IN ({$methods}));
ALTER TABLE payments ADD CONSTRAINT payments_from_refund_fk FOREIGN KEY (company_id, from_refund_id) REFERENCES refunds (company_id, id);
ALTER TABLE payments ADD CONSTRAINT payments_transfer_chk CHECK ((method = 'transfer') = (from_refund_id IS NOT NULL));
CREATE UNIQUE INDEX payments_from_refund_uq ON payments (company_id, from_refund_id) WHERE from_refund_id IS NOT NULL;

ALTER TABLE cash_closings ADD COLUMN reopened_at timestamptz, ADD COLUMN reopened_by bigint REFERENCES users (id), ADD COLUMN reopen_reason varchar(255);
ALTER TABLE cash_closings ADD CONSTRAINT cash_closings_reopened_chk CHECK ((reopened_at IS NOT NULL) = (reopen_reason IS NOT NULL));
CREATE INDEX cash_closings_reopened_by_fk_idx ON cash_closings (reopened_by) WHERE reopened_by IS NOT NULL;
ALTER TABLE cash_closings DROP CONSTRAINT cash_closings_day_uq;
CREATE UNIQUE INDEX cash_closings_day_uq ON cash_closings (branch_id, business_date) WHERE reopened_at IS NULL;
SQL);
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION ims_cash_closings_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    -- the only change allowed is opening the day again, once; what was counted and signed off stays
    IF TG_OP = 'UPDATE' AND OLD.reopened_at IS NULL AND NEW.reopened_at IS NOT NULL
       AND (NEW.id, NEW.company_id, NEW.branch_id, NEW.business_date, NEW.expected_cash, NEW.counted_cash, NEW.note, NEW.closed_by, NEW.created_at)
           IS NOT DISTINCT FROM (OLD.id, OLD.company_id, OLD.branch_id, OLD.business_date, OLD.expected_cash, OLD.counted_cash, OLD.note, OLD.closed_by, OLD.created_at) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'day_closed: a cash closing is final and cannot be changed or deleted' USING ERRCODE = 'P0001';
END $$;
SQL);

        // the new permission (cashbook.reopen) reaches the roles of an institute that is already running
        if (DB::table('permissions')->exists()) {
            DefaultRoles::sync();
        }
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        $methods = self::METHODS;
        DB::unprepared(<<<SQL
DROP INDEX cash_closings_day_uq;
ALTER TABLE cash_closings ADD CONSTRAINT cash_closings_day_uq UNIQUE (branch_id, business_date);
ALTER TABLE cash_closings DROP COLUMN reopened_at, DROP COLUMN reopened_by, DROP COLUMN reopen_reason;
ALTER TABLE payments DROP CONSTRAINT payments_transfer_chk, DROP COLUMN from_refund_id;
ALTER TABLE payments DROP CONSTRAINT payments_method_check, ADD CONSTRAINT payments_method_check CHECK (method IN ({$methods}));
ALTER TABLE refunds DROP CONSTRAINT refunds_method_check, ADD CONSTRAINT refunds_method_check CHECK (method IN ({$methods}));
ALTER TABLE refunds DROP COLUMN void_reason;
SQL);
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION ims_cash_closings_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'day_closed: a cash closing is final and cannot be changed or deleted' USING ERRCODE = 'P0001';
END $$;
SQL);
    }
};
