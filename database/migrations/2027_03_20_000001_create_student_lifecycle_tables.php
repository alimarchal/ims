<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Student lifecycle (docs/guides/student-lifecycle.md):
//  * enrollments.status gains `inactive` (left mid-course, may come back); it is an OPEN status like active/frozen, so the
//    "one open enrolment per programme" rule still holds. A completed enrolment is final (trigger below).
//  * enrollment_items.status gains `paused`: the run of a frozen/inactive enrolment. A paused run holds NO seat
//    (capacity counts planned/running only) and is re-laid from the return date on re-join.
//  * invoices.held_at: a SCHEDULED invoice put on hold while the enrolment is frozen/inactive (not issued by the nightly job).
//  * lifecycle_events: append-only history of every student and enrolment status change (from/to, reason, date, who, branch).
//    Existing student_status_history rows are copied in once.
//  * student_statuses: the system row `inactive` for every institute.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE enrollments DROP CONSTRAINT enrollments_status_check;
ALTER TABLE enrollments ADD CONSTRAINT enrollments_status_check
    CHECK (status IN ('active', 'completed', 'dropped', 'frozen', 'transferred', 'inactive'));
DROP INDEX IF EXISTS enrollments_one_open_uq;
CREATE UNIQUE INDEX enrollments_one_open_uq ON enrollments (student_id, program_id) WHERE status IN ('active', 'frozen', 'inactive');
ALTER TABLE enrollments
    ADD COLUMN status_changed_at   timestamptz,
    ADD COLUMN expected_return_on  date;

ALTER TABLE enrollment_items DROP CONSTRAINT enrollment_items_status_check;
ALTER TABLE enrollment_items ADD CONSTRAINT enrollment_items_status_check
    CHECK (status IN ('planned', 'running', 'done', 'skipped', 'paused'));

ALTER TABLE invoices
    ADD COLUMN held_at      timestamptz,
    ADD COLUMN held_reason  varchar(255),
    ADD CONSTRAINT invoices_held_chk CHECK (held_at IS NULL OR status IN ('scheduled', 'void'));
CREATE INDEX invoices_held_idx ON invoices (company_id, enrollment_id) WHERE held_at IS NOT NULL;

-- A completed enrolment is never reopened silently: only a session that sets ims.allow_reopen = 'on' may change it.
CREATE OR REPLACE FUNCTION ims_enrollments_completed_final() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.status = 'completed' AND NEW.status <> 'completed'
       AND coalesce(current_setting('ims.allow_reopen', true), '') <> 'on' THEN
        RAISE EXCEPTION 'enrollment_completed_final: enrolment % is completed and cannot be reopened', OLD.id USING ERRCODE = 'P0001';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER enrollments_completed_final_trg BEFORE UPDATE OF status ON enrollments
    FOR EACH ROW WHEN (OLD.status IS DISTINCT FROM NEW.status) EXECUTE FUNCTION ims_enrollments_completed_final();

-- One row per status change. scope: student (enrollment_id NULL) or enrollment.
CREATE TABLE lifecycle_events (
    id             uuid PRIMARY KEY,
    company_id     uuid         NOT NULL,
    branch_id      uuid,
    student_id     uuid         NOT NULL,
    enrollment_id  uuid,
    event          varchar(20)  NOT NULL CHECK (event IN ('admitted', 'readmitted', 'status_changed', 'frozen', 'inactive', 'rejoined',
                                                         'completed', 'dropped', 'transferred', 'graduated', 'enrolled')),
    from_status    varchar(20),
    to_status      varchar(20),
    effective_on   date         NOT NULL,
    reason         varchar(255),
    meta           jsonb        NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(meta) = 'object'),
    created_by     bigint       REFERENCES users (id),
    created_at     timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT lifecycle_events_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT lifecycle_events_enrollment_fk FOREIGN KEY (company_id, enrollment_id) REFERENCES enrollments (company_id, id),
    CONSTRAINT lifecycle_events_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE INDEX lifecycle_events_student_idx ON lifecycle_events (company_id, student_id, created_at DESC);
CREATE INDEX lifecycle_events_enrollment_idx ON lifecycle_events (company_id, enrollment_id, created_at DESC) WHERE enrollment_id IS NOT NULL;
CREATE INDEX lifecycle_events_report_idx ON lifecycle_events (company_id, branch_id, event, effective_on);
CREATE INDEX lifecycle_events_created_by_idx ON lifecycle_events (created_by) WHERE created_by IS NOT NULL;
CREATE TRIGGER lifecycle_events_append_only_trg
    BEFORE UPDATE OR DELETE ON lifecycle_events FOR EACH ROW EXECUTE FUNCTION ims_forbid_change();

-- history so far (student level)
INSERT INTO lifecycle_events (id, company_id, branch_id, student_id, event, from_status, to_status, effective_on, reason, meta, created_by, created_at)
SELECT gen_random_uuid(), h.company_id, s.branch_id, h.student_id,
       CASE WHEN h.prev IS NULL THEN 'admitted' ELSE 'status_changed' END,
       h.prev, h.code, (h.changed_at AT TIME ZONE 'Asia/Karachi')::date, h.reason, '{"backfilled": true}'::jsonb, h.changed_by, h.changed_at
  FROM (SELECT ssh.*, st.code, lag(st.code) OVER (PARTITION BY ssh.student_id ORDER BY ssh.changed_at, ssh.id) AS prev
          FROM student_status_history ssh JOIN student_statuses st ON st.id = ssh.status_id) h
  JOIN students s ON s.id = h.student_id;

INSERT INTO student_statuses (id, company_id, code, label_en, label_ur, color, is_system, sort)
SELECT gen_random_uuid(), c.id, 'inactive', 'Inactive', 'غیر فعال', 'amber', true, 4
  FROM companies c
ON CONFLICT (company_id, code) DO NOTHING;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS lifecycle_events;
DROP TRIGGER IF EXISTS enrollments_completed_final_trg ON enrollments;
DROP FUNCTION IF EXISTS ims_enrollments_completed_final();
DROP INDEX IF EXISTS invoices_held_idx;
ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_held_chk, DROP COLUMN IF EXISTS held_reason, DROP COLUMN IF EXISTS held_at;
ALTER TABLE enrollment_items DROP CONSTRAINT enrollment_items_status_check;
ALTER TABLE enrollment_items ADD CONSTRAINT enrollment_items_status_check CHECK (status IN ('planned', 'running', 'done', 'skipped'));
ALTER TABLE enrollments DROP COLUMN IF EXISTS expected_return_on, DROP COLUMN IF EXISTS status_changed_at;
DROP INDEX IF EXISTS enrollments_one_open_uq;
CREATE UNIQUE INDEX enrollments_one_open_uq ON enrollments (student_id, program_id) WHERE status IN ('active', 'frozen');
ALTER TABLE enrollments DROP CONSTRAINT enrollments_status_check;
ALTER TABLE enrollments ADD CONSTRAINT enrollments_status_check CHECK (status IN ('active', 'completed', 'dropped', 'frozen', 'transferred'));
SQL);
    }
};
