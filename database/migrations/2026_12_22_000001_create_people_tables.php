<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Students, guardians, contact points, documents, notes, status history, transfers.
// Students are company-level people with a HOME branch (branch_id); enrolments/invoices are the branch-level documents.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- students.status_id is the CURRENT status (read on every list); student_status_history is the append-only log of changes.
-- Contacts live in contact_points (any number of mobiles / e-mails, per-channel opt-ins); guardians in guardians.
-- cnic = 13 digits, no dashes (formatted on display). Unique per company only while present and not soft-deleted.
CREATE TABLE students (
    id                     uuid PRIMARY KEY,
    company_id             uuid         NOT NULL REFERENCES companies (id),
    branch_id              uuid         NOT NULL,
    admission_no           varchar(30)  NOT NULL,
    first_name             varchar(60)  NOT NULL CHECK (btrim(first_name) <> ''),
    last_name              varchar(60),
    gender                 varchar(6)   NOT NULL CHECK (gender IN ('male', 'female', 'other')),
    dob                    date         CHECK (dob > DATE '1900-01-01'),
    cnic                   char(13)     CHECK (cnic ~ '^[0-9]{13}$'),
    qualification_id       uuid,
    district_id            uuid,
    address                varchar(255),
    blood_group_id         uuid,
    status_id              uuid         NOT NULL,
    admitted_on            date         NOT NULL,
    referral_source_id     uuid,
    admission_type_id      uuid,
    computer_knowledge_id  uuid,
    created_by             bigint       REFERENCES users (id),
    created_at             timestamptz  NOT NULL DEFAULT now(),
    updated_at             timestamptz  NOT NULL DEFAULT now(),
    deleted_at             timestamptz,
    CONSTRAINT students_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT students_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT students_qualification_fk FOREIGN KEY (company_id, qualification_id) REFERENCES qualifications (company_id, id),
    CONSTRAINT students_district_fk FOREIGN KEY (company_id, district_id) REFERENCES districts (company_id, id),
    CONSTRAINT students_blood_group_fk FOREIGN KEY (company_id, blood_group_id) REFERENCES blood_groups (company_id, id),
    CONSTRAINT students_status_fk FOREIGN KEY (company_id, status_id) REFERENCES student_statuses (company_id, id),
    CONSTRAINT students_referral_source_fk FOREIGN KEY (company_id, referral_source_id) REFERENCES lookups (company_id, id),
    CONSTRAINT students_admission_type_fk FOREIGN KEY (company_id, admission_type_id) REFERENCES lookups (company_id, id),
    CONSTRAINT students_computer_knowledge_fk FOREIGN KEY (company_id, computer_knowledge_id) REFERENCES lookups (company_id, id),
    CONSTRAINT students_dob_chk CHECK (dob IS NULL OR dob < admitted_on)
);
CREATE UNIQUE INDEX students_admission_no_uq ON students (company_id, admission_no);
CREATE UNIQUE INDEX students_cnic_uq ON students (company_id, cnic) WHERE cnic IS NOT NULL AND deleted_at IS NULL;
-- list screens: newest admissions first, keyset cursor (admitted_on, id); one branch / all branches
CREATE INDEX students_branch_list_idx ON students (company_id, branch_id, admitted_on DESC, id DESC) WHERE deleted_at IS NULL;
CREATE INDEX students_company_list_idx ON students (company_id, admitted_on DESC, id DESC) WHERE deleted_at IS NULL;
-- status filter + dashboard "students by status/branch" (also the status FK index)
CREATE INDEX students_status_fk_idx ON students (company_id, status_id, branch_id);
-- 3+ character substring / fuzzy name search; 1-2 characters use the prefix index
CREATE INDEX students_name_trgm_idx ON students USING gin (lower(first_name || ' ' || coalesce(last_name, '')) gin_trgm_ops) WHERE deleted_at IS NULL;
CREATE INDEX students_name_prefix_idx ON students (company_id, lower(first_name) text_pattern_ops) WHERE deleted_at IS NULL;
CREATE INDEX students_admission_no_prefix_idx ON students (company_id, lower(admission_no) text_pattern_ops);
CREATE INDEX students_district_fk_idx ON students (company_id, district_id) WHERE district_id IS NOT NULL;
CREATE INDEX students_qualification_fk_idx ON students (company_id, qualification_id) WHERE qualification_id IS NOT NULL;
CREATE INDEX students_blood_group_fk_idx ON students (company_id, blood_group_id) WHERE blood_group_id IS NOT NULL;
CREATE INDEX students_referral_source_fk_idx ON students (company_id, referral_source_id) WHERE referral_source_id IS NOT NULL;
CREATE INDEX students_admission_type_fk_idx ON students (company_id, admission_type_id) WHERE admission_type_id IS NOT NULL;
CREATE INDEX students_computer_knowledge_fk_idx ON students (company_id, computer_knowledge_id) WHERE computer_knowledge_id IS NOT NULL;
CREATE INDEX students_created_by_fk_idx ON students (created_by) WHERE created_by IS NOT NULL;

