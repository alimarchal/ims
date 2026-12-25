<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Certificate designs (per company) and issued certificates (legal records with a public verification code).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- `key` matches App\Services\Certificates\CertificateTemplates (layout_view = Blade view that draws it).
CREATE TABLE certificate_templates (
    id                uuid PRIMARY KEY,
    company_id        uuid         NOT NULL REFERENCES companies (id),
    key               varchar(40)  NOT NULL CHECK (key ~ '^[a-z0-9_-]+$'),
    name              varchar(80)  NOT NULL,
    orientation       varchar(9)   NOT NULL DEFAULT 'landscape' CHECK (orientation IN ('portrait', 'landscape')),
    layout_view       varchar(100) NOT NULL,
    accent_primary    char(7)      CHECK (accent_primary ~ '^#[0-9A-Fa-f]{6}$'),
    accent_secondary  char(7)      CHECK (accent_secondary ~ '^#[0-9A-Fa-f]{6}$'),
    logo_placement    varchar(6)   NOT NULL DEFAULT 'center' CHECK (logo_placement IN ('left', 'center', 'right', 'none')),
    default_wording   text         CHECK (length(default_wording) <= 2000),
    is_bw_friendly    boolean      NOT NULL DEFAULT false,
    sort              smallint     NOT NULL DEFAULT 0,
    is_active         boolean      NOT NULL DEFAULT true,
    created_at        timestamptz  NOT NULL DEFAULT now(),
    updated_at        timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT certificate_templates_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT certificate_templates_key_uq UNIQUE (company_id, key)
);

-- A certificate is issued for one enrolment: student and program are reached through it (not repeated here).
-- snapshot = legal copy of what was printed (name, father, program, courses, dates, grade...): never recomputed.
-- verify_code: 8-char base32 (A-Z, 2-7), globally unique because /c/{code} is resolved before any tenant is known.
-- Immutable after insert except revocation (trigger).
CREATE TABLE certificate_issues (
    id             uuid PRIMARY KEY,
    company_id     uuid         NOT NULL,
    branch_id      uuid         NOT NULL,
    enrollment_id  uuid         NOT NULL,
    template_id    uuid         NOT NULL,
    serial         varchar(30)  NOT NULL,
    verify_code    char(8)      NOT NULL CHECK (verify_code ~ '^[A-Z2-7]{8}$'),
    issued_on      date         NOT NULL,
    grade          varchar(10),
    snapshot       jsonb        NOT NULL CHECK (jsonb_typeof(snapshot) = 'object'),
    issued_by      bigint       NOT NULL REFERENCES users (id),
    revoked_at     timestamptz,
    revoke_reason  varchar(255),
    revoked_by     bigint       REFERENCES users (id),
    created_at     timestamptz  NOT NULL DEFAULT now(),
    updated_at     timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT certificate_issues_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT certificate_issues_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT certificate_issues_enrollment_fk FOREIGN KEY (company_id, enrollment_id) REFERENCES enrollments (company_id, id),
    CONSTRAINT certificate_issues_template_fk FOREIGN KEY (company_id, template_id) REFERENCES certificate_templates (company_id, id),
    CONSTRAINT certificate_issues_serial_uq UNIQUE (company_id, serial),
    CONSTRAINT certificate_issues_verify_code_uq UNIQUE (verify_code),
    CONSTRAINT certificate_issues_revoke_chk CHECK ((revoked_at IS NULL) = (revoke_reason IS NULL) AND (revoked_at IS NULL) = (revoked_by IS NULL))
);
-- one valid (not revoked) certificate per enrolment
CREATE UNIQUE INDEX certificate_issues_one_valid_uq ON certificate_issues (enrollment_id) WHERE revoked_at IS NULL;
CREATE INDEX certificate_issues_list_idx ON certificate_issues (company_id, branch_id, issued_on DESC);
CREATE INDEX certificate_issues_enrollment_fk_idx ON certificate_issues (company_id, enrollment_id);
CREATE INDEX certificate_issues_template_fk_idx ON certificate_issues (company_id, template_id);
CREATE INDEX certificate_issues_issued_by_fk_idx ON certificate_issues (issued_by);
CREATE INDEX certificate_issues_revoked_by_fk_idx ON certificate_issues (revoked_by) WHERE revoked_by IS NOT NULL;
CREATE INDEX certificate_issues_serial_trgm_idx ON certificate_issues USING gin (serial gin_trgm_ops);

CREATE OR REPLACE FUNCTION ims_certificate_issues_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'certificate_immutable: certificates are revoked, never deleted' USING ERRCODE = 'P0001';
    END IF;
    IF OLD.revoked_at IS NOT NULL THEN
        RAISE EXCEPTION 'certificate_immutable: certificate % is already revoked', OLD.id USING ERRCODE = 'P0001';
    END IF;
    IF (NEW.company_id, NEW.branch_id, NEW.enrollment_id, NEW.template_id, NEW.serial, NEW.verify_code, NEW.issued_on, NEW.grade, NEW.snapshot, NEW.issued_by)
       IS DISTINCT FROM (OLD.company_id, OLD.branch_id, OLD.enrollment_id, OLD.template_id, OLD.serial, OLD.verify_code, OLD.issued_on, OLD.grade, OLD.snapshot, OLD.issued_by) THEN
        RAISE EXCEPTION 'certificate_immutable: an issued certificate can only be revoked (issue a new one instead)' USING ERRCODE = 'P0001';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER certificate_issues_guard_trg BEFORE UPDATE OR DELETE ON certificate_issues
    FOR EACH ROW EXECUTE FUNCTION ims_certificate_issues_guard();
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::statement('DROP TABLE IF EXISTS certificate_issues CASCADE');
        DB::statement('DROP TABLE IF EXISTS certificate_templates CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS ims_certificate_issues_guard() CASCADE');
    }
};
