<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | Pay period, payslips made by hand, one payslip approved alone, absence from-to (docs/guides/payroll.md).
 |
 |  payroll_runs.starts_on / ends_on    the days a payroll pays (calendar month until now); every part of the calculation uses them.
 |                                      `period` stays the month it is listed under. Payrolls of a branch never overlap.
 |  payroll_runs.only_profile_id        one person's payslip taken out of the branch payroll of the same days and approved first
 |  payroll_run_lines.by_hand           recalculating keeps the items; auto_net = the calculated net now, hand_auto_net = when it was set by hand
 |  payroll_run_items.auto_amount       calculated amount beside a line changed by hand (null = not calculated: added by hand)
 |  payroll_leaves                      absence from-to: unpaid / half / paid / custom amount; one per day and person
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE payroll_runs ADD COLUMN starts_on date, ADD COLUMN ends_on date, ADD COLUMN only_profile_id uuid;
UPDATE payroll_runs SET starts_on = period, ends_on = (period + interval '1 month - 1 day')::date;
ALTER TABLE payroll_runs ALTER COLUMN starts_on SET NOT NULL, ALTER COLUMN ends_on SET NOT NULL;
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_period_uq;
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_share_from_chk;
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_days_chk CHECK (starts_on <= ends_on AND share_from <= starts_on);
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_only_fk FOREIGN KEY (company_id, only_profile_id) REFERENCES payroll_profiles (company_id, id);
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_no_overlap EXCLUDE USING gist (branch_id WITH =, daterange(starts_on, ends_on, '[]') WITH &&) WHERE (only_profile_id IS NULL);
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_only_no_overlap EXCLUDE USING gist (branch_id WITH =, only_profile_id WITH =, daterange(starts_on, ends_on, '[]') WITH &&) WHERE (only_profile_id IS NOT NULL);
CREATE INDEX payroll_runs_only_fk_idx ON payroll_runs (company_id, only_profile_id) WHERE only_profile_id IS NOT NULL;
CREATE INDEX payroll_runs_days_idx ON payroll_runs (company_id, branch_id, starts_on DESC);

ALTER TABLE payroll_run_lines ADD COLUMN by_hand boolean NOT NULL DEFAULT false, ADD COLUMN hand_reason varchar(255), ADD COLUMN hand_by bigint REFERENCES users (id),
    ADD COLUMN auto_net numeric(14,2), ADD COLUMN hand_auto_net numeric(14,2),
    ADD CONSTRAINT payroll_run_lines_hand_chk CHECK (NOT by_hand OR btrim(coalesce(hand_reason, '')) <> '');
CREATE INDEX payroll_run_lines_hand_by_fk_idx ON payroll_run_lines (hand_by) WHERE hand_by IS NOT NULL;
ALTER TABLE payroll_run_items ADD COLUMN auto_amount numeric(14,2);

CREATE TABLE payroll_leaves (
    id          uuid PRIMARY KEY,
    company_id  uuid          NOT NULL,
    branch_id   uuid          NOT NULL,
    profile_id  uuid          NOT NULL,
    starts_on   date          NOT NULL,
    ends_on     date          NOT NULL,
    pay         varchar(6)    NOT NULL CHECK (pay IN ('unpaid', 'half', 'paid', 'custom')),
    amount      numeric(14,2) CHECK (amount > 0),
    cut_share   boolean       NOT NULL DEFAULT false,
    reason      varchar(255),
    created_by  bigint        REFERENCES users (id),
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payroll_leaves_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payroll_leaves_profile_fk FOREIGN KEY (company_id, profile_id) REFERENCES payroll_profiles (company_id, id) ON DELETE CASCADE,
    CONSTRAINT payroll_leaves_days_chk CHECK (starts_on <= ends_on),
    CONSTRAINT payroll_leaves_amount_chk CHECK ((pay = 'custom') = (amount IS NOT NULL)),
    CONSTRAINT payroll_leaves_share_chk CHECK (NOT cut_share OR pay IN ('unpaid', 'half')),
    CONSTRAINT payroll_leaves_no_overlap EXCLUDE USING gist (profile_id WITH =, daterange(starts_on, ends_on, '[]') WITH &&)
);
CREATE INDEX payroll_leaves_list_idx ON payroll_leaves (company_id, branch_id, starts_on DESC);
CREATE INDEX payroll_leaves_profile_fk_idx ON payroll_leaves (company_id, profile_id, starts_on);
CREATE INDEX payroll_leaves_created_by_fk_idx ON payroll_leaves (created_by) WHERE created_by IS NOT NULL;
SQL);
    }

    /** Fails (and changes nothing) when payrolls exist that the old rule "one payroll per branch and month" does not allow. */
    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS payroll_leaves;
ALTER TABLE payroll_run_items DROP COLUMN auto_amount;
ALTER TABLE payroll_run_lines DROP COLUMN by_hand, DROP COLUMN hand_reason, DROP COLUMN hand_by, DROP COLUMN auto_net, DROP COLUMN hand_auto_net;
ALTER TABLE payroll_runs DROP CONSTRAINT payroll_runs_no_overlap, DROP CONSTRAINT payroll_runs_only_no_overlap, DROP CONSTRAINT payroll_runs_days_chk;
ALTER TABLE payroll_runs DROP COLUMN starts_on, DROP COLUMN ends_on, DROP COLUMN only_profile_id;
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_period_uq UNIQUE (branch_id, period);
ALTER TABLE payroll_runs ADD CONSTRAINT payroll_runs_share_from_chk CHECK (share_from <= (period + interval '1 month - 1 day')::date) NOT VALID;
SQL);
    }
};
