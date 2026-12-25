<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | Payroll and teacher compensation (module `payroll`, docs/guides/payroll.md).
 |
 |  payroll_profiles          the person paid (a teacher user, or non-login staff), home branch = where fixed pay is booked
 |  payroll_rules             effective-dated pay rules (base salary, fee share %, per class / hour / student, allowance,
 |                            absence deduction, monthly fine, security retention); EXCLUDE = no two overlapping rules per key
 |  payroll_item_weights      split of a course run's fee share between its teachers (default: equal)
 |  teacher_absences          leave / absent days and missed classes (paid or unpaid) feeding deductions
 |  payroll_advances          salary advances and loans repaid in instalments through payroll
 |  payroll_runs              one run per branch and month: draft -> posted (journal) -> paid; unpost while nothing is paid
 |  payroll_run_lines         one payslip per person per run (cached totals maintained with the items, net = generated)
 |  payroll_run_items         transparent payslip lines (auto or manual with reason)
 |  payroll_share_basis       the fee money (allocation or invoice line) a share line was computed from; `counted` rows (posted runs)
 |                            are what later runs compare with: new money, changed allocations and voids become deltas / clawbacks
 |  payroll_security_entries  security deposit ledger per person: retain (payroll), release (payroll), refund (cash at exit)
 | Ledger ids (accounting_journal_entries.id) are plain bigints: the ledger belongs to the accounting package.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE payroll_profiles (
    id            uuid PRIMARY KEY,
    company_id    uuid          NOT NULL,
    branch_id     uuid          NOT NULL,
    user_id       bigint,
    name          varchar(120)  NOT NULL CHECK (btrim(name) <> ''),
    designation   varchar(80),
    phone         varchar(20),
    cnic          varchar(15),
    bank_account  varchar(60),
    joined_on     date          NOT NULL,
    left_on       date,
    is_active     boolean       NOT NULL DEFAULT true,
    notes         varchar(500),
    created_by    bigint        REFERENCES users (id),
    created_at    timestamptz   NOT NULL DEFAULT now(),
    updated_at    timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_profiles_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT payroll_profiles_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_profiles_user_fk FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id),
    CONSTRAINT payroll_profiles_dates_chk CHECK (left_on IS NULL OR left_on >= joined_on)
);
CREATE UNIQUE INDEX payroll_profiles_user_uq ON payroll_profiles (company_id, user_id) WHERE user_id IS NOT NULL;
CREATE INDEX payroll_profiles_branch_fk_idx ON payroll_profiles (company_id, branch_id, name);
CREATE INDEX payroll_profiles_created_by_fk_idx ON payroll_profiles (created_by) WHERE created_by IS NOT NULL;

