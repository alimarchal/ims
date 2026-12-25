<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spatie permission tables, GLOBAL roles (no teams): roles are product-wide templates (owner, receptionist, ...); the tenant
// boundary is users.company_id + the scopes, not the role. bigint ids kept because the COA package shares these tables.
// The file name ends in `create_permission_tables.php` so the package installers never publish a duplicate.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        if (! Schema::hasTable('permissions')) {
            DB::unprepared(<<<'SQL'
CREATE TABLE permissions (
    id          bigserial PRIMARY KEY,
    name        varchar(125) NOT NULL,
    guard_name  varchar(25)  NOT NULL,
    created_at  timestamptz,
    updated_at  timestamptz,
    CONSTRAINT permissions_name_guard_name_unique UNIQUE (name, guard_name)
);
CREATE TABLE roles (
    id          bigserial PRIMARY KEY,
    name        varchar(125) NOT NULL,
    guard_name  varchar(25)  NOT NULL,
    created_at  timestamptz,
    updated_at  timestamptz,
    CONSTRAINT roles_name_guard_name_unique UNIQUE (name, guard_name)
);
CREATE TABLE model_has_permissions (
    permission_id  bigint       NOT NULL REFERENCES permissions (id) ON DELETE CASCADE,
    model_type     varchar(255) NOT NULL,
    model_id       bigint       NOT NULL,
    CONSTRAINT model_has_permissions_permission_model_type_primary PRIMARY KEY (permission_id, model_id, model_type)
);
CREATE INDEX model_has_permissions_model_id_model_type_index ON model_has_permissions (model_id, model_type);
CREATE TABLE model_has_roles (
    role_id     bigint       NOT NULL REFERENCES roles (id) ON DELETE CASCADE,
    model_type  varchar(255) NOT NULL,
    model_id    bigint       NOT NULL,
    CONSTRAINT model_has_roles_role_model_type_primary PRIMARY KEY (role_id, model_id, model_type)
);
CREATE INDEX model_has_roles_model_id_model_type_index ON model_has_roles (model_id, model_type);
CREATE TABLE role_has_permissions (
    permission_id  bigint NOT NULL REFERENCES permissions (id) ON DELETE CASCADE,
    role_id        bigint NOT NULL REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT role_has_permissions_permission_id_role_id_primary PRIMARY KEY (permission_id, role_id)
);
CREATE INDEX role_has_permissions_role_fk_idx ON role_has_permissions (role_id);
SQL);
        }

        // Per-user exceptions to the role grants. A deny always wins (User::hasPermissionTo).
        DB::unprepared(<<<'SQL'
CREATE TABLE user_permission_overrides (
    id             uuid PRIMARY KEY,
    company_id     uuid        REFERENCES companies (id) ON DELETE CASCADE,
    user_id        bigint      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    permission_id  bigint      NOT NULL REFERENCES permissions (id) ON DELETE CASCADE,
    effect         varchar(5)  NOT NULL,
    reason         varchar(255),
    granted_by     bigint      REFERENCES users (id) ON DELETE SET NULL,
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT user_permission_overrides_effect_chk CHECK (effect IN ('grant', 'deny')),
    CONSTRAINT user_permission_overrides_uq UNIQUE (user_id, permission_id)
);
CREATE INDEX user_permission_overrides_permission_fk_idx ON user_permission_overrides (permission_id);
CREATE INDEX user_permission_overrides_company_fk_idx ON user_permission_overrides (company_id);
CREATE INDEX user_permission_overrides_granted_by_fk_idx ON user_permission_overrides (granted_by) WHERE granted_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        foreach (['user_permission_overrides', 'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'] as $t) {
            DB::statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
    }
};
