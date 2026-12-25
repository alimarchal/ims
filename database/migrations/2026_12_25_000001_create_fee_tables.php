<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Fee heads, effective-dated rates, discount schemes, late fee rules.
// A rate change NEVER updates an amount in place: the old row gets effective_to = day before, a new row starts the next day
// (both in one transaction). History therefore answers "what did course X cost on date D" exactly.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- income_account_role: accounting account ROLE (not a code) the accounting bridge credits for this head.
CREATE TABLE fee_types (
    id                   uuid PRIMARY KEY,
    company_id           uuid        NOT NULL REFERENCES companies (id),
    code                 varchar(30) NOT NULL CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    name                 varchar(80) NOT NULL CHECK (btrim(name) <> ''),
    name_ur              varchar(80),
    kind                 varchar(12) NOT NULL
                         CHECK (kind IN ('registration', 'tuition', 'diploma', 'exam', 'material', 'fine', 'other')),
    income_account_role  varchar(60),
    sort                 smallint    NOT NULL DEFAULT 0,
    is_active            boolean     NOT NULL DEFAULT true,
    created_at           timestamptz NOT NULL DEFAULT now(),
    updated_at           timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT fee_types_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT fee_types_code_uq UNIQUE (company_id, code)
);

-- Scope by nullable keys: course_id (one course), program_id (one program), neither = global; pace_plan_id NULL = any pace;
-- branch_id NULL = every branch (a branch row overrides). The EXCLUDE constraint makes two rates for the same key
-- with overlapping [effective_from, effective_to] impossible (effective_to inclusive, NULL = open ended).
-- Deferrable so "close old + open new" may run in either order inside one transaction.
CREATE TABLE fee_rates (
    id               uuid PRIMARY KEY,
    company_id       uuid          NOT NULL,
    fee_type_id      uuid          NOT NULL,
    course_id        uuid,
    program_id       uuid,
    pace_plan_id     uuid,
    branch_id        uuid,
    amount           numeric(14,2) NOT NULL CHECK (amount >= 0),
    effective_from   date          NOT NULL,
    effective_to     date,
    reason           varchar(255),
    fee_revision_id  uuid,
    created_by       bigint        REFERENCES users (id),
    created_at       timestamptz   NOT NULL DEFAULT now(),
    updated_at       timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT fee_rates_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT fee_rates_fee_type_fk FOREIGN KEY (company_id, fee_type_id) REFERENCES fee_types (company_id, id),
    CONSTRAINT fee_rates_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id),
    CONSTRAINT fee_rates_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id),
    CONSTRAINT fee_rates_pace_plan_fk FOREIGN KEY (company_id, pace_plan_id) REFERENCES pace_plans (company_id, id),
    CONSTRAINT fee_rates_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT fee_rates_period_chk CHECK (effective_to IS NULL OR effective_to >= effective_from),
    CONSTRAINT fee_rates_scope_chk CHECK (course_id IS NULL OR program_id IS NULL),
    CONSTRAINT fee_rates_no_overlap EXCLUDE USING gist (
        company_id WITH =,
        fee_type_id WITH =,
        (COALESCE(course_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        (COALESCE(program_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        (COALESCE(pace_plan_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        (COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        daterange(effective_from, effective_to, '[]') WITH &&
    ) DEFERRABLE INITIALLY IMMEDIATE
);
-- FeeRateResolver: (company, fee type) equality then the candidates of one head (a few dozen rows) are ranked in SQL
CREATE INDEX fee_rates_fee_type_fk_idx ON fee_rates (company_id, fee_type_id, effective_from DESC);
CREATE INDEX fee_rates_course_fk_idx ON fee_rates (company_id, course_id) WHERE course_id IS NOT NULL;
CREATE INDEX fee_rates_program_fk_idx ON fee_rates (company_id, program_id) WHERE program_id IS NOT NULL;
CREATE INDEX fee_rates_pace_plan_fk_idx ON fee_rates (company_id, pace_plan_id) WHERE pace_plan_id IS NOT NULL;
CREATE INDEX fee_rates_branch_fk_idx ON fee_rates (company_id, branch_id) WHERE branch_id IS NOT NULL;
CREATE INDEX fee_rates_fee_revision_fk_idx ON fee_rates (company_id, fee_revision_id) WHERE fee_revision_id IS NOT NULL;
CREATE INDEX fee_rates_created_by_fk_idx ON fee_rates (created_by) WHERE created_by IS NOT NULL;

-- percent (value <= 100) or flat amount per eligible line. Fee kinds the scheme applies to: discount_scheme_fee_kinds
-- (no rows = every kind). coupon_code is upper-case and unique per company.
CREATE TABLE discount_schemes (
    id                 uuid PRIMARY KEY,
    company_id         uuid          NOT NULL REFERENCES companies (id),
    code               varchar(30)   NOT NULL CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    name               varchar(80)   NOT NULL CHECK (btrim(name) <> ''),
    type               varchar(7)    NOT NULL CHECK (type IN ('percent', 'flat')),
    value              numeric(12,2) NOT NULL CHECK (value > 0),
    valid_from         date,
    valid_to           date,
    coupon_code        varchar(30)   CHECK (coupon_code = upper(coupon_code) AND coupon_code ~ '^[A-Z0-9-]{3,30}$'),
    max_redemptions    integer       CHECK (max_redemptions > 0),
    requires_approval  boolean       NOT NULL DEFAULT false,
    is_active          boolean       NOT NULL DEFAULT true,
    created_at         timestamptz   NOT NULL DEFAULT now(),
    updated_at         timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT discount_schemes_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT discount_schemes_code_uq UNIQUE (company_id, code),
    CONSTRAINT discount_schemes_percent_chk CHECK (type <> 'percent' OR value <= 100),
    CONSTRAINT discount_schemes_period_chk CHECK (valid_to IS NULL OR valid_from IS NULL OR valid_to >= valid_from)
);
CREATE UNIQUE INDEX discount_schemes_coupon_uq ON discount_schemes (company_id, coupon_code) WHERE coupon_code IS NOT NULL;

CREATE TABLE discount_scheme_fee_kinds (
    id                  uuid PRIMARY KEY,
    company_id          uuid        NOT NULL,
    discount_scheme_id  uuid        NOT NULL,
    fee_kind            varchar(12) NOT NULL
                        CHECK (fee_kind IN ('registration', 'tuition', 'diploma', 'exam', 'material', 'fine', 'other')),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT discount_scheme_fee_kinds_scheme_fk FOREIGN KEY (company_id, discount_scheme_id)
        REFERENCES discount_schemes (company_id, id) ON DELETE CASCADE,
    CONSTRAINT discount_scheme_fee_kinds_uq UNIQUE (discount_scheme_id, fee_kind)
);
CREATE INDEX discount_scheme_fee_kinds_scheme_fk_idx ON discount_scheme_fee_kinds (company_id, discount_scheme_id);

-- type/value are SNAPSHOTS of the scheme at grant time (the scheme may be edited later); the money per line lands in
-- invoice_lines.discount_amount. Redemptions of a scheme = rows here (index on scheme).
CREATE TABLE enrollment_discounts (
    id                    uuid PRIMARY KEY,
    company_id            uuid          NOT NULL,
    enrollment_id         uuid          NOT NULL,
    discount_scheme_id    uuid          NOT NULL,
    type                  varchar(7)    NOT NULL CHECK (type IN ('percent', 'flat')),
    value                 numeric(12,2) NOT NULL CHECK (value > 0),
    concession_reason_id  uuid,
    note                  varchar(255),
    requested_by          bigint        REFERENCES users (id),
    approved_by           bigint        REFERENCES users (id),
    approved_at           timestamptz,
    created_at            timestamptz   NOT NULL DEFAULT now(),
    updated_at            timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT enrollment_discounts_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT enrollment_discounts_enrollment_fk FOREIGN KEY (company_id, enrollment_id) REFERENCES enrollments (company_id, id) ON DELETE CASCADE,
    CONSTRAINT enrollment_discounts_scheme_fk FOREIGN KEY (company_id, discount_scheme_id) REFERENCES discount_schemes (company_id, id),
    CONSTRAINT enrollment_discounts_reason_fk FOREIGN KEY (company_id, concession_reason_id) REFERENCES lookups (company_id, id),
    CONSTRAINT enrollment_discounts_uq UNIQUE (enrollment_id, discount_scheme_id),
    CONSTRAINT enrollment_discounts_percent_chk CHECK (type <> 'percent' OR value <= 100),
    CONSTRAINT enrollment_discounts_approval_chk CHECK ((approved_by IS NULL) = (approved_at IS NULL))
);
CREATE INDEX enrollment_discounts_enrollment_fk_idx ON enrollment_discounts (company_id, enrollment_id);
CREATE INDEX enrollment_discounts_scheme_fk_idx ON enrollment_discounts (company_id, discount_scheme_id);
CREATE INDEX enrollment_discounts_reason_fk_idx ON enrollment_discounts (company_id, concession_reason_id) WHERE concession_reason_id IS NOT NULL;
CREATE INDEX enrollment_discounts_requested_by_fk_idx ON enrollment_discounts (requested_by) WHERE requested_by IS NOT NULL;
CREATE INDEX enrollment_discounts_approved_by_fk_idx ON enrollment_discounts (approved_by) WHERE approved_by IS NOT NULL;
-- approval queue
CREATE INDEX enrollment_discounts_pending_idx ON enrollment_discounts (company_id, created_at) WHERE approved_at IS NULL;

CREATE OR REPLACE FUNCTION ims_enrollment_discounts_reason_type() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_assert_lookup_type(NEW.concession_reason_id, 'concession_reason');
    RETURN NEW;
END $$;
CREATE TRIGGER enrollment_discounts_reason_type_trg
    BEFORE INSERT OR UPDATE OF concession_reason_id ON enrollment_discounts
    FOR EACH ROW EXECUTE FUNCTION ims_enrollment_discounts_reason_type();

-- Effective dated like fee_rates; branch_id NULL = every branch. The fine is billed as a line of fee_type_id (kind fine).
CREATE TABLE late_fee_rules (
    id              uuid PRIMARY KEY,
    company_id      uuid          NOT NULL,
    branch_id       uuid,
    fee_type_id     uuid          NOT NULL,
    grace_days      smallint      NOT NULL DEFAULT 0 CHECK (grace_days BETWEEN 0 AND 365),
    type            varchar(7)    NOT NULL CHECK (type IN ('percent', 'flat')),
    value           numeric(12,2) NOT NULL CHECK (value > 0),
    cap             numeric(14,2) CHECK (cap > 0),
    effective_from  date          NOT NULL,
    effective_to    date,
    created_by      bigint        REFERENCES users (id),
    created_at      timestamptz   NOT NULL DEFAULT now(),
    updated_at      timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT late_fee_rules_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT late_fee_rules_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT late_fee_rules_fee_type_fk FOREIGN KEY (company_id, fee_type_id) REFERENCES fee_types (company_id, id),
    CONSTRAINT late_fee_rules_percent_chk CHECK (type <> 'percent' OR value <= 100),
    CONSTRAINT late_fee_rules_period_chk CHECK (effective_to IS NULL OR effective_to >= effective_from),
    CONSTRAINT late_fee_rules_no_overlap EXCLUDE USING gist (
        company_id WITH =,
        (COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        daterange(effective_from, effective_to, '[]') WITH &&
    ) DEFERRABLE INITIALLY IMMEDIATE
);
CREATE INDEX late_fee_rules_branch_fk_idx ON late_fee_rules (company_id, branch_id) WHERE branch_id IS NOT NULL;
CREATE INDEX late_fee_rules_fee_type_fk_idx ON late_fee_rules (company_id, fee_type_id);
CREATE INDEX late_fee_rules_created_by_fk_idx ON late_fee_rules (created_by) WHERE created_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['late_fee_rules', 'enrollment_discounts', 'discount_scheme_fee_kinds', 'discount_schemes', 'fee_rates', 'fee_types'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
        DB::statement('DROP FUNCTION IF EXISTS ims_enrollment_discounts_reason_type() CASCADE');
    }
};