-- kind decides which value columns are used (CHECKs below). Scope (branch/course/program) only for the class-linked kinds.
CREATE TABLE payroll_rules (
    id              uuid PRIMARY KEY,
    company_id      uuid          NOT NULL,
    profile_id      uuid          NOT NULL,
    kind            varchar(18)   NOT NULL CHECK (kind IN ('base_salary', 'fee_share', 'per_class', 'per_hour', 'per_student',
                                                          'allowance', 'absence_deduction', 'monthly_fine', 'security_retention')),
    amount          numeric(14,2) CHECK (amount >= 0),
    percent         numeric(5,2)  CHECK (percent >= 0 AND percent <= 100),
    unit            varchar(9)    CHECK (unit IN ('per_day', 'per_class', 'pay', 'share')),
    cap             numeric(14,2) CHECK (cap > 0),
    label           varchar(80),
    branch_id       uuid,
    course_id       uuid,
    program_id      uuid,
    effective_from  date          NOT NULL,
    effective_to    date,
    reason          varchar(255),
    created_by      bigint        REFERENCES users (id),
    created_at      timestamptz   NOT NULL DEFAULT now(),
    updated_at      timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_rules_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT payroll_rules_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_rules_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_rules_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id),
    CONSTRAINT payroll_rules_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id),
    CONSTRAINT payroll_rules_period_chk CHECK (effective_to IS NULL OR effective_to >= effective_from),
    CONSTRAINT payroll_rules_scope_chk CHECK (course_id IS NULL OR program_id IS NULL),
    CONSTRAINT payroll_rules_scope_kind_chk CHECK (kind IN ('fee_share', 'per_class', 'per_hour', 'per_student')
                                                   OR (branch_id IS NULL AND course_id IS NULL AND program_id IS NULL)),
    CONSTRAINT payroll_rules_value_chk CHECK (CASE
        WHEN kind IN ('fee_share', 'security_retention') THEN percent IS NOT NULL AND amount IS NULL
        ELSE amount IS NOT NULL AND percent IS NULL END),
    CONSTRAINT payroll_rules_unit_chk CHECK (CASE
        WHEN kind = 'absence_deduction' THEN unit IN ('per_day', 'per_class')
        WHEN kind = 'security_retention' THEN unit IN ('pay', 'share')
        ELSE unit IS NULL END),
    CONSTRAINT payroll_rules_cap_chk CHECK (cap IS NULL OR kind = 'security_retention'),
    CONSTRAINT payroll_rules_no_overlap EXCLUDE USING gist (
        company_id WITH =,
        profile_id WITH =,
        kind WITH =,
        (COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        (COALESCE(course_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        (COALESCE(program_id, '00000000-0000-0000-0000-000000000000'::uuid)) WITH =,
        (COALESCE(label, '')) WITH =,
        daterange(effective_from, effective_to, '[]') WITH &&
    ) DEFERRABLE INITIALLY IMMEDIATE
);
CREATE INDEX payroll_rules_profile_fk_idx ON payroll_rules (company_id, profile_id, kind, effective_from);
CREATE INDEX payroll_rules_branch_fk_idx ON payroll_rules (company_id, branch_id) WHERE branch_id IS NOT NULL;
CREATE INDEX payroll_rules_course_fk_idx ON payroll_rules (company_id, course_id) WHERE course_id IS NOT NULL;
CREATE INDEX payroll_rules_program_fk_idx ON payroll_rules (company_id, program_id) WHERE program_id IS NOT NULL;
CREATE INDEX payroll_rules_created_by_fk_idx ON payroll_rules (created_by) WHERE created_by IS NOT NULL;

-- Split of one course run between its teachers (a teacher without a row weighs 1).
CREATE TABLE payroll_item_weights (
    id                  uuid PRIMARY KEY,
    company_id          uuid        NOT NULL,
    enrollment_item_id  uuid        NOT NULL,
    teacher_id          bigint      NOT NULL,
    weight              smallint    NOT NULL CHECK (weight BETWEEN 0 AND 100),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT payroll_item_weights_item_fk FOREIGN KEY (company_id, enrollment_item_id) REFERENCES enrollment_items (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_item_weights_teacher_fk FOREIGN KEY (company_id, teacher_id) REFERENCES users (company_id, id),
    CONSTRAINT payroll_item_weights_uq UNIQUE (enrollment_item_id, teacher_id)
);
CREATE INDEX payroll_item_weights_item_fk_idx ON payroll_item_weights (company_id, enrollment_item_id);
CREATE INDEX payroll_item_weights_teacher_fk_idx ON payroll_item_weights (company_id, teacher_id);

CREATE TABLE teacher_absences (
    id              uuid PRIMARY KEY,
    company_id      uuid          NOT NULL,
    branch_id       uuid          NOT NULL,
    profile_id      uuid          NOT NULL,
    absent_on       date          NOT NULL,
    kind            varchar(12)   NOT NULL CHECK (kind IN ('leave', 'absent', 'missed_class')),
    is_paid         boolean       NOT NULL DEFAULT false,
    classes_missed  smallint      NOT NULL DEFAULT 1 CHECK (classes_missed BETWEEN 0 AND 24),
    deduct_amount   numeric(14,2) CHECK (deduct_amount >= 0),
    reason          varchar(255),
    created_by      bigint        REFERENCES users (id),
    created_at      timestamptz   NOT NULL DEFAULT now(),
    updated_at      timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT teacher_absences_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT teacher_absences_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id) ON DELETE CASCADE,
    CONSTRAINT teacher_absences_day_uq UNIQUE (profile_id, absent_on)
);
CREATE INDEX teacher_absences_list_idx ON teacher_absences (company_id, branch_id, absent_on DESC);
CREATE INDEX teacher_absences_profile_fk_idx ON teacher_absences (company_id, profile_id, absent_on);
CREATE INDEX teacher_absences_created_by_fk_idx ON teacher_absences (created_by) WHERE created_by IS NOT NULL;

CREATE TABLE payroll_advances (
    id                uuid PRIMARY KEY,
    company_id        uuid          NOT NULL,
    branch_id         uuid          NOT NULL,
    profile_id        uuid          NOT NULL,
    kind              varchar(7)    NOT NULL CHECK (kind IN ('advance', 'loan')),
    amount            numeric(14,2) NOT NULL CHECK (amount > 0),
    instalment        numeric(14,2) NOT NULL CHECK (instalment > 0),
    given_on          date          NOT NULL,
    method            varchar(4)    NOT NULL CHECK (method IN ('cash', 'bank')),
    reason            varchar(255),
    status            varchar(6)    NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'closed', 'void')),
    journal_entry_id  bigint,
    voucher_number    varchar(40),
    created_by        bigint        REFERENCES users (id),
    voided_at         timestamptz,
    created_at        timestamptz   NOT NULL DEFAULT now(),
    updated_at        timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_advances_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT payroll_advances_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_advances_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id),
    CONSTRAINT payroll_advances_instalment_chk CHECK (instalment <= amount),
    CONSTRAINT payroll_advances_void_chk CHECK ((status = 'void') = (voided_at IS NOT NULL))
);
CREATE INDEX payroll_advances_list_idx ON payroll_advances (company_id, branch_id, given_on DESC);
CREATE INDEX payroll_advances_profile_fk_idx ON payroll_advances (company_id, profile_id) WHERE status = 'active';
CREATE INDEX payroll_advances_created_by_fk_idx ON payroll_advances (created_by) WHERE created_by IS NOT NULL;

