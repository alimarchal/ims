<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// settings (company default + branch override), gapless number sequences, database notifications, API tokens.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- branch_id NULL = company-wide value; a branch row overrides it. value is jsonb (scalar, array or object).
CREATE TABLE settings (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    branch_id   uuid,
    "group"     varchar(50)  NOT NULL DEFAULT 'general',
    key         varchar(100) NOT NULL,
    value       jsonb        NOT NULL DEFAULT 'null'::jsonb,
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT settings_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX settings_company_key_uq ON settings (company_id, key) WHERE branch_id IS NULL;
CREATE UNIQUE INDEX settings_branch_key_uq ON settings (company_id, branch_id, key) WHERE branch_id IS NOT NULL;
CREATE INDEX settings_branch_fk_idx ON settings (company_id, branch_id) WHERE branch_id IS NOT NULL;

-- Human document numbers (admission no, invoice no, receipt no). Row locked FOR UPDATE inside the caller's transaction,
-- so a rolled-back document returns its number: gapless and unique per company + branch + type + year.
CREATE TABLE number_sequences (
    id           uuid PRIMARY KEY,
    company_id   uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    branch_id    uuid,
    type         varchar(40) NOT NULL,
    year         smallint    NOT NULL DEFAULT 0,
    next_value   bigint      NOT NULL DEFAULT 1,
    created_at   timestamptz NOT NULL DEFAULT now(),
    updated_at   timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT number_sequences_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE,
    CONSTRAINT number_sequences_next_chk CHECK (next_value >= 1),
    CONSTRAINT number_sequences_year_chk CHECK (year >= 0)
);
CREATE UNIQUE INDEX number_sequences_scope_uq ON number_sequences (company_id, COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid), type, year);
CREATE INDEX number_sequences_branch_fk_idx ON number_sequences (company_id, branch_id) WHERE branch_id IS NOT NULL;

CREATE TABLE notifications (
    id               uuid PRIMARY KEY,
    company_id       uuid REFERENCES companies (id) ON DELETE CASCADE,
    type             varchar(255) NOT NULL,
    notifiable_type  varchar(255) NOT NULL,
    notifiable_id    varchar(64)  NOT NULL,
    data             text NOT NULL,
    read_at          timestamptz,
    created_at       timestamptz,
    updated_at       timestamptz
);
CREATE INDEX notifications_notifiable_idx ON notifications (notifiable_type, notifiable_id, read_at);
CREATE INDEX notifications_company_fk_idx ON notifications (company_id);

CREATE TABLE IF NOT EXISTS personal_access_tokens (
    id              bigserial PRIMARY KEY,
    tokenable_type  varchar(255) NOT NULL,
    tokenable_id    bigint       NOT NULL,
    name            text         NOT NULL,
    token           varchar(64)  NOT NULL,
    abilities       text,
    last_used_at    timestamptz,
    expires_at      timestamptz,
    created_at      timestamptz,
    updated_at      timestamptz,
    CONSTRAINT personal_access_tokens_token_unique UNIQUE (token)
);
CREATE INDEX IF NOT EXISTS personal_access_tokens_tokenable_type_tokenable_id_index ON personal_access_tokens (tokenable_type, tokenable_id);
CREATE INDEX IF NOT EXISTS personal_access_tokens_expires_at_index ON personal_access_tokens (expires_at);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['personal_access_tokens', 'notifications', 'number_sequences', 'settings'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
    }
};
