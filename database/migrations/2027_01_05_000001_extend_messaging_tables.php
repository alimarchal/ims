<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Messaging module additions: delivery tracking + attachment on the outbox, webhook idempotency, AI usage counters.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE message_outbox
    ADD COLUMN template_key    varchar(60),
    ADD COLUMN attachment_path varchar(255),
    ADD COLUMN delivered_at    timestamptz,
    ADD COLUMN read_at         timestamptz,
    ADD COLUMN last_attempt_at timestamptz,
    ADD COLUMN created_by      bigint REFERENCES users (id) ON DELETE SET NULL,
    ADD CONSTRAINT message_outbox_related_type_chk CHECK (related_type IS NULL OR related_type IN ('student', 'guardian', 'user', 'announcement'));
CREATE INDEX message_outbox_status_idx ON message_outbox (company_id, status, created_at DESC);
CREATE INDEX message_outbox_created_by_fk_idx ON message_outbox (created_by) WHERE created_by IS NOT NULL;

-- every webhook delivery claims its key first, so provider retries / replays change nothing
CREATE TABLE messaging_webhook_events (
    event_key   char(64)    PRIMARY KEY,
    kind        varchar(12) NOT NULL,
    received_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX messaging_webhook_events_received_idx ON messaging_webhook_events (received_at);

-- AI budget: one counter row per company and day (no prompt text is stored)
CREATE TABLE ai_usage (
    company_id uuid        NOT NULL REFERENCES companies (id) ON DELETE CASCADE,
    day        date        NOT NULL,
    calls      integer     NOT NULL DEFAULT 0 CHECK (calls >= 0),
    chars_in   integer     NOT NULL DEFAULT 0 CHECK (chars_in >= 0),
    chars_out  integer     NOT NULL DEFAULT 0 CHECK (chars_out >= 0),
    updated_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, day)
);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS ai_usage;
DROP TABLE IF EXISTS messaging_webhook_events;
ALTER TABLE message_outbox DROP CONSTRAINT IF EXISTS message_outbox_related_type_chk,
    DROP COLUMN IF EXISTS template_key, DROP COLUMN IF EXISTS attachment_path, DROP COLUMN IF EXISTS delivered_at,
    DROP COLUMN IF EXISTS read_at, DROP COLUMN IF EXISTS last_attempt_at, DROP COLUMN IF EXISTS created_by;
SQL);
    }
};
