<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// CRM: inquiries (leads) + pipeline, appointments, marketing contacts (consent-aware), CSV/XLSX import log, campaigns and their recipients.
// Messages themselves are never stored here: they go through the messaging module's outbox (Messenger), campaign_recipients only points at them.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE TABLE leads (
    id                uuid PRIMARY KEY,
    company_id        uuid         NOT NULL REFERENCES companies (id),
    branch_id         uuid         NOT NULL,
    name              varchar(120) NOT NULL,
    phone             varchar(20),               -- E.164 (+923001234567)
    phone2            varchar(20),
    email             varchar(190),              -- lower case
    source            varchar(20)  NOT NULL DEFAULT 'walk_in' CHECK (source IN ('walk_in', 'phone', 'whatsapp', 'facebook', 'instagram', 'website', 'referral', 'campaign', 'event', 'other')),
    preferred_time    varchar(120),
    notes             text,
    status            varchar(12)  NOT NULL DEFAULT 'new' CHECK (status IN ('new', 'contacted', 'appointment', 'visited', 'admitted', 'lost')),
    lost_reason       varchar(200),
    assigned_to       bigint       REFERENCES users (id) ON DELETE SET NULL,
    next_follow_up_on date,
    consent_sms       boolean      NOT NULL DEFAULT false,
    consent_whatsapp  boolean      NOT NULL DEFAULT false,
    consent_email     boolean      NOT NULL DEFAULT false,
    consent_at        timestamptz,
    opted_out_at      timestamptz,
    student_id        uuid,
    admitted_at       timestamptz,
    created_by        bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at        timestamptz  NOT NULL DEFAULT now(),
    updated_at        timestamptz  NOT NULL DEFAULT now(),
    deleted_at        timestamptz,
    CONSTRAINT leads_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT leads_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT leads_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE SET NULL (student_id),
    CONSTRAINT leads_reachable_chk CHECK (phone IS NOT NULL OR email IS NOT NULL),
    CONSTRAINT leads_lost_chk CHECK (status <> 'lost' OR lost_reason IS NOT NULL)
);
CREATE INDEX leads_pipeline_idx ON leads (company_id, branch_id, status, created_at DESC) WHERE deleted_at IS NULL;
CREATE INDEX leads_phone_idx ON leads (company_id, phone) WHERE phone IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX leads_phone2_idx ON leads (company_id, phone2) WHERE phone2 IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX leads_email_idx ON leads (company_id, email) WHERE email IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX leads_assignee_idx ON leads (company_id, assigned_to) WHERE assigned_to IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX leads_follow_up_idx ON leads (company_id, branch_id, next_follow_up_on) WHERE next_follow_up_on IS NOT NULL AND status NOT IN ('admitted', 'lost') AND deleted_at IS NULL;
CREATE INDEX leads_branch_fk_idx ON leads (company_id, branch_id);
CREATE INDEX leads_student_fk_idx ON leads (company_id, student_id) WHERE student_id IS NOT NULL;

-- programmes a lead is interested in (many to many, no repeated columns)
CREATE TABLE lead_programs (
    company_id  uuid NOT NULL REFERENCES companies (id),
    lead_id     uuid NOT NULL,
    program_id  uuid NOT NULL,
    PRIMARY KEY (lead_id, program_id),
    CONSTRAINT lead_programs_lead_fk FOREIGN KEY (company_id, lead_id) REFERENCES leads (company_id, id) ON DELETE CASCADE,
    CONSTRAINT lead_programs_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id)
);
CREATE INDEX lead_programs_program_idx ON lead_programs (company_id, program_id);

-- append-only history of a lead: calls, notes, status and assignment changes
CREATE TABLE lead_activities (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    lead_id     uuid         NOT NULL,
    kind        varchar(12)  NOT NULL CHECK (kind IN ('created', 'note', 'call', 'whatsapp', 'status', 'assignment', 'appointment', 'converted')),
    body        varchar(1000),
    user_id     bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT lead_activities_lead_fk FOREIGN KEY (company_id, lead_id) REFERENCES leads (company_id, id) ON DELETE CASCADE
);
CREATE INDEX lead_activities_lead_idx ON lead_activities (company_id, lead_id, created_at DESC);

