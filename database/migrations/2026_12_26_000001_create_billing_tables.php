<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Invoices (one per fee event of the schedule), lines, payments (receipts), allocations, refunds.
// Money invariants live in the database (cheap row triggers on small per-invoice / per-payment sets):
//  * invoice header totals are caches recomputed from the lines by trigger, in the same transaction;
//  * invoices.paid_amount is recomputed from allocations of POSTED payments; status issued/partial/paid follows it;
//  * a payment can never allocate + refund more than its amount (payment row locked FOR UPDATE inside the trigger);
//  * lines of a paid (or void) invoice cannot change; payments/refunds are never edited or deleted, only voided.
// Errors are raised with a stable reason prefix ("invoice_locked: ...") that the app maps to RuleViolation.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- number is assigned when the invoice is ISSUED (gapless legal numbering in issue order); scheduled invoices have none.
-- total and balance are generated: they can never drift from their parts.
CREATE TABLE invoices (
    id              uuid PRIMARY KEY,
    company_id      uuid          NOT NULL,
    branch_id       uuid          NOT NULL,
    number          varchar(30),
    student_id      uuid          NOT NULL,
    enrollment_id   uuid,
    issue_date      date          NOT NULL,
    due_date        date          NOT NULL,
    status          varchar(9)    NOT NULL DEFAULT 'scheduled'
                    CHECK (status IN ('scheduled', 'issued', 'partial', 'paid', 'void')),
    subtotal        numeric(14,2) NOT NULL DEFAULT 0 CHECK (subtotal >= 0),
    discount_total  numeric(14,2) NOT NULL DEFAULT 0 CHECK (discount_total >= 0),
    fine_total      numeric(14,2) NOT NULL DEFAULT 0 CHECK (fine_total >= 0),
    total           numeric(14,2) GENERATED ALWAYS AS (subtotal - discount_total + fine_total) STORED,
    paid_amount     numeric(14,2) NOT NULL DEFAULT 0 CHECK (paid_amount >= 0),
    balance         numeric(14,2) GENERATED ALWAYS AS (subtotal - discount_total + fine_total - paid_amount) STORED,
    voided_at       timestamptz,
    voided_by       bigint        REFERENCES users (id),
    void_reason     varchar(255),
    created_by      bigint        REFERENCES users (id),
    created_at      timestamptz   NOT NULL DEFAULT now(),
    updated_at      timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT invoices_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT invoices_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT invoices_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    -- the enrolment must belong to the same student
    CONSTRAINT invoices_enrollment_fk FOREIGN KEY (company_id, enrollment_id, student_id) REFERENCES enrollments (company_id, id, student_id),
    CONSTRAINT invoices_dates_chk CHECK (due_date >= issue_date),
    CONSTRAINT invoices_discount_chk CHECK (discount_total <= subtotal + fine_total),
    CONSTRAINT invoices_overpaid_chk CHECK (status = 'void' OR paid_amount <= subtotal - discount_total + fine_total),
    CONSTRAINT invoices_void_chk CHECK ((status = 'void') = (voided_at IS NOT NULL AND void_reason IS NOT NULL)),
    CONSTRAINT invoices_void_unpaid_chk CHECK (status <> 'void' OR paid_amount = 0),
    CONSTRAINT invoices_number_chk CHECK (status IN ('scheduled', 'void') OR number IS NOT NULL)
);
CREATE UNIQUE INDEX invoices_number_uq ON invoices (branch_id, number) WHERE number IS NOT NULL;
-- invoice list: branch + status filter + due date sort (also the branch FK index)
CREATE INDEX invoices_list_idx ON invoices (company_id, branch_id, status, due_date);
-- student statement / schedule view
CREATE INDEX invoices_student_fk_idx ON invoices (company_id, student_id, due_date);
CREATE INDEX invoices_enrollment_fk_idx ON invoices (company_id, enrollment_id, due_date) WHERE enrollment_id IS NOT NULL;
-- receivables ageing and overdue counters: only unsettled issued invoices, index-only with INCLUDE
CREATE INDEX invoices_outstanding_idx ON invoices (company_id, due_date) INCLUDE (branch_id, balance) WHERE status IN ('issued', 'partial');
-- the daily "issue scheduled invoices" job
CREATE INDEX invoices_to_issue_idx ON invoices (company_id, issue_date) WHERE status = 'scheduled';
-- dashboard "fee due vs collected this month" by issue month
CREATE INDEX invoices_issue_month_idx ON invoices (company_id, branch_id, issue_date) INCLUDE (total, paid_amount) WHERE status <> 'void';
CREATE INDEX invoices_voided_by_fk_idx ON invoices (voided_by) WHERE voided_by IS NOT NULL;
CREATE INDEX invoices_created_by_fk_idx ON invoices (created_by) WHERE created_by IS NOT NULL;

