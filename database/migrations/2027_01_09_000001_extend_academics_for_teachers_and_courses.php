<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Academic flexibility (owner requirements, Dec 2026):
//  * courses designable from settings: category, own fixed length (15 days, 1 month, 3 months ...), own daily hours, room kind;
//  * programs: category + billing mode (`single` = one invoice at the start, for short courses);
//  * default teachers per course (course_teachers) and SEVERAL teachers per course run (enrollment_item_teachers:
//    the lead stays in enrollment_items.teacher_id, co-teachers such as "Practical" are rows here);
//  * view enrollment_item_teacher_links = every (item, teacher) pair, lead included: the ONE place teacher scopes and
//    teacher reports read from;
//  * programme composition with choices: required courses + elective groups (choose N of M), per-programme course length;
//  * legacy admission fields that had no home yet: "Certification required" (lookup) and "Applied for" (programmes, multi).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- duration_value + duration_unit: FIXED length of one run, independent of the pace (NULL = credit_hours / pace hours per day).
-- days = working days; weeks / months = calendar span from the first class, ending on the last working day inside it.
-- hours_per_day: fixed daily class length of this course (NULL = the enrolment's pace decides). room_kind: needs a lab / classroom.
ALTER TABLE courses
    ADD COLUMN category        varchar(9)   NOT NULL DEFAULT 'computer' CHECK (category IN ('computer', 'language', 'exam_prep', 'other')),
    ADD COLUMN duration_value  smallint,
    ADD COLUMN duration_unit   varchar(6)   CHECK (duration_unit IN ('days', 'weeks', 'months')),
    ADD COLUMN hours_per_day   numeric(3,1) CHECK (hours_per_day > 0 AND hours_per_day <= 12),
    ADD COLUMN room_kind       varchar(9)   CHECK (room_kind IN ('lab', 'classroom')),
    ADD CONSTRAINT courses_duration_chk CHECK ((duration_value IS NULL) = (duration_unit IS NULL)
        AND (duration_value IS NULL OR duration_value BETWEEN 1 AND 400));
CREATE INDEX courses_category_idx ON courses (company_id, category) WHERE is_active;

-- billing_mode: per_course = admission + one invoice per course + certificate (diplomas); single = everything in ONE invoice
-- issued on the enrolment day and due on the first class (15-day / 1-month short courses).
ALTER TABLE programs
    ADD COLUMN category      varchar(9)  NOT NULL DEFAULT 'computer' CHECK (category IN ('computer', 'language', 'exam_prep', 'other')),
    ADD COLUMN billing_mode  varchar(10) NOT NULL DEFAULT 'per_course' CHECK (billing_mode IN ('per_course', 'single'));
CREATE INDEX programs_category_idx ON programs (company_id, category) WHERE is_active;

-- Elective groups of a programme ("choose 2 of Photoshop / Illustrator / Premiere"). A program_courses row with
-- elective_group_id NULL is REQUIRED; with a group it is one of the choices of that group.
CREATE TABLE program_elective_groups (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    program_id  uuid        NOT NULL,
    name        varchar(80) NOT NULL CHECK (btrim(name) <> ''),
    name_ur     varchar(80),
    min_select  smallint    NOT NULL DEFAULT 1 CHECK (min_select >= 0),
    max_select  smallint    NOT NULL DEFAULT 1,
    sort        smallint    NOT NULL DEFAULT 1,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT program_elective_groups_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT program_elective_groups_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT program_elective_groups_select_chk CHECK (max_select >= min_select AND max_select >= 1)
);
CREATE INDEX program_elective_groups_program_fk_idx ON program_elective_groups (company_id, program_id, sort);

-- duration_value/unit here = this course's length INSIDE this programme (overrides the course's own length).
ALTER TABLE program_courses
    ADD COLUMN elective_group_id uuid,
    ADD COLUMN duration_value smallint,
    ADD COLUMN duration_unit varchar(6) CHECK (duration_unit IN ('days', 'weeks', 'months')),
    ADD CONSTRAINT program_courses_elective_group_fk FOREIGN KEY (company_id, elective_group_id) REFERENCES program_elective_groups (company_id, id) ON DELETE SET NULL (elective_group_id),
    ADD CONSTRAINT program_courses_duration_chk CHECK ((duration_value IS NULL) = (duration_unit IS NULL)
        AND (duration_value IS NULL OR duration_value BETWEEN 1 AND 400));
