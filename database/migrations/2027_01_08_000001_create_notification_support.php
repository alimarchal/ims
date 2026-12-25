<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// In-app notifications: extends the Laravel `notifications` table (created with the platform tables) with the columns the UI filters and
// dedupes on, and adds per-user feedback preferences (sound, volume, quiet mode, reduced motion).
//   notifications.level       success|error|warning|info|urgent: drives icon, colour and the earcon (indexed with the user)
//   notifications.branch_id   branch the event belongs to (NULL = company-wide)
//   notifications.dedupe_key  one notification per (user, key): re-running a scan or replaying an event never repeats an alert
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE notifications
    ADD COLUMN level      varchar(7)   NOT NULL DEFAULT 'info',
    ADD COLUMN branch_id  uuid,
    ADD COLUMN dedupe_key varchar(120),
    ADD CONSTRAINT notifications_level_chk CHECK (level IN ('success', 'error', 'warning', 'info', 'urgent')),
    ADD CONSTRAINT notifications_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id) ON DELETE CASCADE;

-- list of one user, newest first (the bell, the page and the stream all read this index)
CREATE INDEX notifications_user_recent_idx ON notifications (notifiable_type, notifiable_id, created_at DESC);
-- unread badge: tiny partial index
CREATE INDEX notifications_user_unread_idx ON notifications (notifiable_type, notifiable_id) WHERE read_at IS NULL;
CREATE UNIQUE INDEX notifications_dedupe_uq ON notifications (notifiable_type, notifiable_id, dedupe_key) WHERE dedupe_key IS NOT NULL;
CREATE INDEX notifications_branch_fk_idx ON notifications (company_id, branch_id) WHERE branch_id IS NOT NULL;
CREATE INDEX notifications_prune_idx ON notifications (created_at);

-- one row per user, defaults apply when absent. Mirrored in localStorage (`ims.feedback`) so the first sound after a reload is correct.
CREATE TABLE user_notification_preferences (
    user_id         bigint PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    sound_enabled   boolean     NOT NULL DEFAULT true,
    volume          smallint    NOT NULL DEFAULT 70 CHECK (volume BETWEEN 0 AND 100),
    quiet_mode      boolean     NOT NULL DEFAULT false,
    reduced_motion  boolean     NOT NULL DEFAULT false,
    muted_levels    jsonb       NOT NULL DEFAULT '[]'::jsonb,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now()
);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS user_notification_preferences;
DROP INDEX IF EXISTS notifications_dedupe_uq, notifications_user_recent_idx, notifications_user_unread_idx, notifications_branch_fk_idx, notifications_prune_idx;
ALTER TABLE notifications DROP COLUMN IF EXISTS dedupe_key, DROP COLUMN IF EXISTS branch_id, DROP COLUMN IF EXISTS level;
SQL);
    }
};
