<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Catalogue (courses, programs, pace plans, assessment components) and the physical calendar (rooms, time slots, holidays).
// Fee-only items of the legacy app (Registration Fee, Diploma Charges) are NOT courses any more: they are fee_types.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- credit_hours = contact hours of one run of the course; run length in WORKING days = ceil(credit_hours / pace hours_per_day).
CREATE TABLE courses (
    id            uuid PRIMARY KEY,
    company_id    uuid         NOT NULL REFERENCES companies (id),
    code          varchar(20)  NOT NULL CHECK (code ~ '^[A-Z0-9][A-Z0-9-]*$'),
    name          varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    name_ur       varchar(120),
    credit_hours  smallint     NOT NULL CHECK (credit_hours BETWEEN 1 AND 2000),
    is_active     boolean      NOT NULL DEFAULT true,
    created_at    timestamptz  NOT NULL DEFAULT now(),
    updated_at    timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT courses_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT courses_code_uq UNIQUE (company_id, code)
);
CREATE INDEX courses_name_trgm_idx ON courses USING gin (lower(name) gin_trgm_ops);

CREATE TABLE programs (
    id               uuid PRIMARY KEY,
    company_id       uuid         NOT NULL REFERENCES companies (id),
    code             varchar(20)  NOT NULL CHECK (code ~ '^[A-Z0-9][A-Z0-9-]*$'),
    name             varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    name_ur          varchar(120),
    kind             varchar(12)  NOT NULL CHECK (kind IN ('diploma', 'short_course', 'special', 'certificate')),
    duration_months  smallint     CHECK (duration_months BETWEEN 1 AND 60),
    is_active        boolean      NOT NULL DEFAULT true,
    created_at       timestamptz  NOT NULL DEFAULT now(),
    updated_at       timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT programs_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT programs_code_uq UNIQUE (company_id, code)
);

-- Ordered course list of a program. The sequence key is DEFERRABLE so a reorder can swap positions inside one transaction.
CREATE TABLE program_courses (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    program_id  uuid        NOT NULL,
    course_id   uuid        NOT NULL,
    sequence    smallint    NOT NULL CHECK (sequence > 0),
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT program_courses_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT program_courses_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id),
    CONSTRAINT program_courses_course_uq UNIQUE (program_id, course_id),
    CONSTRAINT program_courses_sequence_uq UNIQUE (program_id, sequence) DEFERRABLE INITIALLY DEFERRED
);
CREATE INDEX program_courses_program_fk_idx ON program_courses (company_id, program_id);
CREATE INDEX program_courses_course_fk_idx ON program_courses (company_id, course_id);

-- regular (1 h/day), fast_track (2 h/day), crash (4 h/day) + custom plans.
CREATE TABLE pace_plans (
    id             uuid PRIMARY KEY,
    company_id     uuid         NOT NULL REFERENCES companies (id),
    code           varchar(20)  NOT NULL CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    name           varchar(60)  NOT NULL,
    name_ur        varchar(60),
    hours_per_day  numeric(3,1) NOT NULL CHECK (hours_per_day > 0 AND hours_per_day <= 12),
    sort           smallint     NOT NULL DEFAULT 0,
    is_active      boolean      NOT NULL DEFAULT true,
    created_at     timestamptz  NOT NULL DEFAULT now(),
    updated_at     timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT pace_plans_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT pace_plans_code_uq UNIQUE (company_id, code)
);

CREATE TABLE rooms (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    branch_id   uuid        NOT NULL,
    name        varchar(60) NOT NULL CHECK (btrim(name) <> ''),
    kind        varchar(9)  NOT NULL DEFAULT 'lab' CHECK (kind IN ('lab', 'classroom')),
    capacity    smallint    NOT NULL CHECK (capacity BETWEEN 1 AND 500),
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT rooms_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT rooms_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE UNIQUE INDEX rooms_name_uq ON rooms (company_id, branch_id, lower(name));

-- Time-of-day range type for the slot exclusion constraint (PostgreSQL has none built in).
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'ims_timerange') THEN
        CREATE TYPE ims_timerange AS RANGE (subtype = time);
    END IF;
END $$;

-- Hourly (or any length) teaching slots of a branch. Active slots of one branch never overlap; a 2-hour class books
-- slot_count = 2 consecutive slots (enrollment_items).
CREATE TABLE time_slots (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    branch_id   uuid        NOT NULL,
    label       varchar(30) NOT NULL,
    starts_at   time(0)     NOT NULL,
    ends_at     time(0)     NOT NULL,
    sort        smallint    NOT NULL DEFAULT 0,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT time_slots_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT time_slots_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT time_slots_range_chk CHECK (ends_at > starts_at),
    CONSTRAINT time_slots_no_overlap EXCLUDE USING gist (branch_id WITH =, ims_timerange(starts_at, ends_at) WITH &&) WHERE (is_active)
);
CREATE INDEX time_slots_branch_fk_idx ON time_slots (company_id, branch_id, starts_at);

-- branch_id NULL = every branch of the company. kind 'religious' = moon-sighting dates, editable approximations.
-- Weekly off days are NOT rows: setting `calendar.weekly_off_days` (PHP weekday numbers, default [0] = Sunday).
CREATE TABLE holidays (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    branch_id   uuid,
    date        date         NOT NULL,
    name        varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    name_ur     varchar(120),
    kind        varchar(9)   NOT NULL DEFAULT 'public' CHECK (kind IN ('public', 'religious', 'custom')),
    is_closed   boolean      NOT NULL DEFAULT true,
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT holidays_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT holidays_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX holidays_day_uq ON holidays (company_id, COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid), date);
-- WorkingCalendar loads one date window per company: (company_id, date) range scan
CREATE INDEX holidays_date_idx ON holidays (company_id, date);
CREATE INDEX holidays_branch_fk_idx ON holidays (company_id, branch_id) WHERE branch_id IS NOT NULL;

CREATE TABLE assessment_components (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    code        varchar(10)  NOT NULL CHECK (code IN ('theory', 'practical', 'viva', 'assignment', 'attendance', 'other')),
    name        varchar(60)  NOT NULL,
    name_ur     varchar(60),
    max_marks   numeric(5,2) NOT NULL DEFAULT 100 CHECK (max_marks > 0),
    sort        smallint     NOT NULL DEFAULT 0,
    is_active   boolean      NOT NULL DEFAULT true,
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT assessment_components_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT assessment_components_code_uq UNIQUE (company_id, code)
);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['assessment_components', 'holidays', 'time_slots', 'rooms', 'pace_plans', 'program_courses', 'programs', 'courses'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
        DB::statement('DROP TYPE IF EXISTS ims_timerange');
    }
};
