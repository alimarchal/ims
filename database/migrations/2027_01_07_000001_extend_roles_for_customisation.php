<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | Roles & permissions manager (owner: access/admin).
 |  - roles.company_id    NULL = global default role (owner, receptionist, ...); set = custom role of one institute.
 |  - roles.label_en/_ur, description: display data for custom roles (default roles keep their labels in PermissionCatalog).
 |  - roles.is_customized: an admin edited the grants in the UI; DefaultRoles::sync() then only ADDS permissions the manifests
 |    newly give to that role and never re-adds what the admin removed.
 |  - role_default_grants: the manifest grants a role has already been offered (role_id, permission_id). A grant in the
 |    manifests that is not in this table is "new" and is added even to customised roles; one that is here but missing from
 |    role_has_permissions was removed on purpose and stays removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE roles
    ADD COLUMN IF NOT EXISTS company_id    uuid REFERENCES companies (id) ON DELETE CASCADE,
    ADD COLUMN IF NOT EXISTS label_en      varchar(100),
    ADD COLUMN IF NOT EXISTS label_ur      varchar(100),
    ADD COLUMN IF NOT EXISTS description   varchar(255),
    ADD COLUMN IF NOT EXISTS is_customized boolean NOT NULL DEFAULT false;
CREATE INDEX IF NOT EXISTS roles_company_fk_idx ON roles (company_id) WHERE company_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS role_default_grants (
    role_id       bigint      NOT NULL REFERENCES roles (id) ON DELETE CASCADE,
    permission_id bigint      NOT NULL REFERENCES permissions (id) ON DELETE CASCADE,
    created_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT role_default_grants_pk PRIMARY KEY (role_id, permission_id)
);
CREATE INDEX IF NOT EXISTS role_default_grants_permission_fk_idx ON role_default_grants (permission_id);

-- existing installs: every current grant of a default role counts as already offered
INSERT INTO role_default_grants (role_id, permission_id)
SELECT rp.role_id, rp.permission_id FROM role_has_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.company_id IS NULL
ON CONFLICT DO NOTHING;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS role_default_grants;
DROP INDEX IF EXISTS roles_company_fk_idx;
ALTER TABLE roles DROP COLUMN IF EXISTS company_id, DROP COLUMN IF EXISTS label_en, DROP COLUMN IF EXISTS label_ur,
    DROP COLUMN IF EXISTS description, DROP COLUMN IF EXISTS is_customized;
SQL);
    }
};
