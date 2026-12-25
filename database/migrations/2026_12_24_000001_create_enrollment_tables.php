<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Enrolment (student x program x pace at a branch), its course runs (enrollment_items: room, slot, teacher, dates),
// marks and attendance.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- price_locked_as_of: grandfathering. NULL = follows rate changes; a date = fee revisions price this enrolment as of that date.
-- (No separate boolean: "price_lock" is exactly "price_locked_as_of IS NOT NULL".)
-- teacher_id is the default teacher; each course run may name its own.
CREATE TABLE enrollments (
    id                  uuid PRIMARY KEY,
    company_id          uuid        NOT NULL,
    branch_id           uuid        NOT NULL,
    student_id          uuid        NOT NULL,
    program_id          uuid        NOT NULL,
    pace_plan_id        uuid        NOT NULL,
    enrolled_on         date        NOT NULL,
    joining_date        date        NOT NULL,
    status              varchar(11) NOT NULL DEFAULT 'active'
                        CHECK (status IN ('active', 'completed', 'dropped', 'frozen', 'transferred')),
    teacher_id          bigint,
    price_locked_as_of  date,
    created_by          bigint      REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT enrollments_company_id_id_uq UNIQUE (company_id, id),
    -- target of invoices (company_id, enrollment_id, student_id): an invoice can never name a student other than the enrolment's
    CONSTRAINT enrollments_company_id_id_student_uq UNIQUE (company_id, id, student_id),
    CONSTRAINT enrollments_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT enrollments_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT enrollments_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id),
    CONSTRAINT enrollments_pace_plan_fk FOREIGN KEY (company_id, pace_plan_id) REFERENCES pace_plans (company_id, id),
    CONSTRAINT enrollments_teacher_fk FOREIGN KEY (company_id, teacher_id) REFERENCES users (company_id, id)
);
-- one open (active or frozen) enrolment per student and program
CREATE UNIQUE INDEX enrollments_one_open_uq ON enrollments (student_id, program_id) WHERE status IN ('active', 'frozen');
CREATE INDEX enrollments_student_fk_idx ON enrollments (company_id, student_id, enrolled_on DESC);
CREATE INDEX enrollments_branch_list_idx ON enrollments (company_id, branch_id, status, enrolled_on DESC);
CREATE INDEX enrollments_program_fk_idx ON enrollments (company_id, program_id, enrolled_on);
CREATE INDEX enrollments_pace_plan_fk_idx ON enrollments (company_id, pace_plan_id);
CREATE INDEX enrollments_teacher_fk_idx ON enrollments (company_id, teacher_id) WHERE teacher_id IS NOT NULL;
CREATE INDEX enrollments_created_by_fk_idx ON enrollments (created_by) WHERE created_by IS NOT NULL;

-- One row per course run. Dates are working days chosen by the ScheduleGenerator; room+slot capacity is checked by
-- CapacityService under a row lock (capacity > 1, so it cannot be an exclusion constraint). slot_count consecutive slots
-- starting at slot_id are booked (fast track = 2, crash = 4 with hourly slots).
CREATE TABLE enrollment_items (
    id             uuid PRIMARY KEY,
    company_id     uuid        NOT NULL,
    enrollment_id  uuid        NOT NULL,
    course_id      uuid        NOT NULL,
    sequence       smallint    NOT NULL CHECK (sequence > 0),
    room_id        uuid,
    slot_id        uuid,
    slot_count     smallint    NOT NULL DEFAULT 1 CHECK (slot_count BETWEEN 1 AND 12),
    teacher_id     bigint,
    starts_on      date        NOT NULL,
    ends_on        date        NOT NULL,
    status         varchar(7)  NOT NULL DEFAULT 'planned' CHECK (status IN ('planned', 'running', 'done', 'skipped')),
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT enrollment_items_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT enrollment_items_sequence_uq UNIQUE (enrollment_id, sequence) DEFERRABLE INITIALLY DEFERRED,
    CONSTRAINT enrollment_items_enrollment_fk FOREIGN KEY (company_id, enrollment_id) REFERENCES enrollments (company_id, id) ON DELETE CASCADE,
    CONSTRAINT enrollment_items_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id),
    CONSTRAINT enrollment_items_room_fk FOREIGN KEY (company_id, room_id) REFERENCES rooms (company_id, id),
    CONSTRAINT enrollment_items_slot_fk FOREIGN KEY (company_id, slot_id) REFERENCES time_slots (company_id, id),
    CONSTRAINT enrollment_items_teacher_fk FOREIGN KEY (company_id, teacher_id) REFERENCES users (company_id, id),
    CONSTRAINT enrollment_items_dates_chk CHECK (ends_on >= starts_on),
    CONSTRAINT enrollment_items_seat_chk CHECK ((room_id IS NULL) = (slot_id IS NULL))
);
CREATE INDEX enrollment_items_enrollment_fk_idx ON enrollment_items (company_id, enrollment_id);
-- capacity: "seats taken in room R, slot S on any day of [from, to]" = one GiST probe on live rows only
CREATE INDEX enrollment_items_capacity_idx ON enrollment_items USING gist (room_id, slot_id, daterange(starts_on, ends_on, '[]'))
    WHERE status IN ('planned', 'running');