CREATE TABLE appointments (
    id                    uuid PRIMARY KEY,
    company_id            uuid         NOT NULL REFERENCES companies (id),
    branch_id             uuid         NOT NULL,
    kind                  varchar(12)  NOT NULL CHECK (kind IN ('counselling', 'visit', 'demo_class', 'fee_followup')),
    contact_name          varchar(120) NOT NULL,  -- snapshot: the lead/student may be renamed later
    contact_phone         varchar(20),
    lead_id               uuid,
    student_id            uuid,
    starts_at             timestamptz  NOT NULL,
    duration_minutes      smallint     NOT NULL DEFAULT 30 CHECK (duration_minutes BETWEEN 5 AND 600),
    staff_id              bigint       REFERENCES users (id) ON DELETE SET NULL,
    room_id               uuid,
    status                varchar(10)  NOT NULL DEFAULT 'scheduled' CHECK (status IN ('scheduled', 'done', 'no_show', 'cancelled')),
    notes                 varchar(500),
    remind_before_minutes smallint     CHECK (remind_before_minutes IS NULL OR remind_before_minutes BETWEEN 5 AND 10080),
    reminder_sent_at      timestamptz,
    staff_notified_at     timestamptz,
    created_by            bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at            timestamptz  NOT NULL DEFAULT now(),
    updated_at            timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT appointments_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT appointments_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT appointments_lead_fk FOREIGN KEY (company_id, lead_id) REFERENCES leads (company_id, id) ON DELETE SET NULL (lead_id),
    CONSTRAINT appointments_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id) ON DELETE SET NULL (student_id),
    CONSTRAINT appointments_room_fk FOREIGN KEY (company_id, room_id) REFERENCES rooms (company_id, id) ON DELETE SET NULL (room_id)
);
CREATE INDEX appointments_calendar_idx ON appointments (company_id, branch_id, starts_at);
CREATE INDEX appointments_staff_idx ON appointments (company_id, staff_id, starts_at) WHERE staff_id IS NOT NULL;
CREATE INDEX appointments_room_idx ON appointments (company_id, room_id, starts_at) WHERE room_id IS NOT NULL;
CREATE INDEX appointments_reminder_idx ON appointments (starts_at) WHERE status = 'scheduled' AND reminder_sent_at IS NULL;
CREATE INDEX appointments_lead_fk_idx ON appointments (company_id, lead_id) WHERE lead_id IS NOT NULL;
CREATE INDEX appointments_student_fk_idx ON appointments (company_id, student_id) WHERE student_id IS NOT NULL;
CREATE INDEX appointments_branch_fk_idx ON appointments (company_id, branch_id);

-- imports first (contacts point at them)
CREATE TABLE marketing_imports (
    id                     uuid PRIMARY KEY,
    company_id             uuid         NOT NULL REFERENCES companies (id),
    branch_id              uuid,
    user_id                bigint       REFERENCES users (id) ON DELETE SET NULL,
    filename               varchar(190) NOT NULL,
    path                   varchar(255) NOT NULL,   -- private disk
    format                 varchar(4)   NOT NULL CHECK (format IN ('csv', 'xlsx')),
    status                 varchar(10)  NOT NULL DEFAULT 'uploaded' CHECK (status IN ('uploaded', 'queued', 'running', 'done', 'failed', 'cancelled')),
    total_rows             integer      NOT NULL DEFAULT 0 CHECK (total_rows >= 0),
    processed_rows         integer      NOT NULL DEFAULT 0 CHECK (processed_rows >= 0),
    new_count              integer      NOT NULL DEFAULT 0,
    duplicate_count        integer      NOT NULL DEFAULT 0,
    invalid_count          integer      NOT NULL DEFAULT 0,
    mapping                jsonb        NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(mapping) = 'object'),
    options                jsonb        NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(options) = 'object'),
    consent_confirmed_at   timestamptz,    -- "I confirm these contacts agreed to receive messages"
    consent_confirmed_by   bigint       REFERENCES users (id) ON DELETE SET NULL,
    error                  varchar(500),
    started_at             timestamptz,
    finished_at            timestamptz,
    created_at             timestamptz  NOT NULL DEFAULT now(),
    updated_at             timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT marketing_imports_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT marketing_imports_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE INDEX marketing_imports_list_idx ON marketing_imports (company_id, created_at DESC);
CREATE INDEX marketing_imports_branch_fk_idx ON marketing_imports (company_id, branch_id) WHERE branch_id IS NOT NULL;

CREATE TABLE marketing_contacts (
    id              uuid PRIMARY KEY,
    company_id      uuid         NOT NULL REFERENCES companies (id),
    branch_id       uuid,                       -- NULL = whole institute
    name            varchar(120) NOT NULL,
    phone           varchar(20),                -- E.164
    email           varchar(190),               -- lower case
    source          varchar(14)  NOT NULL DEFAULT 'other' CHECK (source IN ('old_students', 'campaign', 'walk_in', 'referral', 'website', 'social', 'event', 'import', 'other')),
    notes           varchar(500),
    sms_consent       boolean     NOT NULL DEFAULT false,
    whatsapp_consent  boolean     NOT NULL DEFAULT false,
    email_consent     boolean     NOT NULL DEFAULT false,
    consent_at        timestamptz,
    consent_source    varchar(80),               -- e.g. "import:<uuid>", "manual", "inquiry form"
    opted_out_at      timestamptz,               -- STOP: wins over every consent flag
    import_id         uuid,
    created_by        bigint      REFERENCES users (id) ON DELETE SET NULL,
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    deleted_at        timestamptz,
    CONSTRAINT marketing_contacts_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT marketing_contacts_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT marketing_contacts_import_fk FOREIGN KEY (company_id, import_id) REFERENCES marketing_imports (company_id, id) ON DELETE SET NULL (import_id),
    CONSTRAINT marketing_contacts_reachable_chk CHECK (phone IS NOT NULL OR email IS NOT NULL),
    CONSTRAINT marketing_contacts_consent_chk CHECK ((NOT sms_consent AND NOT whatsapp_consent AND NOT email_consent) OR consent_at IS NOT NULL)
);
CREATE UNIQUE INDEX marketing_contacts_phone_uq ON marketing_contacts (company_id, phone) WHERE phone IS NOT NULL AND deleted_at IS NULL;
CREATE UNIQUE INDEX marketing_contacts_email_uq ON marketing_contacts (company_id, email) WHERE email IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX marketing_contacts_list_idx ON marketing_contacts (company_id, branch_id, created_at DESC) WHERE deleted_at IS NULL;
CREATE INDEX marketing_contacts_name_trgm_idx ON marketing_contacts USING gin (lower(name) gin_trgm_ops) WHERE deleted_at IS NULL;
CREATE INDEX marketing_contacts_import_fk_idx ON marketing_contacts (company_id, import_id) WHERE import_id IS NOT NULL;
CREATE INDEX marketing_contacts_branch_fk_idx ON marketing_contacts (company_id, branch_id) WHERE branch_id IS NOT NULL;

