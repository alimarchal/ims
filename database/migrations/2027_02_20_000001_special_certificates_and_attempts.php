<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Certificates v3 (owner: certificates):
//  * certificate_issues.enrollment_id becomes optional: a SPECIAL certificate (training, workshop, seminar, internship,
//    participation, achievement, appreciation, competition winner) is issued to an existing student (student_id) or to a person
//    typed in by hand (recipient lives in the legal snapshot). `kind` = 'completion' for the normal programme certificate.
//  * enrollment_attempts: history of failed/superseded results of a course run (retake keeps the old marks as a snapshot).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE certificate_issues
    ALTER COLUMN enrollment_id DROP NOT NULL,
    ADD COLUMN IF NOT EXISTS kind       varchar(20) NOT NULL DEFAULT 'completion' CHECK (kind ~ '^[a-z_]+$'),
    ADD COLUMN IF NOT EXISTS student_id uuid;
ALTER TABLE certificate_issues
    ADD CONSTRAINT certificate_issues_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    ADD CONSTRAINT certificate_issues_target_chk CHECK ((kind = 'completion') = (enrollment_id IS NOT NULL));
CREATE INDEX certificate_issues_student_fk_idx ON certificate_issues (company_id, student_id) WHERE student_id IS NOT NULL;
CREATE INDEX certificate_issues_kind_idx ON certificate_issues (company_id, kind, issued_on DESC);

CREATE TABLE enrollment_attempts (
    id                  uuid PRIMARY KEY,
    company_id          uuid         NOT NULL,
    enrollment_item_id  uuid         NOT NULL,
    attempt_no          smallint     NOT NULL CHECK (attempt_no >= 1),
    obtained            numeric(7,2),
    max_marks           numeric(7,2),
    percent             numeric(5,2),
    grade               varchar(10),
    passed              boolean      NOT NULL,
    marks               jsonb        NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(marks) = 'array'),
    note                varchar(255),
    recorded_by         bigint       REFERENCES users (id),
    created_at          timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT enrollment_attempts_item_fk FOREIGN KEY (company_id, enrollment_item_id) REFERENCES enrollment_items (company_id, id) ON DELETE CASCADE,
    CONSTRAINT enrollment_attempts_uq UNIQUE (enrollment_item_id, attempt_no)
);
CREATE INDEX enrollment_attempts_item_fk_idx ON enrollment_attempts (company_id, enrollment_item_id);
CREATE INDEX enrollment_attempts_recorded_by_fk_idx ON enrollment_attempts (recorded_by) WHERE recorded_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS enrollment_attempts;
DROP INDEX IF EXISTS certificate_issues_kind_idx;
DROP INDEX IF EXISTS certificate_issues_student_fk_idx;
ALTER TABLE certificate_issues DROP CONSTRAINT IF EXISTS certificate_issues_target_chk, DROP CONSTRAINT IF EXISTS certificate_issues_student_fk,
    DROP COLUMN IF EXISTS student_id, DROP COLUMN IF EXISTS kind;
SQL);
    }
};