CREATE TABLE payroll_runs (
    id                uuid PRIMARY KEY,
    company_id        uuid          NOT NULL,
    branch_id         uuid          NOT NULL,
    number            varchar(30)   NOT NULL,
    period            date          NOT NULL CHECK (extract(day FROM period) = 1),
    status            varchar(6)    NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'posted', 'paid')),
    basis             varchar(9)    NOT NULL CHECK (basis IN ('collected', 'invoiced')),
    share_from        date          NOT NULL,
    post_count        smallint      NOT NULL DEFAULT 0,
    computed_at       timestamptz,
    posted_at         timestamptz,
    posted_by         bigint        REFERENCES users (id),
    journal_entry_id  bigint,
    voucher_number    varchar(40),
    notes             varchar(500),
    created_by        bigint        REFERENCES users (id),
    created_at        timestamptz   NOT NULL DEFAULT now(),
    updated_at        timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_runs_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT payroll_runs_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_runs_period_uq UNIQUE (branch_id, period),
    CONSTRAINT payroll_runs_posted_chk CHECK ((status = 'draft') = (journal_entry_id IS NULL)),
    CONSTRAINT payroll_runs_share_from_chk CHECK (share_from <= (period + interval '1 month - 1 day')::date)
);
CREATE UNIQUE INDEX payroll_runs_number_uq ON payroll_runs (branch_id, number);
CREATE INDEX payroll_runs_list_idx ON payroll_runs (company_id, branch_id, period DESC);
CREATE INDEX payroll_runs_posted_by_fk_idx ON payroll_runs (posted_by) WHERE posted_by IS NOT NULL;
CREATE INDEX payroll_runs_created_by_fk_idx ON payroll_runs (created_by) WHERE created_by IS NOT NULL;