-- lookup columns must point at the right lookup type
CREATE OR REPLACE FUNCTION ims_students_lookup_types() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_assert_lookup_type(NEW.referral_source_id, 'referral_source');
    PERFORM ims_assert_lookup_type(NEW.admission_type_id, 'admission_type');
    PERFORM ims_assert_lookup_type(NEW.computer_knowledge_id, 'computer_knowledge');
    RETURN NEW;
END $$;
CREATE TRIGGER students_lookup_types_trg
    BEFORE INSERT OR UPDATE OF referral_source_id, admission_type_id, computer_knowledge_id ON students
    FOR EACH ROW EXECUTE FUNCTION ims_students_lookup_types();

-- A guardian (father, mother, husband...) can be linked to several students (siblings) through student_guardians.
CREATE TABLE guardians (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    name        varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    cnic        char(13)     CHECK (cnic ~ '^[0-9]{13}$'),
    occupation  varchar(80),
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT guardians_company_id_id_uq UNIQUE (company_id, id)
);
CREATE UNIQUE INDEX guardians_cnic_uq ON guardians (company_id, cnic) WHERE cnic IS NOT NULL;
CREATE INDEX guardians_name_trgm_idx ON guardians USING gin (lower(name) gin_trgm_ops);

CREATE TABLE student_guardians (
    id            uuid PRIMARY KEY,
    company_id    uuid        NOT NULL,
    student_id    uuid        NOT NULL,
    guardian_id   uuid        NOT NULL,
    relationship  varchar(8)  NOT NULL
                  CHECK (relationship IN ('father', 'mother', 'husband', 'wife', 'brother', 'sister', 'uncle', 'guardian', 'other')),
    is_primary    boolean     NOT NULL DEFAULT false,
    is_emergency  boolean     NOT NULL DEFAULT false,
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT student_guardians_pair_uq UNIQUE (student_id, guardian_id),
    CONSTRAINT student_guardians_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE CASCADE,
    CONSTRAINT student_guardians_guardian_fk FOREIGN KEY (company_id, guardian_id) REFERENCES guardians (company_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX student_guardians_one_primary_uq ON student_guardians (student_id) WHERE is_primary;
CREATE INDEX student_guardians_guardian_fk_idx ON student_guardians (company_id, guardian_id);
CREATE INDEX student_guardians_student_fk_idx ON student_guardians (company_id, student_id);

-- Contact points: exclusive arc (exactly one owner column set) instead of a polymorphic owner_type/owner_id, so every row has a
-- real foreign key and cascades with its owner. `value` is stored canonical: E.164 for phones (+923001234567), lower-case e-mail;
-- formatting is a display concern. Channel opt-ins are only possible on a matching kind.
CREATE TABLE contact_points (
    id                uuid PRIMARY KEY,
    company_id        uuid         NOT NULL,
    student_id        uuid,
    guardian_id       uuid,
    user_id           bigint,
    kind              varchar(8)   NOT NULL CHECK (kind IN ('mobile', 'landline', 'email')),
    value             varchar(120) NOT NULL,
    phone_network_id  uuid,
    label             varchar(30),
    is_primary        boolean      NOT NULL DEFAULT false,
    sms_opt_in        boolean      NOT NULL DEFAULT false,
    whatsapp_opt_in   boolean      NOT NULL DEFAULT false,
    email_opt_in      boolean      NOT NULL DEFAULT false,
    is_active         boolean      NOT NULL DEFAULT true,
    created_at        timestamptz  NOT NULL DEFAULT now(),
    updated_at        timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT contact_points_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT contact_points_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE CASCADE,
    CONSTRAINT contact_points_guardian_fk FOREIGN KEY (company_id, guardian_id) REFERENCES guardians (company_id, id) ON DELETE CASCADE,
    CONSTRAINT contact_points_user_fk FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE CASCADE,
    CONSTRAINT contact_points_network_fk FOREIGN KEY (company_id, phone_network_id) REFERENCES phone_networks (company_id, id),
    CONSTRAINT contact_points_one_owner_chk CHECK (num_nonnulls(student_id, guardian_id, user_id) = 1),
    CONSTRAINT contact_points_value_chk CHECK (
        (kind = 'email' AND value = lower(value) AND value ~ '^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$')
        OR (kind <> 'email' AND value ~ '^\+[1-9][0-9]{7,14}$')),
    CONSTRAINT contact_points_phone_channels_chk CHECK (kind = 'mobile' OR (phone_network_id IS NULL AND NOT sms_opt_in AND NOT whatsapp_opt_in)),
    CONSTRAINT contact_points_email_channel_chk CHECK (kind = 'email' OR NOT email_opt_in)
);
CREATE UNIQUE INDEX contact_points_student_value_uq ON contact_points (student_id, value) WHERE student_id IS NOT NULL;
CREATE UNIQUE INDEX contact_points_guardian_value_uq ON contact_points (guardian_id, value) WHERE guardian_id IS NOT NULL;
CREATE UNIQUE INDEX contact_points_user_value_uq ON contact_points (user_id, value) WHERE user_id IS NOT NULL;
CREATE UNIQUE INDEX contact_points_student_primary_uq ON contact_points (student_id, kind) WHERE is_primary AND student_id IS NOT NULL;
CREATE UNIQUE INDEX contact_points_guardian_primary_uq ON contact_points (guardian_id, kind) WHERE is_primary AND guardian_id IS NOT NULL;
CREATE UNIQUE INDEX contact_points_user_primary_uq ON contact_points (user_id, kind) WHERE is_primary AND user_id IS NOT NULL;
CREATE INDEX contact_points_student_fk_idx ON contact_points (company_id, student_id) WHERE student_id IS NOT NULL;
CREATE INDEX contact_points_guardian_fk_idx ON contact_points (company_id, guardian_id) WHERE guardian_id IS NOT NULL;
CREATE INDEX contact_points_user_fk_idx ON contact_points (company_id, user_id) WHERE user_id IS NOT NULL;
CREATE INDEX contact_points_network_fk_idx ON contact_points (company_id, phone_network_id) WHERE phone_network_id IS NOT NULL;
-- exact lookup ("who already has this number?", duplicate warning at admission) and partial-digit search
CREATE INDEX contact_points_value_idx ON contact_points (company_id, value);
CREATE INDEX contact_points_value_trgm_idx ON contact_points USING gin (value gin_trgm_ops);

-- Files sit on the PRIVATE disk and are served by an authorizing controller (camera capture or upload).
CREATE TABLE student_documents (
    id           uuid PRIMARY KEY,
    company_id   uuid         NOT NULL,
    student_id   uuid         NOT NULL,
    kind         varchar(10)  NOT NULL CHECK (kind IN ('photo', 'cnic_front', 'cnic_back', 'other')),
    disk         varchar(20)  NOT NULL DEFAULT 'private',
    path         varchar(255) NOT NULL,
    mime         varchar(80)  NOT NULL CHECK (mime ~ '^[a-z]+/[a-z0-9.+-]+$'),
    size_bytes   integer      NOT NULL CHECK (size_bytes BETWEEN 1 AND 26214400),
    taken_at     timestamptz,
    uploaded_by  bigint       REFERENCES users (id),
    created_at   timestamptz  NOT NULL DEFAULT now(),
    updated_at   timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT student_documents_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE CASCADE,
    CONSTRAINT student_documents_path_uq UNIQUE (disk, path)
);
CREATE INDEX student_documents_student_fk_idx ON student_documents (company_id, student_id, kind, created_at DESC);
CREATE INDEX student_documents_uploaded_by_fk_idx ON student_documents (uploaded_by) WHERE uploaded_by IS NOT NULL;

CREATE TABLE student_notes (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL,
    student_id  uuid        NOT NULL,
    body        text        NOT NULL CHECK (length(btrim(body)) BETWEEN 1 AND 5000),
    created_by  bigint      REFERENCES users (id),
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT student_notes_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE CASCADE
);
CREATE INDEX student_notes_student_fk_idx ON student_notes (company_id, student_id, created_at DESC);
CREATE INDEX student_notes_created_by_fk_idx ON student_notes (created_by) WHERE created_by IS NOT NULL;

-- Append-only (trigger below): one row per real status change.
CREATE TABLE student_status_history (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL,
    student_id  uuid         NOT NULL,
    status_id   uuid         NOT NULL,
    changed_at  timestamptz  NOT NULL DEFAULT now(),
    reason      varchar(255),
    changed_by  bigint       REFERENCES users (id),
    CONSTRAINT student_status_history_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT student_status_history_status_fk FOREIGN KEY (company_id, status_id) REFERENCES student_statuses (company_id, id)
);
CREATE INDEX student_status_history_student_fk_idx ON student_status_history (company_id, student_id, changed_at DESC);
CREATE INDEX student_status_history_status_fk_idx ON student_status_history (company_id, status_id);
CREATE INDEX student_status_history_changed_by_fk_idx ON student_status_history (changed_by) WHERE changed_by IS NOT NULL;

CREATE OR REPLACE FUNCTION ims_forbid_change() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'append_only: % rows cannot be changed or deleted', TG_TABLE_NAME USING ERRCODE = '42501';
END $$;
CREATE TRIGGER student_status_history_append_only_trg
    BEFORE UPDATE OR DELETE ON student_status_history FOR EACH ROW EXECUTE FUNCTION ims_forbid_change();

CREATE TABLE student_transfers (
    id              uuid PRIMARY KEY,
    company_id      uuid         NOT NULL,
    student_id      uuid         NOT NULL,
    from_branch_id  uuid         NOT NULL,
    to_branch_id    uuid         NOT NULL,
    effective_on    date         NOT NULL,
    reason          varchar(255) NOT NULL CHECK (btrim(reason) <> ''),
    requested_by    bigint       REFERENCES users (id),
    approved_by     bigint       REFERENCES users (id),
    approved_at     timestamptz,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT student_transfers_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT student_transfers_from_fk FOREIGN KEY (company_id, from_branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT student_transfers_to_fk FOREIGN KEY (company_id, to_branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT student_transfers_branches_chk CHECK (from_branch_id <> to_branch_id),
    CONSTRAINT student_transfers_approval_chk CHECK ((approved_by IS NULL) = (approved_at IS NULL))
);
CREATE INDEX student_transfers_student_fk_idx ON student_transfers (company_id, student_id, effective_on DESC);
CREATE INDEX student_transfers_from_fk_idx ON student_transfers (company_id, from_branch_id, effective_on DESC);
CREATE INDEX student_transfers_to_fk_idx ON student_transfers (company_id, to_branch_id, effective_on DESC);
CREATE INDEX student_transfers_requested_by_fk_idx ON student_transfers (requested_by) WHERE requested_by IS NOT NULL;
CREATE INDEX student_transfers_approved_by_fk_idx ON student_transfers (approved_by) WHERE approved_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['student_transfers', 'student_status_history', 'student_notes', 'student_documents', 'contact_points',
            'student_guardians', 'guardians', 'students'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
        DB::statement('DROP FUNCTION IF EXISTS ims_forbid_change() CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS ims_students_lookup_types() CASCADE');
    }
};
