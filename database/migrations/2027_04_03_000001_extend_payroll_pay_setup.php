<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | One "Pay setup" screen per person (docs/guides/payroll.md):
 |  payroll_runs.basis 'completed'  third way to choose the month of a fee share: the later of "fee received" and "course ends"
 |  payroll_rules kind 'work_hours' contracted hours a day (amount) + clock times, effective dated like every pay rule; information, no money
 |  payroll_item_types              names of earnings and deductions chosen by the institute (deactivated, never deleted)
 |  payroll_extras                  one-off earning / deduction of one person for ONE month (incentive for a student, penalty ...)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_basis_check;
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_basis_check CHECK (basis IN ('collected', 'invoiced', 'completed'));

ALTER TABLE payroll_rules ADD COLUMN time_from time, ADD COLUMN time_to time;
ALTER TABLE payroll_rules DROP CONSTRAINT payroll_rules_kind_check;
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_kind_check CHECK (kind IN ('base_salary', 'fee_share', 'per_class', 'per_hour',
    'per_student', 'allowance', 'absence_deduction', 'monthly_fine', 'security_retention', 'work_hours'));
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_hours_chk CHECK (CASE
    WHEN kind = 'work_hours' THEN amount > 0 AND amount <= 24 AND (time_from IS NULL) = (time_to IS NULL)
    ELSE time_from IS NULL AND time_to IS NULL END);

CREATE TABLE payroll_item_types (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    direction   varchar(9)   NOT NULL CHECK (direction IN ('earning', 'deduction')),
    name        varchar(80)  NOT NULL CHECK (btrim(name) <> ''),
    name_ur     varchar(80),
    is_active   boolean      NOT NULL DEFAULT true,
    created_by  bigint       REFERENCES users (id),
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT payroll_item_types_company_id_id_uq UNIQUE (company_id, id)
);
CREATE UNIQUE INDEX payroll_item_types_name_uq ON payroll_item_types (company_id, direction, lower(name));
CREATE INDEX payroll_item_types_created_by_fk_idx ON payroll_item_types (created_by) WHERE created_by IS NOT NULL;

-- label = the name at the time (renaming a type never rewrites a payslip)
CREATE TABLE payroll_extras (
    id          uuid PRIMARY KEY,
    company_id  uuid          NOT NULL,
    branch_id   uuid          NOT NULL,
    profile_id  uuid          NOT NULL,
    period      date          NOT NULL CHECK (extract(day FROM period) = 1),
    direction   varchar(9)    NOT NULL CHECK (direction IN ('earning', 'deduction')),
    label       varchar(80)   NOT NULL CHECK (btrim(label) <> ''),
    amount      numeric(14,2) NOT NULL CHECK (amount > 0),
    student_id  uuid,
    reason      varchar(255),
    created_by  bigint        REFERENCES users (id),
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_extras_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_extras_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_extras_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id)
);
CREATE INDEX payroll_extras_profile_fk_idx ON payroll_extras (company_id, profile_id, period);
CREATE INDEX payroll_extras_branch_fk_idx ON payroll_extras (company_id, branch_id, period);
CREATE INDEX payroll_extras_student_fk_idx ON payroll_extras (company_id, student_id) WHERE student_id IS NOT NULL;
CREATE INDEX payroll_extras_created_by_fk_idx ON payroll_extras (created_by) WHERE created_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS payroll_extras;
DROP TABLE IF EXISTS payroll_item_types;
DELETE FROM payroll_rules WHERE kind = 'work_hours';
ALTER TABLE payroll_rules DROP CONSTRAINT IF EXISTS payroll_rules_hours_chk;
ALTER TABLE payroll_rules DROP CONSTRAINT payroll_rules_kind_check;
ALTER TABLE payroll_rules ADD CONSTRAINT payroll_rules_kind_check CHECK (kind IN ('base_salary', 'fee_share', 'per_class', 'per_hour',
    'per_student', 'allowance', 'absence_deduction', 'monthly_fine', 'security_retention'));
ALTER TABLE payroll_rules DROP COLUMN IF EXISTS time_from, DROP COLUMN IF EXISTS time_to;
UPDATE payroll_runs SET basis = 'collected' WHERE basis = 'completed';
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_basis_check;
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_basis_check CHECK (basis IN ('collected', 'invoiced'));
SQL);
    }
};