-- unit_amount is a SNAPSHOT of the rate charged (fee_rate_id says which rate it came from); amount is generated.
-- enrollment_discount_id names the discount that produced discount_amount (accounting posts it as a concession).
CREATE TABLE invoice_lines (
    id                      uuid PRIMARY KEY,
    company_id              uuid          NOT NULL,
    invoice_id              uuid          NOT NULL,
    fee_type_id             uuid          NOT NULL,
    enrollment_item_id      uuid,
    enrollment_discount_id  uuid,
    fee_rate_id             uuid,
    description             varchar(160)  NOT NULL CHECK (btrim(description) <> ''),
    qty                     smallint      NOT NULL DEFAULT 1 CHECK (qty > 0),
    unit_amount             numeric(14,2) NOT NULL CHECK (unit_amount >= 0),
    discount_amount         numeric(14,2) NOT NULL DEFAULT 0 CHECK (discount_amount >= 0),
    amount                  numeric(14,2) GENERATED ALWAYS AS (qty * unit_amount - discount_amount) STORED,
    sort                    smallint      NOT NULL DEFAULT 0,
    created_at              timestamptz   NOT NULL DEFAULT now(),
    updated_at              timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT invoice_lines_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT invoice_lines_invoice_fk FOREIGN KEY (company_id, invoice_id) REFERENCES invoices (company_id, id) ON DELETE CASCADE,
    CONSTRAINT invoice_lines_fee_type_fk FOREIGN KEY (company_id, fee_type_id) REFERENCES fee_types (company_id, id),
    CONSTRAINT invoice_lines_item_fk FOREIGN KEY (company_id, enrollment_item_id) REFERENCES enrollment_items (company_id, id),
    CONSTRAINT invoice_lines_discount_fk FOREIGN KEY (company_id, enrollment_discount_id) REFERENCES enrollment_discounts (company_id, id),
    CONSTRAINT invoice_lines_rate_fk FOREIGN KEY (company_id, fee_rate_id) REFERENCES fee_rates (company_id, id),
    CONSTRAINT invoice_lines_discount_chk CHECK (discount_amount <= qty * unit_amount)
);
CREATE INDEX invoice_lines_invoice_fk_idx ON invoice_lines (company_id, invoice_id);
CREATE INDEX invoice_lines_fee_type_fk_idx ON invoice_lines (company_id, fee_type_id);
CREATE INDEX invoice_lines_item_fk_idx ON invoice_lines (company_id, enrollment_item_id) WHERE enrollment_item_id IS NOT NULL;
CREATE INDEX invoice_lines_discount_fk_idx ON invoice_lines (company_id, enrollment_discount_id) WHERE enrollment_discount_id IS NOT NULL;
-- fee revision wizard: "every line priced from rate R"
CREATE INDEX invoice_lines_rate_fk_idx ON invoice_lines (company_id, fee_rate_id) WHERE fee_rate_id IS NOT NULL;

