<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Raw PostgreSQL DDL: composite (company_id,id) keys, CHECKs and partial indexes are not expressible in Blueprint.
// Laravel wraps each migration in a transaction on PostgreSQL, so the file is all-or-nothing.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- companies = tenant root (one institute). Many rows when the product is resold.
CREATE TABLE companies (
    id                     uuid PRIMARY KEY,
    name                   varchar(150) NOT NULL,
    short_name             varchar(40),
    legal_name             varchar(200),
    slug                   varchar(80)  NOT NULL,
    ntn                    varchar(30),
    phone                  varchar(30),
    email                  varchar(190),
    website                varchar(190),
    address                text,
    city                   varchar(100),
    country                char(2)      NOT NULL DEFAULT 'PK',
    currency               char(3)      NOT NULL DEFAULT 'PKR',
    timezone               varchar(64)  NOT NULL DEFAULT 'Asia/Karachi',
    locale                 varchar(5)   NOT NULL DEFAULT 'en',
    logo_path              varchar(255),
    accounting_company_id  bigint,
    is_active              boolean      NOT NULL DEFAULT true,
    created_at             timestamptz  NOT NULL DEFAULT now(),
    updated_at             timestamptz  NOT NULL DEFAULT now(),
    deleted_at             timestamptz,
    CONSTRAINT companies_locale_chk CHECK (locale IN ('en', 'ur'))
);
CREATE UNIQUE INDEX companies_slug_uq ON companies (lower(slug)) WHERE deleted_at IS NULL;
CREATE UNIQUE INDEX companies_accounting_company_uq ON companies (accounting_company_id) WHERE accounting_company_id IS NOT NULL;

-- UNIQUE (company_id, id) is the target of child composite FKs, so a child can never point at another company's branch.
CREATE TABLE branches (
    id                    uuid PRIMARY KEY,
    company_id            uuid         NOT NULL REFERENCES companies (id),
    code                  varchar(20)  NOT NULL,
    name                  varchar(150) NOT NULL,
    phone                 varchar(30),
    email                 varchar(190),
    address               text,
    city                  varchar(100),
    is_main               boolean      NOT NULL DEFAULT false,
    is_active             boolean      NOT NULL DEFAULT true,
    accounting_branch_id  bigint,
    created_at            timestamptz  NOT NULL DEFAULT now(),
    updated_at            timestamptz  NOT NULL DEFAULT now(),
    deleted_at            timestamptz,
    CONSTRAINT branches_company_id_id_uq UNIQUE (company_id, id)
);
CREATE INDEX branches_company_fk_idx ON branches (company_id);
CREATE UNIQUE INDEX branches_code_uq ON branches (company_id, lower(code)) WHERE deleted_at IS NULL;
-- at most one head-office (main) branch per company
CREATE UNIQUE INDEX branches_one_main_uq ON branches (company_id) WHERE is_main AND deleted_at IS NULL;
CREATE UNIQUE INDEX branches_accounting_branch_uq ON branches (accounting_branch_id) WHERE accounting_branch_id IS NOT NULL;

-- which branches a user may work in. users.id stays bigint (COA package requirement).
-- The composite FK (company_id, user_id) -> users(company_id, id) is added by the users tenancy migration.
CREATE TABLE branch_user (
    company_id  uuid        NOT NULL,
    user_id     bigint      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    branch_id   uuid        NOT NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, branch_id),
    CONSTRAINT branch_user_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE
);
CREATE INDEX branch_user_branch_fk_idx ON branch_user (company_id, branch_id);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['branch_user', 'branches', 'companies'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table} CASCADE");
        }
    }
};
