<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Certificates module additions (owner: certificates):
//  * enrollment_marks.remarks            teacher's remark per component
//  * certificate_issues.print_bw         the black & white choice made at issue (reprints repeat it)
//  * certificate_issues.pdf_sha256       fingerprint of the stored PDF (integrity check on reprint)
//  * certificate_issues.reissued_from_id the revoked certificate this one replaces
//  * certificate_issues.language         en | ur | bilingual (also inside the snapshot; kept as a column for filters)
// The immutability trigger only guards the legal columns, so these are written once at insert time.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE enrollment_marks ADD COLUMN IF NOT EXISTS remarks varchar(255);

ALTER TABLE certificate_issues
    ADD COLUMN IF NOT EXISTS print_bw         boolean     NOT NULL DEFAULT false,
    ADD COLUMN IF NOT EXISTS language         varchar(9)  NOT NULL DEFAULT 'en' CHECK (language IN ('en', 'ur', 'bilingual')),
    ADD COLUMN IF NOT EXISTS pdf_sha256       char(64)    CHECK (pdf_sha256 ~ '^[0-9a-f]{64}$'),
    ADD COLUMN IF NOT EXISTS reissued_from_id uuid;

ALTER TABLE certificate_issues
    ADD CONSTRAINT certificate_issues_reissued_from_fk FOREIGN KEY (company_id, reissued_from_id) REFERENCES certificate_issues (company_id, id);
CREATE INDEX certificate_issues_reissued_from_fk_idx ON certificate_issues (company_id, reissued_from_id) WHERE reissued_from_id IS NOT NULL;
-- issued-today digest and daily lists
CREATE INDEX certificate_issues_created_idx ON certificate_issues (company_id, created_at DESC);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS certificate_issues_created_idx;
DROP INDEX IF EXISTS certificate_issues_reissued_from_fk_idx;
ALTER TABLE certificate_issues DROP CONSTRAINT IF EXISTS certificate_issues_reissued_from_fk;
ALTER TABLE certificate_issues DROP COLUMN IF EXISTS reissued_from_id, DROP COLUMN IF EXISTS pdf_sha256, DROP COLUMN IF EXISTS language, DROP COLUMN IF EXISTS print_bw;
ALTER TABLE enrollment_marks DROP COLUMN IF EXISTS remarks;
SQL);
    }
};