-- Payslip. earnings / deductions / retention / recovery are a cache of the items (same transaction); net is generated.
CREATE TABLE payroll_run_lines (
    id                uuid PRIMARY KEY,
    company_id        uuid          NOT NULL,
    run_id            uuid          NOT NULL,
    profile_id        uuid          NOT NULL,
    name              varchar(120)  NOT NULL,
    designation       varchar(80),
    earnings          numeric(14,2) NOT NULL DEFAULT 0,
    deductions        numeric(14,2) NOT NULL DEFAULT 0,
    retention         numeric(14,2) NOT NULL DEFAULT 0 CHECK (retention >= 0),
    recovery          numeric(14,2) NOT NULL DEFAULT 0 CHECK (recovery >= 0),
    net               numeric(14,2) GENERATED ALWAYS AS (earnings - deductions - retention - recovery) STORED,
    paid_on           date,
    paid_method       varchar(4)    CHECK (paid_method IN ('cash', 'bank')),
    paid_reference    varchar(60),
    paid_by           bigint        REFERENCES users (id),
    payment_entry_id  bigint,
    payment_voucher   varchar(40),
    created_at        timestamptz   NOT NULL DEFAULT now(),
    updated_at        timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_run_lines_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT payroll_run_lines_run_fk FOREIGN KEY (company_id, run_id) REFERENCES payroll_runs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_run_lines_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id),
    CONSTRAINT payroll_run_lines_uq UNIQUE (run_id, profile_id),
    CONSTRAINT payroll_run_lines_paid_chk CHECK ((paid_on IS NULL) = (paid_method IS NULL))
);
CREATE INDEX payroll_run_lines_run_fk_idx ON payroll_run_lines (company_id, run_id);
CREATE INDEX payroll_run_lines_profile_fk_idx ON payroll_run_lines (company_id, profile_id);
CREATE INDEX payroll_run_lines_paid_by_fk_idx ON payroll_run_lines (paid_by) WHERE paid_by IS NOT NULL;

CREATE TABLE payroll_run_items (
    id           uuid PRIMARY KEY,
    company_id   uuid          NOT NULL,
    line_id      uuid          NOT NULL,
    kind         varchar(11)   NOT NULL CHECK (kind IN ('base', 'share', 'per_class', 'per_hour', 'per_student', 'allowance', 'bonus',
                                                       'release', 'clawback', 'absence', 'fine', 'deduction', 'advance', 'retention')),
    label        varchar(160)  NOT NULL,
    amount       numeric(14,2) NOT NULL CHECK (amount >= 0),
    qty          numeric(10,2),
    rate         numeric(14,2),
    percent      numeric(5,2),
    basis        numeric(14,2),
    course_id    uuid,
    rule_id      uuid,
    advance_id   uuid,
    is_manual    boolean       NOT NULL DEFAULT false,
    reason       varchar(255),
    meta         jsonb,
    sort         smallint      NOT NULL DEFAULT 0,
    created_by   bigint        REFERENCES users (id),
    created_at   timestamptz   NOT NULL DEFAULT now(),
    updated_at   timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_run_items_line_fk FOREIGN KEY (company_id, line_id) REFERENCES payroll_run_lines (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_run_items_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id),
    CONSTRAINT payroll_run_items_rule_fk FOREIGN KEY (company_id, rule_id) REFERENCES payroll_rules (company_id, id) ON DELETE SET NULL (rule_id),
    CONSTRAINT payroll_run_items_advance_fk FOREIGN KEY (company_id, advance_id) REFERENCES payroll_advances (company_id, id),
    CONSTRAINT payroll_run_items_manual_chk CHECK (NOT is_manual OR btrim(coalesce(reason, '')) <> ''),
    CONSTRAINT payroll_run_items_advance_chk CHECK ((kind = 'advance') = (advance_id IS NOT NULL))
);
CREATE INDEX payroll_run_items_line_fk_idx ON payroll_run_items (company_id, line_id, sort);
CREATE INDEX payroll_run_items_course_fk_idx ON payroll_run_items (company_id, course_id) WHERE course_id IS NOT NULL;
CREATE INDEX payroll_run_items_rule_fk_idx ON payroll_run_items (company_id, rule_id) WHERE rule_id IS NOT NULL;
CREATE INDEX payroll_run_items_advance_fk_idx ON payroll_run_items (company_id, advance_id) WHERE advance_id IS NOT NULL;
CREATE INDEX payroll_run_items_created_by_fk_idx ON payroll_run_items (created_by) WHERE created_by IS NOT NULL;

