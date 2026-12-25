<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Message templates, the outbox (every SMS / WhatsApp / e-mail / in-app message, queued and logged) and reminder rules.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- body has {placeholders}; one row per key x channel x locale.
CREATE TABLE message_templates (
    id          uuid PRIMARY KEY,
    company_id  uuid         NOT NULL REFERENCES companies (id),
    key         varchar(60)  NOT NULL CHECK (key ~ '^[a-z0-9_.]+$'),
    channel     varchar(8)   NOT NULL CHECK (channel IN ('sms', 'whatsapp', 'email', 'inapp')),
    locale      varchar(2)   NOT NULL DEFAULT 'en' CHECK (locale IN ('en', 'ur')),
    subject     varchar(200),
    body        text         NOT NULL CHECK (length(body) BETWEEN 1 AND 4000),
    is_active   boolean      NOT NULL DEFAULT true,
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT message_templates_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT message_templates_uq UNIQUE (company_id, key, channel, locale),
    CONSTRAINT message_templates_subject_chk CHECK (channel IN ('email', 'inapp') OR subject IS NULL)
);

-- High-volume, append-mostly. to_address is a snapshot (the contact may change later). dedupe_key makes reminder runs
-- idempotent ("fee_due:{invoice}:{offset}:{channel}"). body is the rendered text (NULL until rendered).
-- Retention: rows older than the configured period are pruned in batches (see docs/database.md); partition by month
-- if it ever reaches tens of millions of rows.
CREATE TABLE message_outbox (
    id                   uuid PRIMARY KEY,
    company_id           uuid         NOT NULL REFERENCES companies (id),
    branch_id            uuid,
    channel              varchar(8)   NOT NULL CHECK (channel IN ('sms', 'whatsapp', 'email', 'inapp')),
    to_address           varchar(190) NOT NULL,
    template_id          uuid,
    payload              jsonb        NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(payload) = 'object'),
    subject              varchar(200),
    body                 text,
    status               varchar(7)   NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'sent', 'failed', 'skipped')),
    attempts             smallint     NOT NULL DEFAULT 0 CHECK (attempts >= 0),
    scheduled_at         timestamptz  NOT NULL DEFAULT now(),
    sent_at              timestamptz,
    provider_message_id  varchar(120),
    error                varchar(500),
    related_type         varchar(40),
    related_id           uuid,
    dedupe_key           varchar(120),
    created_at           timestamptz  NOT NULL DEFAULT now(),
    updated_at           timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT message_outbox_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT message_outbox_template_fk FOREIGN KEY (company_id, template_id) REFERENCES message_templates (company_id, id) ON DELETE SET NULL (template_id),
    CONSTRAINT message_outbox_sent_chk CHECK (status <> 'sent' OR sent_at IS NOT NULL),
    CONSTRAINT message_outbox_related_chk CHECK ((related_type IS NULL) = (related_id IS NULL))
);
-- the sender job: due queued messages of every company, oldest first
CREATE INDEX message_outbox_due_idx ON message_outbox (scheduled_at) WHERE status = 'queued';
CREATE INDEX message_outbox_list_idx ON message_outbox (company_id, created_at DESC);
CREATE INDEX message_outbox_related_idx ON message_outbox (company_id, related_type, related_id) WHERE related_id IS NOT NULL;
CREATE UNIQUE INDEX message_outbox_dedupe_uq ON message_outbox (company_id, dedupe_key) WHERE dedupe_key IS NOT NULL;
CREATE INDEX message_outbox_branch_fk_idx ON message_outbox (company_id, branch_id) WHERE branch_id IS NOT NULL;
CREATE INDEX message_outbox_template_fk_idx ON message_outbox (company_id, template_id) WHERE template_id IS NOT NULL;
-- delivery-status webhooks look the provider id up
CREATE INDEX message_outbox_provider_idx ON message_outbox (provider_message_id) WHERE provider_message_id IS NOT NULL;

-- offset_days relative to the event date (negative = before: fee_due -3 = three days before the due date).
-- branch_id NULL = every branch. Channels in reminder_rule_channels (one row per channel, no array column).
CREATE TABLE reminder_rules (
    id            uuid PRIMARY KEY,
    company_id    uuid        NOT NULL REFERENCES companies (id),
    branch_id     uuid,
    event         varchar(16) NOT NULL
                  CHECK (event IN ('fee_due', 'fee_overdue', 'payment_received', 'class_start', 'birthday')),
    offset_days   smallint    NOT NULL DEFAULT 0 CHECK (offset_days BETWEEN -365 AND 365),
    template_key  varchar(60) NOT NULL CHECK (template_key ~ '^[a-z0-9_.]+$'),
    send_time     time(0)     NOT NULL DEFAULT '10:00',
    is_active     boolean     NOT NULL DEFAULT true,
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT reminder_rules_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT reminder_rules_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX reminder_rules_uq ON reminder_rules (company_id, COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid), event, offset_days);
CREATE INDEX reminder_rules_branch_fk_idx ON reminder_rules (company_id, branch_id) WHERE branch_id IS NOT NULL;

CREATE TABLE reminder_rule_channels (
    id                uuid PRIMARY KEY,
    company_id        uuid        NOT NULL,
    reminder_rule_id  uuid        NOT NULL,
    channel           varchar(8)  NOT NULL CHECK (channel IN ('sms', 'whatsapp', 'email', 'inapp')),
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT reminder_rule_channels_rule_fk FOREIGN KEY (company_id, reminder_rule_id) REFERENCES reminder_rules (company_id, id) ON DELETE CASCADE,
    CONSTRAINT reminder_rule_channels_uq UNIQUE (reminder_rule_id, channel)
);
CREATE INDEX reminder_rule_channels_rule_fk_idx ON reminder_rule_channels (company_id, reminder_rule_id);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['reminder_rule_channels', 'reminder_rules', 'message_outbox', 'message_templates'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
    }
};
