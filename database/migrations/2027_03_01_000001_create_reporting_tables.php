<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Reporting module (docs/guides/reports.md):
//  - programs.course_mode: how the courses of a programme run for one student. 'sequential' (default) = one course at a time in the
//    student's slot (course 1 for its full length, then course 2 ...); 'parallel' = every chosen course from the joining day, the
//    pace's daily hours split between them (Fast track 2 h = course A hour 1 + course B hour 2).
//  - reminder_rules.program_id: a rule for one programme only (NULL = every programme); student_reminder_settings: per-student
//    mute (until a date) and channel limit for automatic reminders.
//  - saved_reports: custom report builder definitions (whitelisted source + columns + filters; never SQL).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE programs ADD COLUMN IF NOT EXISTS course_mode varchar(10) NOT NULL DEFAULT 'sequential'
    CHECK (course_mode IN ('sequential', 'parallel'));

ALTER TABLE reminder_rules ADD COLUMN IF NOT EXISTS program_id uuid;
ALTER TABLE reminder_rules ADD CONSTRAINT reminder_rules_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id) ON DELETE CASCADE;
DROP INDEX IF EXISTS reminder_rules_uq;
CREATE UNIQUE INDEX reminder_rules_uq ON reminder_rules (company_id, COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid),
    COALESCE(program_id, '00000000-0000-0000-0000-000000000000'::uuid), event, offset_days);
CREATE INDEX reminder_rules_program_fk_idx ON reminder_rules (company_id, program_id) WHERE program_id IS NOT NULL;

CREATE TABLE student_reminder_settings (
    id           uuid PRIMARY KEY,
    company_id   uuid         NOT NULL,
    branch_id    uuid         NOT NULL,
    student_id   uuid         NOT NULL,
    muted        boolean      NOT NULL DEFAULT false,
    muted_until  date,
    channels     varchar(40),
    note         varchar(255),
    updated_by   bigint       REFERENCES users (id),
    created_at   timestamptz  NOT NULL DEFAULT now(),
    updated_at   timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT student_reminder_settings_uq UNIQUE (company_id, student_id),
    CONSTRAINT student_reminder_settings_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT student_reminder_settings_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE CASCADE,
    CONSTRAINT student_reminder_settings_channels_chk CHECK (channels IS NULL OR channels ~ '^(sms|whatsapp|email|inapp)(,(sms|whatsapp|email|inapp))*$')
);
CREATE INDEX student_reminder_settings_branch_fk_idx ON student_reminder_settings (company_id, branch_id);
CREATE INDEX student_reminder_settings_updated_by_fk_idx ON student_reminder_settings (updated_by) WHERE updated_by IS NOT NULL;

CREATE TABLE saved_reports (
    id           uuid PRIMARY KEY,
    company_id   uuid         NOT NULL REFERENCES companies (id),
    branch_id    uuid,
    name         varchar(120) NOT NULL,
    source       varchar(30)  NOT NULL,
    definition   jsonb        NOT NULL DEFAULT '{}'::jsonb,
    shared       boolean      NOT NULL DEFAULT false,
    created_by   bigint       REFERENCES users (id),
    created_at   timestamptz  NOT NULL DEFAULT now(),
    updated_at   timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT saved_reports_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE,
    CONSTRAINT saved_reports_name_uq UNIQUE (company_id, name)
);
CREATE INDEX saved_reports_branch_fk_idx ON saved_reports (company_id, branch_id) WHERE branch_id IS NOT NULL;
CREATE INDEX saved_reports_created_by_fk_idx ON saved_reports (created_by) WHERE created_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS saved_reports;
DROP TABLE IF EXISTS student_reminder_settings;
DROP INDEX IF EXISTS reminder_rules_program_fk_idx;
ALTER TABLE reminder_rules DROP CONSTRAINT IF EXISTS reminder_rules_program_fk;
DROP INDEX IF EXISTS reminder_rules_uq;
ALTER TABLE reminder_rules DROP COLUMN IF EXISTS program_id;
CREATE UNIQUE INDEX reminder_rules_uq ON reminder_rules (company_id, COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid), event, offset_days);
ALTER TABLE programs DROP COLUMN IF EXISTS course_mode;
SQL);
    }
};
