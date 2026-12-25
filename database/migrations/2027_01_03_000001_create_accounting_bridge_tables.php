<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | Accounting module (IMS side of alimarchal/laravel-chart-of-accounts). The package's own tables (accounting_*) are created by the
 | package migrations (auto-loaded, 2026_05_29_*). This migration only adds the IMS <-> ledger links:
 |  - FKs of the mapping columns companies.accounting_company_id / branches.accounting_branch_id (columns + unique indexes exist in core)
 |  - acc_student_parties: student -> accounting party (one customer party per student per institute)
 |  - acc_postings: every ledger document/entry the bridge created for an IMS source (invoice, payment, refund), with the idempotency key
 |    that makes the queued listeners safe to retry (UNIQUE idempotency_key)
 |  - payments.bank_account_id -> accounting_bank_accounts FK (announced by the billing schema)
 | Everything is guarded (IF NOT EXISTS / constraint lookups) so the migration is re-runnable and survives partial states.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'companies_accounting_company_fk') THEN
        ALTER TABLE companies ADD CONSTRAINT companies_accounting_company_fk
            FOREIGN KEY (accounting_company_id) REFERENCES accounting_companies (id) ON DELETE RESTRICT;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'branches_accounting_branch_fk') THEN
        ALTER TABLE branches ADD CONSTRAINT branches_accounting_branch_fk
            FOREIGN KEY (accounting_branch_id) REFERENCES accounting_branches (id) ON DELETE RESTRICT;
    END IF;
    IF to_regclass('public.payments') IS NOT NULL AND to_regclass('public.accounting_bank_accounts') IS NOT NULL
       AND NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'payments_bank_account_fk') THEN
        ALTER TABLE payments ADD CONSTRAINT payments_bank_account_fk
            FOREIGN KEY (bank_account_id) REFERENCES accounting_bank_accounts (id) ON DELETE RESTRICT;
    END IF;
END $$;

-- One customer party per student (per institute). PK = (company_id, student_id); the party id is unique as well.
CREATE TABLE IF NOT EXISTS acc_student_parties (
    company_id           uuid        NOT NULL,
    student_id           uuid        NOT NULL,
    accounting_party_id  bigint      NOT NULL REFERENCES accounting_parties (id) ON DELETE RESTRICT,
    created_at           timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT acc_student_parties_pk PRIMARY KEY (company_id, student_id),
    CONSTRAINT acc_student_parties_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE RESTRICT,
    CONSTRAINT acc_student_parties_party_uq UNIQUE (accounting_party_id)
);

-- What the bridge booked for an IMS source document. source_type + source_id identify the IMS row; role says which ledger
-- object it is (the invoice document, its concession credit note, a reprice adjustment, the receipt, a refund ...).
-- Exactly one ledger object per row (document, payment or journal entry).
CREATE TABLE IF NOT EXISTS acc_postings (
    id                       uuid PRIMARY KEY,
    company_id               uuid          NOT NULL,
    branch_id                uuid          NOT NULL,
    source_type              varchar(10)   NOT NULL CHECK (source_type IN ('invoice', 'payment', 'refund')),
    source_id                uuid          NOT NULL,
    role                     varchar(12)   NOT NULL CHECK (role IN ('invoice', 'adjust_up', 'credit', 'receipt', 'refund_doc', 'refund_cash')),
    idempotency_key          varchar(120)  NOT NULL,
    accounting_document_id   bigint        REFERENCES accounting_party_documents (id) ON DELETE RESTRICT,
    accounting_payment_id    bigint        REFERENCES accounting_party_payments (id) ON DELETE RESTRICT,
    journal_entry_id         bigint        REFERENCES accounting_journal_entries (id) ON DELETE RESTRICT,
    status                   varchar(6)    NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'void')),
    created_at               timestamptz   NOT NULL DEFAULT now(),
    updated_at               timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT acc_postings_idempotency_uq UNIQUE (idempotency_key),
    CONSTRAINT acc_postings_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT acc_postings_one_target_chk CHECK (num_nonnulls(accounting_document_id, accounting_payment_id, journal_entry_id) = 1)
);
CREATE INDEX IF NOT EXISTS acc_postings_source_idx ON acc_postings (company_id, source_type, source_id);
CREATE INDEX IF NOT EXISTS acc_postings_branch_fk_idx ON acc_postings (company_id, branch_id);
CREATE INDEX IF NOT EXISTS acc_postings_document_fk_idx ON acc_postings (accounting_document_id) WHERE accounting_document_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS acc_postings_payment_fk_idx ON acc_postings (accounting_payment_id) WHERE accounting_payment_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS acc_postings_entry_fk_idx ON acc_postings (journal_entry_id) WHERE journal_entry_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS acc_postings;
DROP TABLE IF EXISTS acc_student_parties;
ALTER TABLE IF EXISTS payments DROP CONSTRAINT IF EXISTS payments_bank_account_fk;
ALTER TABLE IF EXISTS branches DROP CONSTRAINT IF EXISTS branches_accounting_branch_fk;
ALTER TABLE IF EXISTS companies DROP CONSTRAINT IF EXISTS companies_accounting_company_fk;
SQL);
    }
};