CREATE TABLE marketing_contact_tags (
    company_id  uuid        NOT NULL REFERENCES companies (id),
    contact_id  uuid        NOT NULL,
    tag         varchar(40) NOT NULL CHECK (tag = lower(tag) AND length(tag) > 0),
    PRIMARY KEY (contact_id, tag),
    CONSTRAINT marketing_contact_tags_contact_fk FOREIGN KEY (company_id, contact_id) REFERENCES marketing_contacts (company_id, id) ON DELETE CASCADE
);
CREATE INDEX marketing_contact_tags_tag_idx ON marketing_contact_tags (company_id, tag);

CREATE TABLE campaigns (
    id            uuid PRIMARY KEY,
    company_id    uuid         NOT NULL REFERENCES companies (id),
    branch_id     uuid,                          -- branch of the creator; NULL = institute wide
    name          varchar(120) NOT NULL,
    status        varchar(10)  NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'scheduled', 'running', 'done', 'cancelled', 'failed')),
    audience      jsonb        NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(audience) = 'object'),
    channels      jsonb        NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(channels) = 'array'),
    locale        varchar(2)   NOT NULL DEFAULT 'en' CHECK (locale IN ('en', 'ur')),
    template_key  varchar(60),
    subject       varchar(200),
    body          text         NOT NULL CHECK (length(body) BETWEEN 1 AND 4000),
    scheduled_at  timestamptz,
    started_at    timestamptz,
    finished_at   timestamptz,
    created_by    bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at    timestamptz  NOT NULL DEFAULT now(),
    updated_at    timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT campaigns_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT campaigns_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE INDEX campaigns_list_idx ON campaigns (company_id, created_at DESC);
CREATE INDEX campaigns_due_idx ON campaigns (scheduled_at) WHERE status = 'scheduled';
CREATE INDEX campaigns_branch_fk_idx ON campaigns (company_id, branch_id) WHERE branch_id IS NOT NULL;

-- one row per (person, channel) the campaign tried; the outbox row tells whether it was sent or failed
CREATE TABLE campaign_recipients (
    id           uuid PRIMARY KEY,
    company_id   uuid         NOT NULL REFERENCES companies (id),
    campaign_id  uuid         NOT NULL,
    source_type  varchar(8)   NOT NULL CHECK (source_type IN ('student', 'lead', 'contact')),
    source_id    uuid         NOT NULL,
    channel      varchar(8)   NOT NULL CHECK (channel IN ('sms', 'whatsapp', 'email')),
    address      varchar(190) NOT NULL,           -- '-' when skipped without an address
    status       varchar(8)   NOT NULL CHECK (status IN ('queued', 'skipped')),
    skip_reason  varchar(60),
    outbox_id    uuid REFERENCES message_outbox (id) ON DELETE SET NULL,
    created_at   timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT campaign_recipients_campaign_fk FOREIGN KEY (company_id, campaign_id) REFERENCES campaigns (company_id, id) ON DELETE CASCADE,
    CONSTRAINT campaign_recipients_skip_chk CHECK (status <> 'skipped' OR skip_reason IS NOT NULL)
);
CREATE UNIQUE INDEX campaign_recipients_person_uq ON campaign_recipients (campaign_id, source_type, source_id, channel);
CREATE UNIQUE INDEX campaign_recipients_address_uq ON campaign_recipients (campaign_id, channel, address) WHERE address <> '-';
CREATE INDEX campaign_recipients_outbox_idx ON campaign_recipients (outbox_id) WHERE outbox_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared('DROP TABLE IF EXISTS campaign_recipients, campaigns, marketing_contact_tags, marketing_contacts, marketing_imports, appointments, lead_activities, lead_programs, leads CASCADE');
    }
};
