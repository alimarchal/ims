<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | Fee share of particular students, and leaving a student out of one payroll (docs/guides/payroll.md):
 |  payroll_rules.student_id / enrollment_id  a fee share rule for one student (or one of the student's enrolments); beats every other share rule
 |  payroll_share_holds                       "not this month": a student left out of a person's share in one draft payroll, with the reason
 |  payroll_share_basis.left_out              the money left out; never counted as paid, so the next payroll offers it again
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE payroll_rules ADD COLUMN student_id uuid, ADD COLUMN enrollment_id uuid;
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id);
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_enrollment_fk FOREIGN KEY (company_id, enrollment_id, student_id)
    REFERENCES enrollments (company_id, id, student_id);
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_student_chk CHECK (
    (enrollment_id IS NULL OR student_id IS NOT NULL)
    AND (student_id IS NULL OR (kind = 'fee_share' AND branch_id IS NULL AND course_id IS NULL AND program_id IS NULL)));
CREATE INDEX payroll_rules_student_fk_idx ON payroll_rules (company_id, student_id) WHERE student_id IS NOT NULL;
CREATE INDEX payroll_rules_enrollment_fk_idx ON payroll_rules (company_id, enrollment_id) WHERE enrollment_id IS NOT NULL;
ALTER TABLE payroll_rules DROP CONSTRAINT payroll_rules_no_overlap;
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_no_overlap EXCLUDE USING gist (
    company_id WITH =,
    profile_id WITH =,
    kind WITH =,
    (COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(course_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(program_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(student_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(enrollment_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(label, '')) WITH =,
    daterange(effective_from, effective_to, '[]') WITH &&
) DEFERRABLE INITIALLY IMMEDIATE;

ALTER TABLE payroll_share_basis ADD COLUMN left_out boolean NOT NULL DEFAULT false;
ALTER TABLE payroll_share_basis ADD CONSTRAINT payroll_share_basis_left_out_chk CHECK (NOT (left_out AND counted));
CREATE INDEX payroll_share_basis_left_out_idx ON payroll_share_basis (company_id, branch_id, source_key) WHERE left_out;
CREATE INDEX payroll_share_basis_invoice_line_idx ON payroll_share_basis (company_id, invoice_line_id);

CREATE TABLE payroll_share_holds (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL,
    run_id      uuid         NOT NULL,
    profile_id  uuid         NOT NULL,
    student_id  uuid         NOT NULL,
    reason      varchar(255) NOT NULL CHECK (btrim(reason) <> ''),
    created_by  bigint       REFERENCES users (id),
    created_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT payroll_share_holds_run_fk FOREIGN KEY (company_id, run_id) REFERENCES payroll_runs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_share_holds_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_share_holds_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT payroll_share_holds_once_uq UNIQUE (company_id, run_id, profile_id, student_id)
);
CREATE INDEX payroll_share_holds_profile_fk_idx ON payroll_share_holds (company_id, profile_id);
CREATE INDEX payroll_share_holds_student_fk_idx ON payroll_share_holds (company_id, student_id);
CREATE INDEX payroll_share_holds_created_by_fk_idx ON payroll_share_holds (created_by) WHERE created_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS payroll_share_holds;
DROP INDEX IF EXISTS payroll_share_basis_invoice_line_idx;
DELETE FROM payroll_share_basis WHERE left_out;
ALTER TABLE payroll_share_basis DROP COLUMN IF EXISTS left_out;
DELETE FROM payroll_rules WHERE student_id IS NOT NULL;
ALTER TABLE payroll_rules DROP CONSTRAINT payroll_rules_no_overlap;
ALTER TABLE payroll_rules DROP COLUMN IF EXISTS enrollment_id, DROP COLUMN IF EXISTS student_id;
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_no_overlap EXCLUDE USING gist (
    company_id WITH =,
    profile_id WITH =,
    kind WITH =,
    (COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(course_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(program_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
    (COALESCE(label, '')) WITH =,
    daterange(effective_from, effective_to, '[]') WITH &&
) DEFERRABLE INITIALLY IMMEDIATE;
SQL);
    }
};