-- Fee money a share was computed from. allocation_id / invoice_line_id are not FKs on purpose: an invoice void deletes its
-- allocations, and the counted row must survive to be clawed back. amount = signed delta (negative = clawback).
CREATE TABLE payroll_share_basis (
    id               uuid PRIMARY KEY,
    company_id       uuid          NOT NULL,
    branch_id        uuid          NOT NULL,
    run_id           uuid          NOT NULL,
    line_id          uuid          NOT NULL,
    profile_id       uuid          NOT NULL,
    source           varchar(10)   NOT NULL CHECK (source IN ('allocation', 'invoice')),
    source_key       varchar(120)  NOT NULL,
    allocation_id    uuid,
    invoice_line_id  uuid          NOT NULL,
    invoice_id       uuid          NOT NULL,
    payment_id       uuid,
    student_id       uuid          NOT NULL,
    course_id        uuid,
    program_id       uuid,
    basis_on         date          NOT NULL,
    fee_amount       numeric(14,2) NOT NULL,
    weight_share     numeric(7,4)  NOT NULL CHECK (weight_share > 0 AND weight_share <= 1),
    percent          numeric(5,2)  NOT NULL,
    share_amount     numeric(14,2) NOT NULL,
    rule_id          uuid,
    counted          boolean       NOT NULL DEFAULT false,
    created_at       timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_share_basis_run_fk FOREIGN KEY (company_id, run_id) REFERENCES payroll_runs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_share_basis_line_fk FOREIGN KEY (company_id, line_id) REFERENCES payroll_run_lines (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_share_basis_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id),
    CONSTRAINT payroll_share_basis_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_share_basis_rule_fk FOREIGN KEY (company_id, rule_id) REFERENCES payroll_rules (company_id, id) ON DELETE SET NULL (rule_id)
);
CREATE INDEX payroll_share_basis_run_fk_idx ON payroll_share_basis (company_id, run_id);
CREATE INDEX payroll_share_basis_line_fk_idx ON payroll_share_basis (company_id, line_id);
CREATE INDEX payroll_share_basis_profile_fk_idx ON payroll_share_basis (company_id, profile_id);
-- "what was already paid for this piece of fee money" (only rows of posted runs)
CREATE INDEX payroll_share_basis_counted_idx ON payroll_share_basis (company_id, branch_id, source_key) INCLUDE (fee_amount, share_amount) WHERE counted;
CREATE INDEX payroll_share_basis_rule_fk_idx ON payroll_share_basis (company_id, rule_id) WHERE rule_id IS NOT NULL;

CREATE TABLE payroll_security_entries (
    id                uuid PRIMARY KEY,
    company_id        uuid          NOT NULL,
    branch_id         uuid          NOT NULL,
    profile_id        uuid          NOT NULL,
    kind              varchar(7)    NOT NULL CHECK (kind IN ('retain', 'release', 'refund')),
    amount            numeric(14,2) NOT NULL CHECK (amount > 0),
    entry_on          date          NOT NULL,
    run_id            uuid,
    line_id           uuid,
    method            varchar(4)    CHECK (method IN ('cash', 'bank')),
    note              varchar(255),
    journal_entry_id  bigint,
    voucher_number    varchar(40),
    created_by        bigint        REFERENCES users (id),
    created_at        timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_security_entries_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_security_entries_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id),
    CONSTRAINT payroll_security_entries_run_fk FOREIGN KEY (company_id, run_id) REFERENCES payroll_runs (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_security_entries_line_fk FOREIGN KEY (company_id, line_id) REFERENCES payroll_run_lines (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_security_entries_source_chk CHECK (CASE WHEN kind = 'refund' THEN run_id IS NULL AND method IS NOT NULL ELSE run_id IS NOT NULL END)
);
CREATE INDEX payroll_security_entries_profile_fk_idx ON payroll_security_entries (company_id, profile_id, entry_on);
CREATE INDEX payroll_security_entries_branch_fk_idx ON payroll_security_entries (company_id, branch_id, entry_on DESC);
CREATE INDEX payroll_security_entries_run_fk_idx ON payroll_security_entries (company_id, run_id) WHERE run_id IS NOT NULL;
CREATE INDEX payroll_security_entries_line_fk_idx ON payroll_security_entries (company_id, line_id) WHERE line_id IS NOT NULL;
CREATE INDEX payroll_security_entries_created_by_fk_idx ON payroll_security_entries (created_by) WHERE created_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS payroll_security_entries;
DROP TABLE IF EXISTS payroll_share_basis;
DROP TABLE IF EXISTS payroll_run_items;
DROP TABLE IF EXISTS payroll_run_lines;
DROP TABLE IF EXISTS payroll_runs;
DROP TABLE IF EXISTS payroll_advances;
DROP TABLE IF EXISTS teacher_absences;
DROP TABLE IF EXISTS payroll_item_weights;
DROP TABLE IF EXISTS payroll_rules;
DROP TABLE IF EXISTS payroll_profiles;
SQL);
    }
};
