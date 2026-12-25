<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Company-scoped lookup tables (seeded per company by Database\Seeders\LookupSeeder, editable in Settings).
// Raw PostgreSQL DDL: composite (company_id, id) keys, CHECKs and expression indexes are not expressible in Blueprint.
// Every table has UNIQUE (company_id, id): it is the target of child composite FKs and also serves the company FK.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- btree_gist: exclusion constraints on effective-dated rows (fee_rates, late_fee_rules, time_slots).
-- pg_trgm: substring search on names and phone numbers.
CREATE EXTENSION IF NOT EXISTS btree_gist;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

-- Districts of AJK and the main districts of Pakistan; `region` groups them on the dashboard.
CREATE TABLE districts (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    name        varchar(60) NOT NULL CHECK (btrim(name) <> ''),
    name_ur     varchar(60),
    region      varchar(12) NOT NULL DEFAULT 'other'
                CHECK (region IN ('ajk', 'gb', 'ict', 'punjab', 'kp', 'sindh', 'balochistan', 'other')),
    sort        smallint    NOT NULL DEFAULT 0,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT districts_company_id_id_uq UNIQUE (company_id, id)
);
CREATE UNIQUE INDEX districts_name_uq ON districts (company_id, lower(name));

CREATE TABLE qualifications (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    name        varchar(80) NOT NULL CHECK (btrim(name) <> ''),
    name_ur     varchar(80),
    sort        smallint    NOT NULL DEFAULT 0,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT qualifications_company_id_id_uq UNIQUE (company_id, id)
);
CREATE UNIQUE INDEX qualifications_name_uq ON qualifications (company_id, lower(name));

CREATE TABLE phone_networks (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    code        varchar(20) NOT NULL CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    name        varchar(40) NOT NULL,
    sort        smallint    NOT NULL DEFAULT 0,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT phone_networks_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT phone_networks_code_uq UNIQUE (company_id, code)
);

CREATE TABLE blood_groups (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    code        varchar(3)  NOT NULL CHECK (code IN ('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-')),
    sort        smallint    NOT NULL DEFAULT 0,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT blood_groups_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT blood_groups_code_uq UNIQUE (company_id, code)
);

-- Stable `code` drives the logic (applicant, active, completed, dropped, frozen, transferred, expelled are is_system rows);
-- labels are free text. Companies may add their own (is_system = false).
CREATE TABLE student_statuses (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    code        varchar(20) NOT NULL CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    label_en    varchar(40) NOT NULL,
    label_ur    varchar(40),
    color       varchar(10) NOT NULL DEFAULT 'gray'
                CHECK (color IN ('gray', 'blue', 'green', 'amber', 'red', 'purple', 'teal')),
    is_system   boolean     NOT NULL DEFAULT false,
    sort        smallint    NOT NULL DEFAULT 0,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT student_statuses_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT student_statuses_code_uq UNIQUE (company_id, code)
);

-- Small generic code lists. A child column must point at a row of the right `type`: enforced by ims_assert_lookup_type()
-- (trigger helper below, used by students and enrollment_discounts) because a plain FK cannot check the type.
CREATE TABLE lookups (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    type        varchar(20) NOT NULL
                CHECK (type IN ('admission_type', 'computer_knowledge', 'referral_source', 'concession_reason')),
    code        varchar(30) NOT NULL CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    label_en    varchar(80) NOT NULL,
    label_ur    varchar(80),
    sort        smallint    NOT NULL DEFAULT 0,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT lookups_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT lookups_code_uq UNIQUE (company_id, type, code)
);

-- Raises when lookup p_id is not of p_type (NULL passes). One primary-key probe: cheap enough for a row trigger.
CREATE OR REPLACE FUNCTION ims_assert_lookup_type(p_id uuid, p_type text) RETURNS void LANGUAGE plpgsql STABLE AS $$
BEGIN
    IF p_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM lookups WHERE id = p_id AND type = p_type) THEN
        RAISE EXCEPTION 'lookup_type_mismatch: lookup % is not a %', p_id, p_type USING ERRCODE = '23514';
    END IF;
END $$;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::statement('DROP FUNCTION IF EXISTS ims_assert_lookup_type(uuid, text)');
        foreach (['lookups', 'student_statuses', 'blood_groups', 'phone_networks', 'qualifications', 'districts'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
    }
};
