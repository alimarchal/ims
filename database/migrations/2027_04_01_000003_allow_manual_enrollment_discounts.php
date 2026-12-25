<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A manual discount (typed at the desk, no scheme behind it) is an enrollment_discounts row with discount_scheme_id NULL and a scope:
// 'course' = the amount comes off every course run, 'plan' = once over the whole fee plan (percentages are always 'plan').
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE enrollment_discounts ALTER COLUMN discount_scheme_id DROP NOT NULL;
ALTER TABLE enrollment_discounts ADD COLUMN manual_scope varchar(6)
    CONSTRAINT enrollment_discounts_manual_scope_check CHECK (manual_scope IN ('course', 'plan'));
ALTER TABLE enrollment_discounts ADD CONSTRAINT enrollment_discounts_manual_chk
    CHECK ((discount_scheme_id IS NULL) = (manual_scope IS NOT NULL));
-- one manual discount per enrolment (the scheme unique key ignores NULLs)
CREATE UNIQUE INDEX enrollment_discounts_manual_uq ON enrollment_discounts (enrollment_id) WHERE discount_scheme_id IS NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        // the money on the invoice lines (discount_amount) stays; only the link to the manual row is lost
        DB::unprepared(<<<'SQL'
ALTER TABLE invoice_lines DISABLE TRIGGER USER;
UPDATE invoice_lines SET enrollment_discount_id = NULL
 WHERE enrollment_discount_id IN (SELECT id FROM enrollment_discounts WHERE discount_scheme_id IS NULL);
ALTER TABLE invoice_lines ENABLE TRIGGER USER;
DELETE FROM enrollment_discounts WHERE discount_scheme_id IS NULL;
DROP INDEX IF EXISTS enrollment_discounts_manual_uq;
ALTER TABLE enrollment_discounts DROP CONSTRAINT IF EXISTS enrollment_discounts_manual_chk;
ALTER TABLE enrollment_discounts DROP COLUMN IF EXISTS manual_scope;
ALTER TABLE enrollment_discounts ALTER COLUMN discount_scheme_id SET NOT NULL;
SQL);
    }
};
