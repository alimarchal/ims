<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Fee revision wizard: "new rate effective from X, applied to <audience>", mandatory preview, atomic apply, reversible.
//   fee_revisions       header: effective date, audience (apply_to), price-lock policy, lifecycle
//   fee_revision_rates  which current rate gets which new amount (bulk "2500 -> 3000 for every course" = one row per rate)
//   fee_revision_items  the preview / audit of every affected invoice line (old -> new unit amount, selectable)
// On apply the service closes each previous rate (effective_to = X - 1), inserts the new rate (fee_rates.fee_revision_id),
// re-prices the selected lines in place and records everything here, so a reversal can restore the exact old state.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- apply_to: new_admissions = only future enrolments; unissued = + scheduled (not yet issued) lines;
-- issued_unpaid = + issued lines of invoices with nothing paid; selected_students = only lines ticked in the preview.
CREATE TABLE fee_revisions (
    id                 uuid PRIMARY KEY,
    company_id         uuid         NOT NULL REFERENCES companies (id),
    title              varchar(120) NOT NULL CHECK (btrim(title) <> ''),
    reason             varchar(500),
    effective_from     date         NOT NULL,
    apply_to           varchar(17)  NOT NULL
                       CHECK (apply_to IN ('new_admissions', 'unissued', 'issued_unpaid', 'selected_students')),
    honour_price_lock  boolean      NOT NULL DEFAULT true,
    status             varchar(9)   NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'previewed', 'applied', 'reversed')),
    created_by         bigint       REFERENCES users (id),
    applied_by         bigint       REFERENCES users (id),
    applied_at         timestamptz,
    reversed_by        bigint       REFERENCES users (id),
    reversed_at        timestamptz,
    reversal_reason    varchar(255),
    created_at         timestamptz  NOT NULL DEFAULT now(),
    updated_at         timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT fee_revisions_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT fee_revisions_applied_chk CHECK ((status IN ('applied', 'reversed')) = (applied_at IS NOT NULL AND applied_by IS NOT NULL)),
    CONSTRAINT fee_revisions_reversed_chk CHECK ((status = 'reversed') = (reversed_at IS NOT NULL AND reversed_by IS NOT NULL))
);
CREATE INDEX fee_revisions_list_idx ON fee_revisions (company_id, created_at DESC);
CREATE INDEX fee_revisions_created_by_fk_idx ON fee_revisions (created_by) WHERE created_by IS NOT NULL;
CREATE INDEX fee_revisions_applied_by_fk_idx ON fee_revisions (applied_by) WHERE applied_by IS NOT NULL;
CREATE INDEX fee_revisions_reversed_by_fk_idx ON fee_revisions (reversed_by) WHERE reversed_by IS NOT NULL;

ALTER TABLE fee_rates ADD CONSTRAINT fee_rates_fee_revision_fk
    FOREIGN KEY (company_id, fee_revision_id) REFERENCES fee_revisions (company_id, id);

CREATE TABLE fee_revision_rates (
    id                uuid PRIMARY KEY,
    company_id        uuid          NOT NULL,
    fee_revision_id   uuid          NOT NULL,
    previous_rate_id  uuid          NOT NULL,
    new_amount        numeric(14,2) NOT NULL CHECK (new_amount >= 0),
    new_rate_id       uuid,
    created_at        timestamptz   NOT NULL DEFAULT now(),
    updated_at        timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT fee_revision_rates_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT fee_revision_rates_revision_fk FOREIGN KEY (company_id, fee_revision_id) REFERENCES fee_revisions (company_id, id) ON DELETE CASCADE,
    CONSTRAINT fee_revision_rates_previous_fk FOREIGN KEY (company_id, previous_rate_id) REFERENCES fee_rates (company_id, id),
    CONSTRAINT fee_revision_rates_new_fk FOREIGN KEY (company_id, new_rate_id) REFERENCES fee_rates (company_id, id),
    CONSTRAINT fee_revision_rates_uq UNIQUE (fee_revision_id, previous_rate_id)
);
CREATE INDEX fee_revision_rates_revision_fk_idx ON fee_revision_rates (company_id, fee_revision_id);
CREATE INDEX fee_revision_rates_previous_fk_idx ON fee_revision_rates (company_id, previous_rate_id);
CREATE INDEX fee_revision_rates_new_fk_idx ON fee_revision_rates (company_id, new_rate_id) WHERE new_rate_id IS NOT NULL;

-- old_* = state before apply (needed to reverse); new_* = state after. The student is reached through the line's invoice.
CREATE TABLE fee_revision_items (
    id                uuid PRIMARY KEY,
    company_id        uuid          NOT NULL,
    fee_revision_id   uuid          NOT NULL,
    invoice_line_id   uuid          NOT NULL,
    old_fee_rate_id   uuid,
    old_unit_amount   numeric(14,2) NOT NULL CHECK (old_unit_amount >= 0),
    new_fee_rate_id   uuid,
    new_unit_amount   numeric(14,2) NOT NULL CHECK (new_unit_amount >= 0),
    is_selected       boolean       NOT NULL DEFAULT true,
    created_at        timestamptz   NOT NULL DEFAULT now(),
    updated_at        timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT fee_revision_items_revision_fk FOREIGN KEY (company_id, fee_revision_id) REFERENCES fee_revisions (company_id, id) ON DELETE CASCADE,
    CONSTRAINT fee_revision_items_line_fk FOREIGN KEY (company_id, invoice_line_id) REFERENCES invoice_lines (company_id, id),
    CONSTRAINT fee_revision_items_old_rate_fk FOREIGN KEY (company_id, old_fee_rate_id) REFERENCES fee_rates (company_id, id),
    CONSTRAINT fee_revision_items_new_rate_fk FOREIGN KEY (company_id, new_fee_rate_id) REFERENCES fee_rates (company_id, id),
    CONSTRAINT fee_revision_items_uq UNIQUE (fee_revision_id, invoice_line_id)
);
CREATE INDEX fee_revision_items_revision_fk_idx ON fee_revision_items (company_id, fee_revision_id);
CREATE INDEX fee_revision_items_line_fk_idx ON fee_revision_items (company_id, invoice_line_id);
CREATE INDEX fee_revision_items_old_rate_fk_idx ON fee_revision_items (company_id, old_fee_rate_id) WHERE old_fee_rate_id IS NOT NULL;
CREATE INDEX fee_revision_items_new_rate_fk_idx ON fee_revision_items (company_id, new_fee_rate_id) WHERE new_fee_rate_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::statement('ALTER TABLE fee_rates DROP CONSTRAINT IF EXISTS fee_rates_fee_revision_fk');
        foreach (['fee_revision_items', 'fee_revision_rates', 'fee_revisions'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
    }
};