CREATE INDEX enrollment_items_room_fk_idx ON enrollment_items (company_id, room_id) WHERE room_id IS NOT NULL;
CREATE INDEX enrollment_items_slot_fk_idx ON enrollment_items (company_id, slot_id) WHERE slot_id IS NOT NULL;
CREATE INDEX enrollment_items_course_fk_idx ON enrollment_items (company_id, course_id, starts_on);
-- teacher timetable / "my classes"
CREATE INDEX enrollment_items_teacher_fk_idx ON enrollment_items (company_id, teacher_id, starts_on) WHERE teacher_id IS NOT NULL;
-- dashboard "upcoming course starts" and the daily planned->running job
CREATE INDEX enrollment_items_upcoming_idx ON enrollment_items (company_id, starts_on) WHERE status = 'planned';

-- max_marks is a SNAPSHOT of the component maximum at entry time (the component default may change later).
CREATE TABLE enrollment_marks (
    id                  uuid PRIMARY KEY,
    company_id          uuid         NOT NULL,
    enrollment_item_id  uuid         NOT NULL,
    component_id        uuid         NOT NULL,
    obtained            numeric(5,2) NOT NULL,
    max_marks           numeric(5,2) NOT NULL CHECK (max_marks > 0),
    entered_by          bigint       REFERENCES users (id),
    created_at          timestamptz  NOT NULL DEFAULT now(),
    updated_at          timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT enrollment_marks_item_fk FOREIGN KEY (company_id, enrollment_item_id) REFERENCES enrollment_items (company_id, id) ON DELETE CASCADE,
    CONSTRAINT enrollment_marks_component_fk FOREIGN KEY (company_id, component_id) REFERENCES assessment_components (company_id, id),
    CONSTRAINT enrollment_marks_item_component_uq UNIQUE (enrollment_item_id, component_id),
    CONSTRAINT enrollment_marks_range_chk CHECK (obtained >= 0 AND obtained <= max_marks)
);
CREATE INDEX enrollment_marks_item_fk_idx ON enrollment_marks (company_id, enrollment_item_id);
CREATE INDEX enrollment_marks_component_fk_idx ON enrollment_marks (company_id, component_id);
CREATE INDEX enrollment_marks_entered_by_fk_idx ON enrollment_marks (entered_by) WHERE entered_by IS NOT NULL;

-- Minimal attendance: one row per course run and day. Narrow row; BRIN on the date for period scans of a large table.
CREATE TABLE attendance (
    id                  uuid PRIMARY KEY,
    company_id          uuid        NOT NULL,
    enrollment_item_id  uuid        NOT NULL,
    date                date        NOT NULL,
    status              varchar(7)  NOT NULL CHECK (status IN ('present', 'absent', 'late', 'leave')),
    marked_by           bigint      REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT attendance_item_fk FOREIGN KEY (company_id, enrollment_item_id) REFERENCES enrollment_items (company_id, id) ON DELETE CASCADE,
    CONSTRAINT attendance_item_date_uq UNIQUE (enrollment_item_id, date)
);
CREATE INDEX attendance_item_fk_idx ON attendance (company_id, enrollment_item_id);
CREATE INDEX attendance_date_brin ON attendance USING brin (date);
CREATE INDEX attendance_marked_by_fk_idx ON attendance (marked_by) WHERE marked_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['attendance', 'enrollment_marks', 'enrollment_items', 'enrollments'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
    }
};
