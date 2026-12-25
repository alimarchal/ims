<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Public pages (no login): campaign links (short URLs), online registrations (always PENDING until staff approve) and online bookings
// (each one is a CRM appointment). Tenant comes from the link, never from user input. Tokens are stored as SHA-256 hashes only.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE TABLE online_links (
    id            uuid PRIMARY KEY,
    company_id    uuid         NOT NULL REFERENCES companies (id),
    branch_id     uuid,                       -- NULL = the visitor picks one of the company's enabled branches
    code          varchar(16)  NOT NULL,      -- short URL /j/{code}, unique across institutes
    name          varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    page          varchar(10)  NOT NULL CHECK (page IN ('register', 'book', 'courses', 'offer')),
    channel       varchar(12)  NOT NULL DEFAULT 'other' CHECK (channel IN ('facebook', 'whatsapp', 'sms', 'qr', 'instagram', 'website', 'other')),
    utm_source    varchar(60),
    utm_medium    varchar(60),
    utm_campaign  varchar(80),
    coupon_code   varchar(40),
    is_default    boolean      NOT NULL DEFAULT false,
    is_active     boolean      NOT NULL DEFAULT true,
    expires_on    date,
    visits        integer      NOT NULL DEFAULT 0 CHECK (visits >= 0),
    submissions   integer      NOT NULL DEFAULT 0 CHECK (submissions >= 0),
    created_by    bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at    timestamptz  NOT NULL DEFAULT now(),
    updated_at    timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT online_links_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT online_links_code_uq UNIQUE (code),
    CONSTRAINT online_links_code_chk CHECK (code ~ '^[A-Za-z0-9]{4,16}$'),
    CONSTRAINT online_links_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE INDEX online_links_company_idx ON online_links (company_id, branch_id, created_at DESC);
-- one default link per branch and page (created when staff switch a page on)
CREATE UNIQUE INDEX online_links_default_uq ON online_links (company_id, branch_id, page) WHERE is_default;

CREATE TABLE online_registrations (
    id               uuid PRIMARY KEY,
    company_id       uuid         NOT NULL REFERENCES companies (id),
    branch_id        uuid         NOT NULL,
    link_id          uuid,
    reference        varchar(12)  NOT NULL,
    token_hash       char(64)     NOT NULL,
    status           varchar(10)  NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
    name             varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    father_name      varchar(120),
    gender           varchar(10)  NOT NULL CHECK (gender IN ('male', 'female', 'other')),
    mobile           varchar(20)  NOT NULL CHECK (mobile ~ '^\+923\d{9}$'),
    whatsapp_opt_in  boolean      NOT NULL DEFAULT false,
    cnic             varchar(13)  CHECK (cnic IS NULL OR cnic ~ '^\d{13}$'),
    email            varchar(190),
    city             varchar(80),
    program_id       uuid,
    slot_id          uuid,
    coupon_code      varchar(40),
    photo_path       varchar(255),
    channel          varchar(12),
    utm              jsonb        NOT NULL DEFAULT '{}'::jsonb,
    locale           varchar(2)   NOT NULL DEFAULT 'en' CHECK (locale IN ('en', 'ur')),
    idempotency_key  uuid         NOT NULL,
    lead_id          uuid,
    student_id       uuid,
    reviewed_by      bigint       REFERENCES users (id) ON DELETE SET NULL,
    reviewed_at      timestamptz,
    reject_reason    varchar(300),
    ip_hash          char(64),
    created_at       timestamptz  NOT NULL DEFAULT now(),
    updated_at       timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT online_registrations_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT online_registrations_reference_uq UNIQUE (company_id, reference),
    CONSTRAINT online_registrations_token_uq UNIQUE (token_hash),
    CONSTRAINT online_registrations_idempotency_uq UNIQUE (company_id, idempotency_key),
    CONSTRAINT online_registrations_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT online_registrations_link_fk FOREIGN KEY (company_id, link_id) REFERENCES online_links (company_id, id) ON DELETE SET NULL (link_id),
    CONSTRAINT online_registrations_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id) ON DELETE SET NULL (program_id),
    CONSTRAINT online_registrations_slot_fk FOREIGN KEY (company_id, slot_id) REFERENCES time_slots (company_id, id) ON DELETE SET NULL (slot_id),
    CONSTRAINT online_registrations_lead_fk FOREIGN KEY (company_id, lead_id) REFERENCES leads (company_id, id) ON DELETE SET NULL (lead_id),
    CONSTRAINT online_registrations_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE SET NULL (student_id),
    CONSTRAINT online_registrations_reject_chk CHECK (status <> 'rejected' OR reject_reason IS NOT NULL)
);
CREATE INDEX online_registrations_inbox_idx ON online_registrations (company_id, branch_id, status, created_at DESC);
CREATE INDEX online_registrations_mobile_idx ON online_registrations (company_id, mobile);
CREATE INDEX online_registrations_link_idx ON online_registrations (company_id, link_id) WHERE link_id IS NOT NULL;
CREATE INDEX online_registrations_lead_idx ON online_registrations (company_id, lead_id) WHERE lead_id IS NOT NULL;
CREATE INDEX online_registrations_student_idx ON online_registrations (company_id, student_id) WHERE student_id IS NOT NULL;
CREATE INDEX online_registrations_program_idx ON online_registrations (company_id, program_id) WHERE program_id IS NOT NULL;
CREATE INDEX online_registrations_slot_idx ON online_registrations (company_id, slot_id) WHERE slot_id IS NOT NULL;