CREATE INDEX program_courses_elective_group_fk_idx ON program_courses (company_id, elective_group_id) WHERE elective_group_id IS NOT NULL;

-- Default teacher(s) of a course, proposed by the enrolment wizard (sort 1 = lead). role: free label ("Theory", "Practical").
CREATE TABLE course_teachers (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    course_id   uuid        NOT NULL,
    teacher_id  bigint      NOT NULL,
    role        varchar(40),
    sort        smallint    NOT NULL DEFAULT 1 CHECK (sort > 0),
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT course_teachers_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id) ON DELETE CASCADE,
    CONSTRAINT course_teachers_teacher_fk FOREIGN KEY (company_id, teacher_id) REFERENCES users (company_id, id) ON DELETE CASCADE,
    CONSTRAINT course_teachers_uq UNIQUE (course_id, teacher_id)
);
CREATE INDEX course_teachers_course_fk_idx ON course_teachers (company_id, course_id, sort);
CREATE INDEX course_teachers_teacher_fk_idx ON course_teachers (company_id, teacher_id);

-- Co-teachers of one course run (the lead is enrollment_items.teacher_id, or the enrolment's teacher when that is NULL).
CREATE TABLE enrollment_item_teachers (
    id                  uuid PRIMARY KEY,
    company_id          uuid        NOT NULL,
    enrollment_item_id  uuid        NOT NULL,
    teacher_id          bigint      NOT NULL,
    role                varchar(40),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT enrollment_item_teachers_item_fk FOREIGN KEY (company_id, enrollment_item_id) REFERENCES enrollment_items (company_id, id) ON DELETE CASCADE,
    CONSTRAINT enrollment_item_teachers_teacher_fk FOREIGN KEY (company_id, teacher_id) REFERENCES users (company_id, id),
    CONSTRAINT enrollment_item_teachers_uq UNIQUE (enrollment_item_id, teacher_id)
);
CREATE INDEX enrollment_item_teachers_item_fk_idx ON enrollment_item_teachers (company_id, enrollment_item_id);
-- "my students" / teacher reports: all runs of a teacher
CREATE INDEX enrollment_item_teachers_teacher_fk_idx ON enrollment_item_teachers (company_id, teacher_id);

-- a co-teacher row must not repeat the run's lead teacher (one fact, one place)
CREATE OR REPLACE FUNCTION ims_item_teacher_not_lead() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF EXISTS (SELECT 1 FROM enrollment_items ei JOIN enrollments e ON e.id = ei.enrollment_id
               WHERE ei.id = NEW.enrollment_item_id AND coalesce(ei.teacher_id, e.teacher_id) = NEW.teacher_id) THEN
        RAISE EXCEPTION 'teacher_duplicate: teacher % already leads this course run', NEW.teacher_id USING ERRCODE = '23505';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER enrollment_item_teachers_not_lead_trg BEFORE INSERT OR UPDATE OF teacher_id ON enrollment_item_teachers
    FOR EACH ROW EXECUTE FUNCTION ims_item_teacher_not_lead();

-- Every teacher of every course run: the lead (item teacher, else the enrolment's default teacher) + co-teachers.
CREATE OR REPLACE VIEW enrollment_item_teacher_links AS
SELECT ei.company_id, ei.id AS enrollment_item_id, coalesce(ei.teacher_id, e.teacher_id) AS teacher_id,
       NULL::varchar(40) AS role, true AS is_lead
  FROM enrollment_items ei JOIN enrollments e ON e.id = ei.enrollment_id
 WHERE coalesce(ei.teacher_id, e.teacher_id) IS NOT NULL
UNION ALL
SELECT t.company_id, t.enrollment_item_id, t.teacher_id, t.role, false
  FROM enrollment_item_teachers t;

-- Legacy "Certification required" (AJK-TEVTA, MCSIT, NAVTTC ...): one more lookup type + student column.
ALTER TABLE lookups DROP CONSTRAINT lookups_type_check;
ALTER TABLE lookups ADD CONSTRAINT lookups_type_check
    CHECK (type IN ('admission_type', 'computer_knowledge', 'referral_source', 'concession_reason', 'certification_required'));
ALTER TABLE lookups ALTER COLUMN type TYPE varchar(24);
ALTER TABLE students ADD COLUMN certification_required_id uuid,
    ADD CONSTRAINT students_certification_required_fk FOREIGN KEY (company_id, certification_required_id) REFERENCES lookups (company_id, id);
CREATE INDEX students_certification_required_fk_idx ON students (company_id, certification_required_id) WHERE certification_required_id IS NOT NULL;

CREATE OR REPLACE FUNCTION ims_students_lookup_types() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_assert_lookup_type(NEW.referral_source_id, 'referral_source');
    PERFORM ims_assert_lookup_type(NEW.admission_type_id, 'admission_type');
    PERFORM ims_assert_lookup_type(NEW.computer_knowledge_id, 'computer_knowledge');
    PERFORM ims_assert_lookup_type(NEW.certification_required_id, 'certification_required');
    RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS students_lookup_types_trg ON students;
CREATE TRIGGER students_lookup_types_trg
    BEFORE INSERT OR UPDATE OF referral_source_id, admission_type_id, computer_knowledge_id, certification_required_id ON students
    FOR EACH ROW EXECUTE FUNCTION ims_students_lookup_types();

-- Legacy "Applied for": programmes ticked on the admission form (interest), independent of actual enrolments.
CREATE TABLE student_applied_programs (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    student_id  uuid        NOT NULL,
    program_id  uuid        NOT NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT student_applied_programs_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE CASCADE,
    CONSTRAINT student_applied_programs_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT student_applied_programs_uq UNIQUE (student_id, program_id)
);
CREATE INDEX student_applied_programs_student_fk_idx ON student_applied_programs (company_id, student_id);
CREATE INDEX student_applied_programs_program_fk_idx ON student_applied_programs (company_id, program_id);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS student_applied_programs;
CREATE OR REPLACE FUNCTION ims_students_lookup_types() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_assert_lookup_type(NEW.referral_source_id, 'referral_source');
    PERFORM ims_assert_lookup_type(NEW.admission_type_id, 'admission_type');
    PERFORM ims_assert_lookup_type(NEW.computer_knowledge_id, 'computer_knowledge');
    RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS students_lookup_types_trg ON students;
CREATE TRIGGER students_lookup_types_trg BEFORE INSERT OR UPDATE OF referral_source_id, admission_type_id, computer_knowledge_id ON students
    FOR EACH ROW EXECUTE FUNCTION ims_students_lookup_types();
ALTER TABLE students DROP COLUMN IF EXISTS certification_required_id;
DELETE FROM lookups WHERE type = 'certification_required';
ALTER TABLE lookups DROP CONSTRAINT lookups_type_check;
ALTER TABLE lookups ALTER COLUMN type TYPE varchar(20);
ALTER TABLE lookups ADD CONSTRAINT lookups_type_check CHECK (type IN ('admission_type', 'computer_knowledge', 'referral_source', 'concession_reason'));
DROP VIEW IF EXISTS enrollment_item_teacher_links;
DROP TABLE IF EXISTS enrollment_item_teachers;
DROP FUNCTION IF EXISTS ims_item_teacher_not_lead();
DROP TABLE IF EXISTS course_teachers;
ALTER TABLE program_courses DROP CONSTRAINT IF EXISTS program_courses_duration_chk, DROP COLUMN IF EXISTS duration_unit,
    DROP COLUMN IF EXISTS duration_value, DROP COLUMN IF EXISTS elective_group_id;
DROP TABLE IF EXISTS program_elective_groups;
ALTER TABLE programs DROP COLUMN IF EXISTS billing_mode, DROP COLUMN IF EXISTS category;
ALTER TABLE courses DROP CONSTRAINT IF EXISTS courses_duration_chk, DROP COLUMN IF EXISTS room_kind, DROP COLUMN IF EXISTS hours_per_day,
    DROP COLUMN IF EXISTS duration_unit, DROP COLUMN IF EXISTS duration_value, DROP COLUMN IF EXISTS category;
SQL);
    }
};
