<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Promise-to-pay notes of the Today desk. A promise belongs to a student and optionally to one invoice (NULL = every invoice of the
// student). While `promised_date` is in the future the invoice is hidden from the desk (it is not forgotten: the Upcoming agenda and
// the Defaulters list still show it); after the date it comes back flagged "promise broken" unless it was paid.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE TABLE fee_promises (
    id             uuid PRIMARY KEY,
    company_id     uuid         NOT NULL,
    branch_id      uuid         NOT NULL,
    student_id     uuid         NOT NULL,
    invoice_id     uuid,
    promised_date  date         NOT NULL,
    note           varchar(255),
    status         varchar(9)   NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'cancelled')),
    created_by     bigint       REFERENCES users (id),
    cancelled_by   bigint       REFERENCES users (id),
    cancelled_at   timestamptz,
    created_at     timestamptz  NOT NULL DEFAULT now(),
    updated_at     timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT fee_promises_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT fee_promises_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT fee_promises_invoice_fk FOREIGN KEY (company_id, invoice_id) REFERENCES invoices (company_id, id),
    CONSTRAINT fee_promises_cancel_chk CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))
);
-- the desk joins "open promises of a student" (and of an invoice) on every list load
CREATE INDEX fee_promises_student_idx ON fee_promises (company_id, student_id, promised_date) WHERE status = 'open';
CREATE INDEX fee_promises_invoice_idx ON fee_promises (company_id, invoice_id) WHERE status = 'open' AND invoice_id IS NOT NULL;
CREATE INDEX fee_promises_branch_fk_idx ON fee_promises (company_id, branch_id, promised_date);
CREATE INDEX fee_promises_created_by_fk_idx ON fee_promises (created_by) WHERE created_by IS NOT NULL;
CREATE INDEX fee_promises_cancelled_by_fk_idx ON fee_promises (cancelled_by) WHERE cancelled_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared('DROP TABLE IF EXISTS fee_promises');
    }
};