-- A payment (= receipt) belongs to a student; it is spread over invoices by payment_allocations. The unallocated
-- remainder (amount - allocations - refunds) is the student's advance/credit. bank_account_id refers to the accounting
-- module's bank account (bigint id of the accounting tables; FK added by the accounting migration if present).
CREATE TABLE payments (
    id               uuid PRIMARY KEY,
    company_id       uuid          NOT NULL,
    branch_id        uuid          NOT NULL,
    number           varchar(30)   NOT NULL,
    student_id       uuid          NOT NULL,
    received_on      date          NOT NULL,
    method           varchar(9)    NOT NULL CHECK (method IN ('cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card')),
    amount           numeric(14,2) NOT NULL CHECK (amount > 0),
    reference        varchar(60),
    bank_account_id  bigint,
    received_by      bigint        NOT NULL REFERENCES users (id),
    status           varchar(6)    NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'void')),
    voided_at        timestamptz,
    voided_by        bigint        REFERENCES users (id),
    void_reason      varchar(255),
    created_at       timestamptz   NOT NULL DEFAULT now(),
    updated_at       timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payments_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT payments_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payments_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT payments_void_chk CHECK ((status = 'void') = (voided_at IS NOT NULL AND void_reason IS NOT NULL))
);
CREATE UNIQUE INDEX payments_number_uq ON payments (branch_id, number);
-- receipts list / cash-up, keyset (received_on, id); also the branch FK index
CREATE INDEX payments_list_idx ON payments (company_id, branch_id, received_on DESC, id DESC);
-- dashboard "today's collection by method" index-only
CREATE INDEX payments_collection_idx ON payments (company_id, received_on, branch_id, method) INCLUDE (amount) WHERE status = 'posted';
CREATE INDEX payments_student_fk_idx ON payments (company_id, student_id, received_on DESC);
CREATE INDEX payments_received_by_fk_idx ON payments (received_by, received_on);
CREATE INDEX payments_voided_by_fk_idx ON payments (voided_by) WHERE voided_by IS NOT NULL;
CREATE INDEX payments_bank_account_idx ON payments (bank_account_id) WHERE bank_account_id IS NOT NULL;

CREATE TABLE payment_allocations (
    id          uuid PRIMARY KEY,
    company_id  uuid          NOT NULL,
    payment_id  uuid          NOT NULL,
    invoice_id  uuid          NOT NULL,
    amount      numeric(14,2) NOT NULL CHECK (amount > 0),
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT payment_allocations_payment_fk FOREIGN KEY (company_id, payment_id) REFERENCES payments (company_id, id),
    CONSTRAINT payment_allocations_invoice_fk FOREIGN KEY (company_id, invoice_id) REFERENCES invoices (company_id, id),
    CONSTRAINT payment_allocations_uq UNIQUE (payment_id, invoice_id)
);
CREATE INDEX payment_allocations_payment_fk_idx ON payment_allocations (company_id, payment_id);
CREATE INDEX payment_allocations_invoice_fk_idx ON payment_allocations (company_id, invoice_id) INCLUDE (payment_id, amount);

-- Refund of (part of) a payment's unallocated credit. Never deleted; void instead.
CREATE TABLE refunds (
    id           uuid PRIMARY KEY,
    company_id   uuid          NOT NULL,
    branch_id    uuid          NOT NULL,
    number       varchar(30)   NOT NULL,
    payment_id   uuid          NOT NULL,
    method       varchar(9)    NOT NULL CHECK (method IN ('cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card')),
    amount       numeric(14,2) NOT NULL CHECK (amount > 0),
    refunded_on  date          NOT NULL,
    reason       varchar(255)  NOT NULL CHECK (btrim(reason) <> ''),
    status       varchar(6)    NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'void')),
    created_by   bigint        NOT NULL REFERENCES users (id),
    approved_by  bigint        REFERENCES users (id),
    voided_at    timestamptz,
    voided_by    bigint        REFERENCES users (id),
    created_at   timestamptz   NOT NULL DEFAULT now(),
    updated_at   timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT refunds_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT refunds_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT refunds_payment_fk FOREIGN KEY (company_id, payment_id) REFERENCES payments (company_id, id),
    CONSTRAINT refunds_void_chk CHECK ((status = 'void') = (voided_at IS NOT NULL))
);
CREATE UNIQUE INDEX refunds_number_uq ON refunds (branch_id, number);
CREATE INDEX refunds_list_idx ON refunds (company_id, branch_id, refunded_on DESC);
CREATE INDEX refunds_payment_fk_idx ON refunds (company_id, payment_id);
CREATE INDEX refunds_created_by_fk_idx ON refunds (created_by);
CREATE INDEX refunds_approved_by_fk_idx ON refunds (approved_by) WHERE approved_by IS NOT NULL;
CREATE INDEX refunds_voided_by_fk_idx ON refunds (voided_by) WHERE voided_by IS NOT NULL;