CREATE TABLE online_bookings (
    id               uuid PRIMARY KEY,
    company_id       uuid         NOT NULL REFERENCES companies (id),
    branch_id        uuid         NOT NULL,
    link_id          uuid,
    appointment_id   uuid         NOT NULL,
    lead_id          uuid,
    reference        varchar(12)  NOT NULL,
    token_hash       char(64)     NOT NULL,
    purpose          varchar(12)  NOT NULL CHECK (purpose IN ('counselling', 'demo_class', 'admission', 'test')),
    name             varchar(120) NOT NULL CHECK (btrim(name) <> ''),
    mobile           varchar(20)  NOT NULL CHECK (mobile ~ '^\+923\d{9}$'),
    whatsapp_opt_in  boolean      NOT NULL DEFAULT false,
    locale           varchar(2)   NOT NULL DEFAULT 'en' CHECK (locale IN ('en', 'ur')),
    idempotency_key  uuid         NOT NULL,
    reschedules      smallint     NOT NULL DEFAULT 0 CHECK (reschedules BETWEEN 0 AND 10),
    cancelled_at     timestamptz,
    channel          varchar(12),
    utm              jsonb        NOT NULL DEFAULT '{}'::jsonb,
    ip_hash          char(64),
    created_at       timestamptz  NOT NULL DEFAULT now(),
    updated_at       timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT online_bookings_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT online_bookings_reference_uq UNIQUE (company_id, reference),
    CONSTRAINT online_bookings_token_uq UNIQUE (token_hash),
    CONSTRAINT online_bookings_idempotency_uq UNIQUE (company_id, idempotency_key),
    CONSTRAINT online_bookings_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT online_bookings_link_fk FOREIGN KEY (company_id, link_id) REFERENCES online_links (company_id, id) ON DELETE SET NULL (link_id),
    CONSTRAINT online_bookings_appointment_fk FOREIGN KEY (company_id, appointment_id) REFERENCES appointments (company_id, id) ON DELETE CASCADE,
    CONSTRAINT online_bookings_lead_fk FOREIGN KEY (company_id, lead_id) REFERENCES leads (company_id, id) ON DELETE SET NULL (lead_id)
);
CREATE INDEX online_bookings_list_idx ON online_bookings (company_id, branch_id, created_at DESC);
CREATE INDEX online_bookings_appointment_idx ON online_bookings (company_id, appointment_id);
CREATE INDEX online_bookings_mobile_idx ON online_bookings (company_id, mobile);
CREATE INDEX online_bookings_link_idx ON online_bookings (company_id, link_id) WHERE link_id IS NOT NULL;
CREATE INDEX online_bookings_lead_idx ON online_bookings (company_id, lead_id) WHERE lead_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared('DROP TABLE IF EXISTS online_bookings; DROP TABLE IF EXISTS online_registrations; DROP TABLE IF EXISTS online_links;');
    }
};
