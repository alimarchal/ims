<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// users stays one global table (login by e-mail) with a bigint id; `uuid` is the public key used in URLs.
// company_id NULL = platform super admin.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE users
    ALTER COLUMN created_at TYPE timestamptz,
    ALTER COLUMN updated_at TYPE timestamptz,
    ALTER COLUMN email_verified_at TYPE timestamptz,
    ADD COLUMN uuid                 uuid        NOT NULL DEFAULT gen_random_uuid(),
    ADD COLUMN company_id           uuid        REFERENCES companies (id),
    ADD COLUMN default_branch_id    uuid,
    ADD COLUMN phone                varchar(30),
    ADD COLUMN is_active            boolean     NOT NULL DEFAULT true,
    ADD COLUMN locale               varchar(5)  NOT NULL DEFAULT 'en',
    ADD COLUMN account_type         varchar(20) NOT NULL DEFAULT 'staff',
    ADD COLUMN password_changed_at  timestamptz,
    ADD COLUMN last_login_at        timestamptz,
    ADD COLUMN two_factor_secret          text,
    ADD COLUMN two_factor_recovery_codes  text,
    ADD COLUMN two_factor_confirmed_at    timestamptz,
    ADD COLUMN deleted_at           timestamptz,
    ADD CONSTRAINT users_uuid_uq UNIQUE (uuid),
    ADD CONSTRAINT users_company_id_id_uq UNIQUE (company_id, id),
    ADD CONSTRAINT users_default_branch_fk FOREIGN KEY (company_id, default_branch_id) REFERENCES branches (company_id, id),
    ADD CONSTRAINT users_branch_requires_company_chk CHECK (default_branch_id IS NULL OR company_id IS NOT NULL),
    ADD CONSTRAINT users_locale_chk CHECK (locale IN ('en', 'ur')),
    ADD CONSTRAINT users_account_type_chk CHECK (account_type IN ('staff', 'teacher', 'student', 'guardian', 'platform'));
CREATE INDEX users_company_fk_idx ON users (company_id) WHERE deleted_at IS NULL;
CREATE INDEX users_default_branch_fk_idx ON users (company_id, default_branch_id) WHERE default_branch_id IS NOT NULL;

-- pin branch_user rows to the user's own company
ALTER TABLE branch_user
    ADD CONSTRAINT branch_user_user_fk FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE CASCADE;
CREATE INDEX branch_user_user_fk_idx ON branch_user (company_id, user_id);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE branch_user DROP CONSTRAINT IF EXISTS branch_user_user_fk;
DROP INDEX IF EXISTS branch_user_user_fk_idx;
ALTER TABLE users
    DROP CONSTRAINT IF EXISTS users_account_type_chk,
    DROP CONSTRAINT IF EXISTS users_locale_chk,
    DROP CONSTRAINT IF EXISTS users_branch_requires_company_chk,
    DROP CONSTRAINT IF EXISTS users_default_branch_fk,
    DROP CONSTRAINT IF EXISTS users_company_id_id_uq,
    DROP CONSTRAINT IF EXISTS users_uuid_uq,
    DROP COLUMN IF EXISTS deleted_at,
    DROP COLUMN IF EXISTS two_factor_confirmed_at,
    DROP COLUMN IF EXISTS two_factor_recovery_codes,
    DROP COLUMN IF EXISTS two_factor_secret,
    DROP COLUMN IF EXISTS last_login_at,
    DROP COLUMN IF EXISTS password_changed_at,
    DROP COLUMN IF EXISTS account_type,
    DROP COLUMN IF EXISTS locale,
    DROP COLUMN IF EXISTS is_active,
    DROP COLUMN IF EXISTS phone,
    DROP COLUMN IF EXISTS default_branch_id,
    DROP COLUMN IF EXISTS company_id,
    DROP COLUMN IF EXISTS uuid;
SQL);
    }
};