-- ---------------------------------------------------------------- invariants

-- Invoice header: identity fields immutable, void is final, issued/partial/paid derived from paid_amount vs total.
CREATE OR REPLACE FUNCTION ims_invoices_before_write() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF OLD.status = 'void' THEN
            RAISE EXCEPTION 'invoice_void: invoice % is void and cannot change', OLD.id USING ERRCODE = 'P0001';
        END IF;
        IF NEW.student_id <> OLD.student_id OR NEW.branch_id <> OLD.branch_id
           OR (OLD.number IS NOT NULL AND NEW.number IS DISTINCT FROM OLD.number) THEN
            RAISE EXCEPTION 'invoice_immutable: student, branch and number of an invoice cannot change' USING ERRCODE = 'P0001';
        END IF;
        IF OLD.status <> 'scheduled' AND NEW.status = 'scheduled' THEN
            RAISE EXCEPTION 'invoice_immutable: an issued invoice cannot go back to scheduled' USING ERRCODE = 'P0001';
        END IF;
    END IF;
    IF NEW.status IN ('issued', 'partial', 'paid') THEN
        NEW.status := CASE
            WHEN NEW.paid_amount >= NEW.subtotal - NEW.discount_total + NEW.fine_total THEN 'paid'
            WHEN NEW.paid_amount > 0 THEN 'partial'
            ELSE 'issued' END;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER invoices_before_write_trg BEFORE INSERT OR UPDATE ON invoices FOR EACH ROW EXECUTE FUNCTION ims_invoices_before_write();

-- Only a scheduled invoice with nothing paid may be deleted (schedule rebuild); everything else is voided.
CREATE OR REPLACE FUNCTION ims_invoices_before_delete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.status <> 'scheduled' OR OLD.paid_amount > 0 THEN
        RAISE EXCEPTION 'invoice_delete_forbidden: void invoice % instead of deleting it', OLD.id USING ERRCODE = 'P0001';
    END IF;
    RETURN OLD;
END $$;
CREATE TRIGGER invoices_before_delete_trg BEFORE DELETE ON invoices FOR EACH ROW EXECUTE FUNCTION ims_invoices_before_delete();

-- Lines are frozen once money settled the invoice (paid with a payment) or it is void.
CREATE OR REPLACE FUNCTION ims_invoice_lines_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    v_locked boolean;
BEGIN
    IF TG_OP = 'UPDATE' AND NEW.invoice_id <> OLD.invoice_id THEN
        RAISE EXCEPTION 'invoice_locked: a line cannot move to another invoice' USING ERRCODE = 'P0001';
    END IF;
    SELECT status = 'void' OR (status = 'paid' AND paid_amount > 0) INTO v_locked
      FROM invoices WHERE id = CASE WHEN TG_OP = 'DELETE' THEN OLD.invoice_id ELSE NEW.invoice_id END;
    IF v_locked THEN
        RAISE EXCEPTION 'invoice_locked: lines of a paid or void invoice cannot change' USING ERRCODE = 'P0001';
    END IF;
    RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
END $$;
CREATE TRIGGER invoice_lines_guard_trg BEFORE INSERT OR UPDATE OR DELETE ON invoice_lines FOR EACH ROW EXECUTE FUNCTION ims_invoice_lines_guard();

CREATE OR REPLACE FUNCTION ims_invoice_refresh_totals(p_invoice uuid) RETURNS void LANGUAGE sql AS $$
    UPDATE invoices i
       SET subtotal = s.sub, discount_total = s.disc, fine_total = s.fine, updated_at = now()
      FROM (SELECT COALESCE(sum(l.qty * l.unit_amount) FILTER (WHERE t.kind <> 'fine'), 0) AS sub,
                   COALESCE(sum(l.discount_amount), 0) AS disc,
                   COALESCE(sum(l.qty * l.unit_amount) FILTER (WHERE t.kind = 'fine'), 0) AS fine
              FROM invoice_lines l JOIN fee_types t ON t.id = l.fee_type_id
             WHERE l.invoice_id = p_invoice) s
     WHERE i.id = p_invoice AND (i.subtotal, i.discount_total, i.fine_total) IS DISTINCT FROM (s.sub, s.disc, s.fine);
$$;

CREATE OR REPLACE FUNCTION ims_invoice_lines_totals() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_invoice_refresh_totals(CASE WHEN TG_OP = 'DELETE' THEN OLD.invoice_id ELSE NEW.invoice_id END);
    RETURN NULL;
END $$;
CREATE TRIGGER invoice_lines_totals_trg AFTER INSERT OR UPDATE OR DELETE ON invoice_lines FOR EACH ROW EXECUTE FUNCTION ims_invoice_lines_totals();

CREATE OR REPLACE FUNCTION ims_invoice_refresh_paid(p_invoice uuid) RETURNS void LANGUAGE sql AS $$
    UPDATE invoices i SET paid_amount = s.paid, updated_at = now()
      FROM (SELECT COALESCE(sum(a.amount), 0) AS paid
              FROM payment_allocations a JOIN payments p ON p.id = a.payment_id
             WHERE a.invoice_id = p_invoice AND p.status = 'posted') s
     WHERE i.id = p_invoice AND i.paid_amount <> s.paid;
$$;

-- allocations + posted refunds of a posted payment never exceed its amount (payment row locked: concurrent allocators queue)
CREATE OR REPLACE FUNCTION ims_payment_assert_capacity(p_payment uuid) RETURNS void LANGUAGE plpgsql AS $$
DECLARE
    v_amount numeric(14,2);
    v_status varchar(6);
    v_used numeric(14,2);
BEGIN
    SELECT amount, status INTO v_amount, v_status FROM payments WHERE id = p_payment FOR UPDATE;
    IF v_status <> 'posted' THEN
        RETURN;
    END IF;
    SELECT COALESCE((SELECT sum(amount) FROM payment_allocations WHERE payment_id = p_payment), 0)
         + COALESCE((SELECT sum(amount) FROM refunds WHERE payment_id = p_payment AND status = 'posted'), 0)
      INTO v_used;
    IF v_used > v_amount THEN
        RAISE EXCEPTION 'payment_overallocated: % allocated/refunded exceeds payment amount %', v_used, v_amount USING ERRCODE = 'P0001';
    END IF;
END $$;

CREATE OR REPLACE FUNCTION ims_payment_allocations_after() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP <> 'DELETE' THEN
        IF NOT EXISTS (SELECT 1 FROM payments p JOIN invoices i ON i.id = NEW.invoice_id
                        WHERE p.id = NEW.payment_id AND p.status = 'posted' AND i.status <> 'void' AND i.student_id = p.student_id) THEN
            RAISE EXCEPTION 'allocation_invalid: payment must be posted, invoice not void, both of the same student' USING ERRCODE = 'P0001';
        END IF;
        PERFORM ims_payment_assert_capacity(NEW.payment_id);
        PERFORM ims_invoice_refresh_paid(NEW.invoice_id);
    END IF;
    IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND OLD.invoice_id <> NEW.invoice_id) THEN
        PERFORM ims_invoice_refresh_paid(OLD.invoice_id);
    END IF;
    RETURN NULL;
END $$;
CREATE TRIGGER payment_allocations_after_trg AFTER INSERT OR UPDATE OR DELETE ON payment_allocations
    FOR EACH ROW EXECUTE FUNCTION ims_payment_allocations_after();

-- payments and refunds: only "posted -> void" (and reference / bank account corrections) is allowed; no deletes.
CREATE OR REPLACE FUNCTION ims_payments_before_update() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.status = 'void' THEN
        RAISE EXCEPTION 'payment_void: payment % is void and cannot change', OLD.id USING ERRCODE = 'P0001';
    END IF;
    IF (NEW.company_id, NEW.branch_id, NEW.number, NEW.student_id, NEW.received_on, NEW.method, NEW.amount, NEW.received_by)
       IS DISTINCT FROM (OLD.company_id, OLD.branch_id, OLD.number, OLD.student_id, OLD.received_on, OLD.method, OLD.amount, OLD.received_by) THEN
        RAISE EXCEPTION 'payment_immutable: void the receipt and enter a new one' USING ERRCODE = 'P0001';
    END IF;
    IF NEW.status = 'void' AND EXISTS (SELECT 1 FROM refunds WHERE payment_id = OLD.id AND status = 'posted') THEN
        RAISE EXCEPTION 'payment_has_refunds: void the refunds of payment % first', OLD.id USING ERRCODE = 'P0001';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER payments_before_update_trg BEFORE UPDATE ON payments FOR EACH ROW EXECUTE FUNCTION ims_payments_before_update();

CREATE OR REPLACE FUNCTION ims_payments_after_void() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_invoice_refresh_paid(a.invoice_id) FROM payment_allocations a WHERE a.payment_id = NEW.id;
    RETURN NULL;
END $$;
CREATE TRIGGER payments_after_void_trg AFTER UPDATE OF status ON payments FOR EACH ROW
    WHEN (OLD.status IS DISTINCT FROM NEW.status) EXECUTE FUNCTION ims_payments_after_void();

CREATE OR REPLACE FUNCTION ims_forbid_delete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'delete_forbidden: % rows are voided, never deleted', TG_TABLE_NAME USING ERRCODE = 'P0001';
END $$;
CREATE TRIGGER payments_no_delete_trg BEFORE DELETE ON payments FOR EACH ROW EXECUTE FUNCTION ims_forbid_delete();
CREATE TRIGGER refunds_no_delete_trg BEFORE DELETE ON refunds FOR EACH ROW EXECUTE FUNCTION ims_forbid_delete();

CREATE OR REPLACE FUNCTION ims_refunds_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF OLD.status = 'void' THEN
            RAISE EXCEPTION 'refund_void: refund % is void and cannot change', OLD.id USING ERRCODE = 'P0001';
        END IF;
        IF (NEW.company_id, NEW.branch_id, NEW.number, NEW.payment_id, NEW.method, NEW.amount, NEW.refunded_on)
           IS DISTINCT FROM (OLD.company_id, OLD.branch_id, OLD.number, OLD.payment_id, OLD.method, OLD.amount, OLD.refunded_on) THEN
            RAISE EXCEPTION 'refund_immutable: void the refund and enter a new one' USING ERRCODE = 'P0001';
        END IF;
    ELSIF NOT EXISTS (SELECT 1 FROM payments WHERE id = NEW.payment_id AND status = 'posted') THEN
        RAISE EXCEPTION 'refund_invalid: only a posted payment can be refunded' USING ERRCODE = 'P0001';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER refunds_guard_trg BEFORE INSERT OR UPDATE ON refunds FOR EACH ROW EXECUTE FUNCTION ims_refunds_guard();

CREATE OR REPLACE FUNCTION ims_refunds_after() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM ims_payment_assert_capacity(NEW.payment_id);
    RETURN NULL;
END $$;
CREATE TRIGGER refunds_after_trg AFTER INSERT ON refunds FOR EACH ROW EXECUTE FUNCTION ims_refunds_after();
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['refunds', 'payment_allocations', 'payments', 'invoice_lines', 'invoices'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
        foreach (['ims_invoices_before_write()', 'ims_invoices_before_delete()', 'ims_invoice_lines_guard()', 'ims_invoice_refresh_totals(uuid)',
            'ims_invoice_lines_totals()', 'ims_invoice_refresh_paid(uuid)', 'ims_payment_assert_capacity(uuid)', 'ims_payment_allocations_after()',
            'ims_payments_before_update()', 'ims_payments_after_void()', 'ims_forbid_delete()', 'ims_refunds_guard()', 'ims_refunds_after()'] as $f) {
            DB::statement("DROP FUNCTION IF EXISTS {$f} CASCADE");
        }
    }
};
