-- IMS tables for MariaDB and MySQL.
-- The PostgreSQL migrations up to 2027_04_09_000001 build the same tables. Triggers are in ims-mysql-triggers.sql.
-- *_flag and *_key are invisible helper columns: they stand in for PostgreSQL's partial and expression unique indexes.
-- CAST(.. AS binary) in a CHECK list: capital letters and trailing spaces count, as on PostgreSQL ('SMS' is not 'sms').

-- one row per lock name, see App\Support\Database\Sql::lock()
CREATE TABLE `app_locks` (
    `name` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `companies` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(150) NOT NULL,
    `short_name` varchar(40) NULL,
    `legal_name` varchar(200) NULL,
    `slug` varchar(80) NOT NULL,
    `ntn` varchar(30) NULL,
    `phone` varchar(30) NULL,
    `email` varchar(190) NULL,
    `website` varchar(190) NULL,
    `address` text NULL,
    `city` varchar(100) NULL,
    `country` char(2) NOT NULL DEFAULT 'PK',
    `currency` char(3) NOT NULL DEFAULT 'PKR',
    `timezone` varchar(64) NOT NULL DEFAULT 'Asia/Karachi',
    `locale` varchar(5) NOT NULL DEFAULT 'en',
    `logo_path` varchar(255) NULL,
    `accounting_company_id` bigint unsigned NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `deleted_at` datetime(6) NULL,
    `slug_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `deleted_at` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    PRIMARY KEY (`id`),
    CONSTRAINT `companies_locale_chk` CHECK ((CAST(`locale` AS binary) IN ('en', 'ur'))),
    UNIQUE KEY `companies_accounting_company_uq` (`accounting_company_id`),
    UNIQUE KEY `companies_slug_uq` (`slug`, `slug_flag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branches` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(20) NOT NULL,
    `name` varchar(150) NOT NULL,
    `phone` varchar(30) NULL,
    `email` varchar(190) NULL,
    `address` text NULL,
    `city` varchar(100) NULL,
    `is_main` tinyint(1) NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `accounting_branch_id` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `deleted_at` datetime(6) NULL,
    `code_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `deleted_at` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    `one_main_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_main` AND (`deleted_at` IS NULL) THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `branches_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    UNIQUE KEY `branches_accounting_branch_uq` (`accounting_branch_id`),
    UNIQUE KEY `branches_code_uq` (`company_id`, `code`, `code_flag`),
    KEY `branches_company_fk_idx` (`company_id`),
    UNIQUE KEY `branches_one_main_uq` (`company_id`, `one_main_flag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_user` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `user_id` bigint unsigned NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`user_id`, `branch_id`),
    KEY `branch_user_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `branch_user_user_fk_idx` (`company_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissions` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(125) NOT NULL,
    `guard_name` varchar(25) NOT NULL,
    `created_at` datetime(6) NULL,
    `updated_at` datetime(6) NULL,
    UNIQUE KEY `permissions_name_guard_name_unique` (`name`, `guard_name`),
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `roles` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(125) NOT NULL,
    `guard_name` varchar(25) NOT NULL,
    `created_at` datetime(6) NULL,
    `updated_at` datetime(6) NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `label_en` varchar(100) NULL,
    `label_ur` varchar(100) NULL,
    `description` varchar(255) NULL,
    `is_customized` tinyint(1) NOT NULL DEFAULT 0,
    UNIQUE KEY `roles_name_guard_name_unique` (`name`, `guard_name`),
    PRIMARY KEY (`id`),
    KEY `roles_company_fk_idx` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `model_has_permissions` (
    `permission_id` bigint unsigned NOT NULL,
    `model_type` varchar(255) NOT NULL,
    `model_id` bigint NOT NULL,
    PRIMARY KEY (`permission_id`, `model_id`, `model_type`),
    KEY `model_has_permissions_model_id_model_type_index` (`model_id`, `model_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `model_has_roles` (
    `role_id` bigint unsigned NOT NULL,
    `model_type` varchar(255) NOT NULL,
    `model_id` bigint NOT NULL,
    PRIMARY KEY (`role_id`, `model_id`, `model_type`),
    KEY `model_has_roles_model_id_model_type_index` (`model_id`, `model_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_has_permissions` (
    `permission_id` bigint unsigned NOT NULL,
    `role_id` bigint unsigned NOT NULL,
    PRIMARY KEY (`permission_id`, `role_id`),
    KEY `role_has_permissions_role_fk_idx` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_permission_overrides` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `user_id` bigint unsigned NOT NULL,
    `permission_id` bigint unsigned NOT NULL,
    `effect` varchar(5) NOT NULL,
    `reason` varchar(255) NULL,
    `granted_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `user_permission_overrides_uq` (`user_id`, `permission_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `user_permission_overrides_effect_chk` CHECK ((CAST(`effect` AS binary) IN ('grant', 'deny'))),
    KEY `user_permission_overrides_company_fk_idx` (`company_id`),
    KEY `user_permission_overrides_granted_by_fk_idx` (`granted_by`),
    KEY `user_permission_overrides_permission_fk_idx` (`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `activity_log` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `log_name` varchar(64) NULL,
    `description` text NOT NULL,
    `subject_type` varchar(255) NULL,
    `subject_id` varchar(64) NULL,
    `event` varchar(64) NULL,
    `causer_type` varchar(255) NULL,
    `causer_id` varchar(64) NULL,
    `properties` json NULL,
    `batch_uuid` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `ip_address` varchar(45) NULL,
    `created_at` datetime(6) NULL,
    `updated_at` datetime(6) NULL,
    PRIMARY KEY (`id`),
    KEY `activity_log_company_branch_idx` (`company_id`, `branch_id`, `id` DESC),
    KEY `activity_log_company_causer_idx` (`company_id`, `causer_id`, `id` DESC),
    KEY `activity_log_company_event_idx` (`company_id`, `event`, `id` DESC),
    KEY `activity_log_company_fk_idx` (`company_id`, `created_at` DESC),
    KEY `activity_log_company_id_desc_idx` (`company_id`, `id` DESC),
    KEY `activity_log_company_subject_idx` (`company_id`, `subject_type`, `id` DESC),
    KEY `activity_log_log_name_index` (`log_name`),
    KEY `causer` (`causer_type`, `causer_id`),
    KEY `subject` (`subject_type`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `settings` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `group` varchar(50) NOT NULL DEFAULT 'general',
    `key` varchar(100) NOT NULL,
    `value` json NOT NULL DEFAULT ('null'),
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `company_key_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `branch_id` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    PRIMARY KEY (`id`),
    KEY `settings_branch_fk_idx` (`company_id`, `branch_id`),
    UNIQUE KEY `settings_branch_key_uq` (`company_id`, `branch_id`, `key`),
    UNIQUE KEY `settings_company_key_uq` (`company_id`, `key`, `company_key_flag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `number_sequences` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `type` varchar(40) NOT NULL,
    `year` smallint NOT NULL DEFAULT 0,
    `next_value` bigint NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `branch_id_key` varchar(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (COALESCE(`branch_id`, '')) VIRTUAL INVISIBLE,
    PRIMARY KEY (`id`),
    CONSTRAINT `number_sequences_next_chk` CHECK ((`next_value` >= 1)),
    CONSTRAINT `number_sequences_year_chk` CHECK ((year >= 0)),
    KEY `number_sequences_branch_fk_idx` (`company_id`, `branch_id`),
    UNIQUE KEY `number_sequences_scope_uq` (`company_id`, `branch_id_key`, `type`, `year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `type` varchar(255) NOT NULL,
    `notifiable_type` varchar(255) NOT NULL,
    `notifiable_id` varchar(64) NOT NULL,
    `data` text NOT NULL,
    `read_at` datetime(6) NULL,
    `created_at` datetime(6) NULL,
    `updated_at` datetime(6) NULL,
    `level` varchar(7) NOT NULL DEFAULT 'info',
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `dedupe_key` varchar(120) NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `notifications_level_chk` CHECK ((CAST(`level` AS binary) IN ('success', 'error', 'warning', 'info', 'urgent'))),
    KEY `notifications_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `notifications_company_fk_idx` (`company_id`),
    UNIQUE KEY `notifications_dedupe_uq` (`notifiable_type`, `notifiable_id`, `dedupe_key`),
    KEY `notifications_notifiable_idx` (`notifiable_type`, `notifiable_id`, `read_at`),
    KEY `notifications_prune_idx` (`created_at`),
    KEY `notifications_user_recent_idx` (`notifiable_type`, `notifiable_id`, `created_at` DESC),
    KEY `notifications_user_unread_idx` (`notifiable_type`, `notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `personal_access_tokens` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `tokenable_type` varchar(255) NOT NULL,
    `tokenable_id` bigint NOT NULL,
    `name` text NOT NULL,
    `token` varchar(64) NOT NULL,
    `abilities` text NULL,
    `last_used_at` datetime(6) NULL,
    `expires_at` datetime(6) NULL,
    `created_at` datetime(6) NULL,
    `updated_at` datetime(6) NULL,
    UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
    PRIMARY KEY (`id`),
    KEY `personal_access_tokens_expires_at_index` (`expires_at`),
    KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`, `tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `districts` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(60) NOT NULL,
    `name_ur` varchar(60) NULL,
    `region` varchar(12) NOT NULL DEFAULT 'other',
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `districts_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `districts_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `districts_region_check` CHECK ((CAST(`region` AS binary) IN ('ajk', 'gb', 'ict', 'punjab', 'kp', 'sindh', 'balochistan', 'other'))),
    UNIQUE KEY `districts_name_uq` (`company_id`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `qualifications` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(80) NOT NULL,
    `name_ur` varchar(80) NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `qualifications_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `qualifications_name_check` CHECK ((TRIM(`name`) <> '')),
    UNIQUE KEY `qualifications_name_uq` (`company_id`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `phone_networks` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(20) NOT NULL,
    `name` varchar(40) NOT NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `name_ur` varchar(40) NULL,
    UNIQUE KEY `phone_networks_code_uq` (`company_id`, `code`),
    UNIQUE KEY `phone_networks_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `phone_networks_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z][a-z0-9_]*$'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `blood_groups` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(3) NOT NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    UNIQUE KEY `blood_groups_code_uq` (`company_id`, `code`),
    UNIQUE KEY `blood_groups_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `blood_groups_code_check` CHECK ((CAST(`code` AS binary) IN ('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_statuses` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(20) NOT NULL,
    `label_en` varchar(40) NOT NULL,
    `label_ur` varchar(40) NULL,
    `color` varchar(10) NOT NULL DEFAULT 'gray',
    `is_system` tinyint(1) NOT NULL DEFAULT 0,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `student_statuses_code_uq` (`company_id`, `code`),
    UNIQUE KEY `student_statuses_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `student_statuses_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z][a-z0-9_]*$')),
    CONSTRAINT `student_statuses_color_check` CHECK ((CAST(`color` AS binary) IN ('gray', 'blue', 'green', 'amber', 'red', 'purple', 'teal')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lookups` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `type` varchar(24) NOT NULL,
    `code` varchar(30) NOT NULL,
    `label_en` varchar(80) NOT NULL,
    `label_ur` varchar(80) NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `is_system` tinyint(1) NOT NULL DEFAULT 0,
    `is_required` tinyint(1) NOT NULL DEFAULT 0,
    UNIQUE KEY `lookups_code_uq` (`company_id`, `type`, `code`),
    UNIQUE KEY `lookups_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `lookups_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z][a-z0-9_]*$')),
    CONSTRAINT `lookups_type_check` CHECK ((CAST(`type` AS binary) IN ('admission_type', 'computer_knowledge', 'referral_source', 'concession_reason', 'certification_required', 'document_type')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `students` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `admission_no` varchar(30) NOT NULL,
    `first_name` varchar(60) NOT NULL,
    `last_name` varchar(60) NULL,
    `gender` varchar(6) NOT NULL,
    `dob` date NULL,
    `cnic` char(13) NULL,
    `qualification_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `district_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `address` varchar(255) NULL,
    `blood_group_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `status_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `admitted_on` date NOT NULL,
    `referral_source_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `admission_type_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `computer_knowledge_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `deleted_at` datetime(6) NULL,
    `certification_required_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `cnic_flag` tinyint GENERATED ALWAYS AS (CASE WHEN (`deleted_at` IS NULL) THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `students_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `students_cnic_check` CHECK ((`cnic` REGEXP '(?-i)^[0-9]{13}$')),
    CONSTRAINT `students_dob_check` CHECK ((`dob` > '1900-01-01')),
    CONSTRAINT `students_dob_chk` CHECK (((`dob` IS NULL) OR (`dob` < `admitted_on`))),
    CONSTRAINT `students_first_name_check` CHECK ((TRIM(`first_name`) <> '')),
    CONSTRAINT `students_gender_check` CHECK ((CAST(`gender` AS binary) IN ('male', 'female', 'other'))),
    KEY `students_admission_no_prefix_idx` (`company_id`, `admission_no`),
    UNIQUE KEY `students_admission_no_uq` (`company_id`, `admission_no`),
    KEY `students_admission_type_fk_idx` (`company_id`, `admission_type_id`),
    KEY `students_blood_group_fk_idx` (`company_id`, `blood_group_id`),
    KEY `students_branch_list_idx` (`company_id`, `branch_id`, `admitted_on` DESC, `id` DESC),
    KEY `students_certification_required_fk_idx` (`company_id`, `certification_required_id`),
    UNIQUE KEY `students_cnic_uq` (`company_id`, `cnic`, `cnic_flag`),
    KEY `students_company_list_idx` (`company_id`, `admitted_on` DESC, `id` DESC),
    KEY `students_computer_knowledge_fk_idx` (`company_id`, `computer_knowledge_id`),
    KEY `students_created_by_fk_idx` (`created_by`),
    KEY `students_district_fk_idx` (`company_id`, `district_id`),
    KEY `students_name_prefix_idx` (`company_id`, `first_name`),
    KEY `students_qualification_fk_idx` (`company_id`, `qualification_id`),
    KEY `students_referral_source_fk_idx` (`company_id`, `referral_source_id`),
    KEY `students_status_fk_idx` (`company_id`, `status_id`, `branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `guardians` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(120) NOT NULL,
    `cnic` char(13) NULL,
    `occupation` varchar(80) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `guardians_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `guardians_cnic_check` CHECK ((`cnic` REGEXP '(?-i)^[0-9]{13}$')),
    CONSTRAINT `guardians_name_check` CHECK ((TRIM(`name`) <> '')),
    UNIQUE KEY `guardians_cnic_uq` (`company_id`, `cnic`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_guardians` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `guardian_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `relationship` varchar(8) NOT NULL,
    `is_primary` tinyint(1) NOT NULL DEFAULT 0,
    `is_emergency` tinyint(1) NOT NULL DEFAULT 0,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `one_primary_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_primary` THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `student_guardians_pair_uq` (`student_id`, `guardian_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `student_guardians_relationship_check` CHECK ((CAST(`relationship` AS binary) IN ('father', 'mother', 'husband', 'wife', 'brother', 'sister', 'uncle', 'guardian', 'other'))),
    KEY `student_guardians_guardian_fk_idx` (`company_id`, `guardian_id`),
    UNIQUE KEY `student_guardians_one_primary_uq` (`student_id`, `one_primary_flag`),
    KEY `student_guardians_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contact_points` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `guardian_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `user_id` bigint unsigned NULL,
    `kind` varchar(8) NOT NULL,
    `value` varchar(120) NOT NULL,
    `phone_network_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `label` varchar(30) NULL,
    `is_primary` tinyint(1) NOT NULL DEFAULT 0,
    `sms_opt_in` tinyint(1) NOT NULL DEFAULT 0,
    `whatsapp_opt_in` tinyint(1) NOT NULL DEFAULT 0,
    `email_opt_in` tinyint(1) NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `guardian_primary_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_primary` THEN 1 END) VIRTUAL INVISIBLE,
    `student_primary_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_primary` THEN 1 END) VIRTUAL INVISIBLE,
    `user_primary_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_primary` THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `contact_points_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `contact_points_email_channel_chk` CHECK (((`kind` = 'email') OR (NOT `email_opt_in`))),
    CONSTRAINT `contact_points_kind_check` CHECK ((CAST(`kind` AS binary) IN ('mobile', 'landline', 'email'))),
    CONSTRAINT `contact_points_one_owner_chk` CHECK ((((`student_id` IS NOT NULL) + (`guardian_id` IS NOT NULL) + (`user_id` IS NOT NULL)) = 1)),
    CONSTRAINT `contact_points_phone_channels_chk` CHECK (((`kind` = 'mobile') OR ((`phone_network_id` IS NULL) AND (NOT `sms_opt_in`) AND (NOT `whatsapp_opt_in`)))),
    CONSTRAINT `contact_points_value_chk` CHECK ((((`kind` = 'email') AND (`value` = lower(`value`) COLLATE utf8mb4_bin) AND (`value` REGEXP '(?-i)^[^@[:space:]]+@[^@[:space:]]+[.][^@[:space:]]+$')) OR ((`kind` <> 'email') AND (`value` REGEXP '(?-i)^[+][1-9][0-9]{7,14}$')))),
    KEY `contact_points_guardian_fk_idx` (`company_id`, `guardian_id`),
    UNIQUE KEY `contact_points_guardian_primary_uq` (`guardian_id`, `kind`, `guardian_primary_flag`),
    UNIQUE KEY `contact_points_guardian_value_uq` (`guardian_id`, `value`),
    KEY `contact_points_network_fk_idx` (`company_id`, `phone_network_id`),
    KEY `contact_points_student_fk_idx` (`company_id`, `student_id`),
    UNIQUE KEY `contact_points_student_primary_uq` (`student_id`, `kind`, `student_primary_flag`),
    UNIQUE KEY `contact_points_student_value_uq` (`student_id`, `value`),
    KEY `contact_points_user_fk_idx` (`company_id`, `user_id`),
    UNIQUE KEY `contact_points_user_primary_uq` (`user_id`, `kind`, `user_primary_flag`),
    UNIQUE KEY `contact_points_user_value_uq` (`user_id`, `value`),
    KEY `contact_points_value_idx` (`company_id`, `value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_documents` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(30) NOT NULL,
    `disk` varchar(20) NOT NULL DEFAULT 'private',
    `path` varchar(255) NOT NULL,
    `mime` varchar(80) NOT NULL,
    `size_bytes` int NOT NULL,
    `taken_at` datetime(6) NULL,
    `uploaded_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `student_documents_path_uq` (`disk`, `path`),
    PRIMARY KEY (`id`),
    CONSTRAINT `student_documents_kind_check` CHECK ((`kind` REGEXP '(?-i)^[a-z][a-z0-9_]*$')),
    CONSTRAINT `student_documents_mime_check` CHECK ((`mime` REGEXP '(?-i)^[a-z]+/[a-z0-9.+-]+$')),
    CONSTRAINT `student_documents_size_bytes_check` CHECK (((`size_bytes` >= 1) AND (`size_bytes` <= 26214400))),
    KEY `student_documents_student_fk_idx` (`company_id`, `student_id`, `kind`, `created_at` DESC),
    KEY `student_documents_uploaded_by_fk_idx` (`uploaded_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_notes` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `body` text NOT NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `student_notes_body_check` CHECK (((CHAR_LENGTH(TRIM(`body`)) >= 1) AND (CHAR_LENGTH(TRIM(`body`)) <= 5000))),
    KEY `student_notes_created_by_fk_idx` (`created_by`),
    KEY `student_notes_student_fk_idx` (`company_id`, `student_id`, `created_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_status_history` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `status_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `changed_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `reason` varchar(255) NULL,
    `changed_by` bigint unsigned NULL,
    PRIMARY KEY (`id`),
    KEY `student_status_history_changed_by_fk_idx` (`changed_by`),
    KEY `student_status_history_status_fk_idx` (`company_id`, `status_id`),
    KEY `student_status_history_student_fk_idx` (`company_id`, `student_id`, `changed_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_transfers` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `from_branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `to_branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `effective_on` date NOT NULL,
    `reason` varchar(255) NOT NULL,
    `requested_by` bigint unsigned NULL,
    `approved_by` bigint unsigned NULL,
    `approved_at` datetime(6) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `student_transfers_approval_chk` CHECK (((`approved_by` IS NULL) = (`approved_at` IS NULL))),
    CONSTRAINT `student_transfers_branches_chk` CHECK ((`from_branch_id` <> `to_branch_id`)),
    CONSTRAINT `student_transfers_reason_check` CHECK ((TRIM(`reason`) <> '')),
    KEY `student_transfers_approved_by_fk_idx` (`approved_by`),
    KEY `student_transfers_from_fk_idx` (`company_id`, `from_branch_id`, `effective_on` DESC),
    KEY `student_transfers_requested_by_fk_idx` (`requested_by`),
    KEY `student_transfers_student_fk_idx` (`company_id`, `student_id`, `effective_on` DESC),
    KEY `student_transfers_to_fk_idx` (`company_id`, `to_branch_id`, `effective_on` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `courses` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(20) NOT NULL,
    `name` varchar(120) NOT NULL,
    `name_ur` varchar(120) NULL,
    `credit_hours` smallint NOT NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `category` varchar(16) NOT NULL DEFAULT 'computer',
    `duration_value` smallint NULL,
    `duration_unit` varchar(6) NULL,
    `hours_per_day` decimal(3,1) NULL,
    `room_kind` varchar(16) NULL,
    `nvqf_level` smallint NULL,
    `software_version` varchar(80) NULL,
    `is_demo` tinyint(1) NOT NULL DEFAULT 0,
    UNIQUE KEY `courses_code_uq` (`company_id`, `code`),
    UNIQUE KEY `courses_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `courses_category_check` CHECK ((CAST(`category` AS binary) IN ('computer', 'design', 'programming', 'office', 'language', 'exam_prep', 'vocational', 'other'))),
    CONSTRAINT `courses_code_check` CHECK ((`code` REGEXP '(?-i)^[A-Z0-9][A-Z0-9-]*$')),
    CONSTRAINT `courses_credit_hours_check` CHECK (((`credit_hours` >= 1) AND (`credit_hours` <= 2000))),
    CONSTRAINT `courses_duration_chk` CHECK ((((`duration_value` IS NULL) = (`duration_unit` IS NULL)) AND ((`duration_value` IS NULL) OR ((`duration_value` >= 1) AND (`duration_value` <= 400))))),
    CONSTRAINT `courses_duration_unit_check` CHECK ((CAST(`duration_unit` AS binary) IN ('days', 'weeks', 'months'))),
    CONSTRAINT `courses_hours_per_day_check` CHECK (((`hours_per_day` > 0) AND (`hours_per_day` <= 12))),
    CONSTRAINT `courses_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `courses_nvqf_level_check` CHECK (((`nvqf_level` >= 1) AND (`nvqf_level` <= 8))),
    CONSTRAINT `courses_room_kind_check` CHECK ((CAST(`room_kind` AS binary) IN ('lab', 'classroom', 'computer_lab', 'design_lab', 'english_room', 'workshop', 'seminar'))),
    KEY `courses_category_idx` (`company_id`, `category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `programs` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(20) NOT NULL,
    `name` varchar(120) NOT NULL,
    `name_ur` varchar(120) NULL,
    `kind` varchar(12) NOT NULL,
    `duration_months` smallint NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `category` varchar(16) NOT NULL DEFAULT 'computer',
    `billing_mode` varchar(10) NOT NULL DEFAULT 'per_course',
    `nvqf_level` smallint NULL,
    `note` varchar(255) NULL,
    `is_demo` tinyint(1) NOT NULL DEFAULT 0,
    `course_mode` varchar(10) NOT NULL DEFAULT 'sequential',
    UNIQUE KEY `programs_code_uq` (`company_id`, `code`),
    UNIQUE KEY `programs_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `programs_billing_mode_check` CHECK ((CAST(`billing_mode` AS binary) IN ('per_course', 'single'))),
    CONSTRAINT `programs_category_check` CHECK ((CAST(`category` AS binary) IN ('computer', 'design', 'programming', 'office', 'language', 'exam_prep', 'vocational', 'other'))),
    CONSTRAINT `programs_code_check` CHECK ((`code` REGEXP '(?-i)^[A-Z0-9][A-Z0-9-]*$')),
    CONSTRAINT `programs_course_mode_check` CHECK ((CAST(`course_mode` AS binary) IN ('sequential', 'parallel'))),
    CONSTRAINT `programs_duration_months_check` CHECK (((`duration_months` >= 1) AND (`duration_months` <= 60))),
    CONSTRAINT `programs_kind_check` CHECK ((CAST(`kind` AS binary) IN ('diploma', 'short_course', 'special', 'certificate'))),
    CONSTRAINT `programs_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `programs_nvqf_level_check` CHECK (((`nvqf_level` >= 1) AND (`nvqf_level` <= 8))),
    KEY `programs_category_idx` (`company_id`, `category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `program_courses` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `sequence` smallint NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `elective_group_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `duration_value` smallint NULL,
    `duration_unit` varchar(6) NULL,
    UNIQUE KEY `program_courses_course_uq` (`program_id`, `course_id`),
    UNIQUE KEY `program_courses_sequence_uq` (`program_id`, `sequence`),
    PRIMARY KEY (`id`),
    CONSTRAINT `program_courses_duration_chk` CHECK ((((`duration_value` IS NULL) = (`duration_unit` IS NULL)) AND ((`duration_value` IS NULL) OR ((`duration_value` >= 1) AND (`duration_value` <= 400))))),
    CONSTRAINT `program_courses_duration_unit_check` CHECK ((CAST(`duration_unit` AS binary) IN ('days', 'weeks', 'months'))),
    CONSTRAINT `program_courses_sequence_check` CHECK ((`sequence` > 0)),
    KEY `program_courses_course_fk_idx` (`company_id`, `course_id`),
    KEY `program_courses_elective_group_fk_idx` (`company_id`, `elective_group_id`),
    KEY `program_courses_program_fk_idx` (`company_id`, `program_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pace_plans` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(20) NOT NULL,
    `name` varchar(60) NOT NULL,
    `name_ur` varchar(60) NULL,
    `hours_per_day` decimal(3,1) NOT NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `pace_plans_code_uq` (`company_id`, `code`),
    UNIQUE KEY `pace_plans_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `pace_plans_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z][a-z0-9_]*$')),
    CONSTRAINT `pace_plans_hours_per_day_check` CHECK (((`hours_per_day` > 0) AND (`hours_per_day` <= 12)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rooms` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(60) NOT NULL,
    `kind` varchar(16) NOT NULL DEFAULT 'lab',
    `capacity` smallint NOT NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `equipment_notes` varchar(500) NULL,
    UNIQUE KEY `rooms_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `rooms_capacity_check` CHECK (((`capacity` >= 1) AND (`capacity` <= 500))),
    CONSTRAINT `rooms_kind_check` CHECK ((CAST(`kind` AS binary) IN ('lab', 'classroom', 'computer_lab', 'design_lab', 'english_room', 'workshop', 'seminar'))),
    CONSTRAINT `rooms_name_check` CHECK ((TRIM(`name`) <> '')),
    UNIQUE KEY `rooms_name_uq` (`company_id`, `branch_id`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `time_slots` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `label` varchar(30) NOT NULL,
    `starts_at` time NOT NULL,
    `ends_at` time NOT NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `time_slots_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `time_slots_range_chk` CHECK ((`ends_at` > `starts_at`)),
    KEY `time_slots_branch_fk_idx` (`company_id`, `branch_id`, `starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `holidays` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `date` date NOT NULL,
    `name` varchar(120) NOT NULL,
    `name_ur` varchar(120) NULL,
    `kind` varchar(9) NOT NULL DEFAULT 'public',
    `is_closed` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `branch_id_key` varchar(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (COALESCE(`branch_id`, '')) VIRTUAL INVISIBLE,
    UNIQUE KEY `holidays_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `holidays_kind_check` CHECK ((CAST(`kind` AS binary) IN ('public', 'religious', 'custom'))),
    CONSTRAINT `holidays_name_check` CHECK ((TRIM(`name`) <> '')),
    KEY `holidays_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `holidays_date_idx` (`company_id`, `date`),
    UNIQUE KEY `holidays_day_uq` (`company_id`, `branch_id_key`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assessment_components` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(10) NOT NULL,
    `name` varchar(60) NOT NULL,
    `name_ur` varchar(60) NULL,
    `max_marks` decimal(5,2) NOT NULL DEFAULT 100,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `assessment_components_code_uq` (`company_id`, `code`),
    UNIQUE KEY `assessment_components_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `assessment_components_code_check` CHECK ((CAST(`code` AS binary) IN ('theory', 'practical', 'viva', 'assignment', 'attendance', 'other'))),
    CONSTRAINT `assessment_components_max_marks_check` CHECK ((`max_marks` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollments` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `pace_plan_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrolled_on` date NOT NULL,
    `joining_date` date NOT NULL,
    `status` varchar(11) NOT NULL DEFAULT 'active',
    `teacher_id` bigint unsigned NULL,
    `price_locked_as_of` date NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `status_changed_at` datetime(6) NULL,
    `expected_return_on` date NULL,
    `one_open_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `status` IN ('active', 'frozen', 'inactive') THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `enrollments_company_id_id_student_uq` (`company_id`, `id`, `student_id`),
    UNIQUE KEY `enrollments_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `enrollments_status_check` CHECK ((CAST(`status` AS binary) IN ('active', 'completed', 'dropped', 'frozen', 'transferred', 'inactive'))),
    KEY `enrollments_branch_list_idx` (`company_id`, `branch_id`, `status`, `enrolled_on` DESC),
    KEY `enrollments_created_by_fk_idx` (`created_by`),
    UNIQUE KEY `enrollments_one_open_uq` (`student_id`, `program_id`, `one_open_flag`),
    KEY `enrollments_pace_plan_fk_idx` (`company_id`, `pace_plan_id`),
    KEY `enrollments_program_fk_idx` (`company_id`, `program_id`, `enrolled_on`),
    KEY `enrollments_student_fk_idx` (`company_id`, `student_id`, `enrolled_on` DESC),
    KEY `enrollments_teacher_fk_idx` (`company_id`, `teacher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment_items` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `sequence` smallint NOT NULL,
    `room_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `slot_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `slot_count` smallint NOT NULL DEFAULT 1,
    `teacher_id` bigint unsigned NULL,
    `starts_on` date NOT NULL,
    `ends_on` date NOT NULL,
    `status` varchar(7) NOT NULL DEFAULT 'planned',
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `slot_ids` json NULL,
    `planned_from` date NULL,
    `length_value` smallint NULL,
    `length_unit` varchar(6) NULL,
    UNIQUE KEY `enrollment_items_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `enrollment_items_sequence_uq` (`enrollment_id`, `sequence`),
    PRIMARY KEY (`id`),
    CONSTRAINT `enrollment_items_dates_chk` CHECK ((`ends_on` >= `starts_on`)),
    CONSTRAINT `enrollment_items_length_chk` CHECK (((`length_value` IS NULL) = (`length_unit` IS NULL))),
    CONSTRAINT `enrollment_items_length_unit_check` CHECK ((CAST(`length_unit` AS binary) IN ('days', 'weeks', 'months'))),
    CONSTRAINT `enrollment_items_length_value_check` CHECK ((`length_value` > 0)),
    CONSTRAINT `enrollment_items_seat_chk` CHECK (((`room_id` IS NULL) = (`slot_id` IS NULL))),
    CONSTRAINT `enrollment_items_sequence_check` CHECK ((`sequence` > 0)),
    CONSTRAINT `enrollment_items_slot_count_check` CHECK (((`slot_count` >= 1) AND (`slot_count` <= 12))),
    CONSTRAINT `enrollment_items_slot_ids_chk` CHECK ((CASE WHEN (`slot_ids` IS NULL) THEN true WHEN ((`slot_id` IS NULL) OR (JSON_TYPE(`slot_ids`) <> 'ARRAY')) THEN false ELSE ((JSON_LENGTH(`slot_ids`) = `slot_count`) AND (JSON_UNQUOTE(JSON_EXTRACT(`slot_ids`, '$[0]')) = `slot_id`)) END) = 1),
    CONSTRAINT `enrollment_items_status_check` CHECK ((CAST(`status` AS binary) IN ('planned', 'running', 'done', 'skipped', 'paused'))),
    KEY `enrollment_items_course_fk_idx` (`company_id`, `course_id`, `starts_on`),
    KEY `enrollment_items_enrollment_fk_idx` (`company_id`, `enrollment_id`),
    KEY `enrollment_items_room_fk_idx` (`company_id`, `room_id`),
    KEY `enrollment_items_slot_fk_idx` (`company_id`, `slot_id`),
    KEY `enrollment_items_teacher_fk_idx` (`company_id`, `teacher_id`, `starts_on`),
    KEY `enrollment_items_upcoming_idx` (`company_id`, `starts_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment_marks` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_item_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `component_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `obtained` decimal(5,2) NOT NULL,
    `max_marks` decimal(5,2) NOT NULL,
    `entered_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `remarks` varchar(255) NULL,
    UNIQUE KEY `enrollment_marks_item_component_uq` (`enrollment_item_id`, `component_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `enrollment_marks_max_marks_check` CHECK ((`max_marks` > 0)),
    CONSTRAINT `enrollment_marks_range_chk` CHECK (((`obtained` >= 0) AND (`obtained` <= `max_marks`))),
    KEY `enrollment_marks_component_fk_idx` (`company_id`, `component_id`),
    KEY `enrollment_marks_entered_by_fk_idx` (`entered_by`),
    KEY `enrollment_marks_item_fk_idx` (`company_id`, `enrollment_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attendance` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_item_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `date` date NOT NULL,
    `status` varchar(7) NOT NULL,
    `marked_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `attendance_item_date_uq` (`enrollment_item_id`, `date`),
    PRIMARY KEY (`id`),
    CONSTRAINT `attendance_status_check` CHECK ((CAST(`status` AS binary) IN ('present', 'absent', 'late', 'leave'))),
    KEY `attendance_item_fk_idx` (`company_id`, `enrollment_item_id`),
    KEY `attendance_marked_by_fk_idx` (`marked_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_types` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(30) NOT NULL,
    `name` varchar(80) NOT NULL,
    `name_ur` varchar(80) NULL,
    `kind` varchar(12) NOT NULL,
    `income_account_role` varchar(60) NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `fee_types_code_uq` (`company_id`, `code`),
    UNIQUE KEY `fee_types_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `fee_types_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z][a-z0-9_]*$')),
    CONSTRAINT `fee_types_kind_check` CHECK ((CAST(`kind` AS binary) IN ('registration', 'tuition', 'diploma', 'exam', 'material', 'fine', 'other'))),
    CONSTRAINT `fee_types_name_check` CHECK ((TRIM(`name`) <> ''))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_rates` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `fee_type_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `pace_plan_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `amount` decimal(14,2) NOT NULL,
    `effective_from` date NOT NULL,
    `effective_to` date NULL,
    `reason` varchar(255) NULL,
    `fee_revision_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `fee_rates_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `fee_rates_amount_check` CHECK ((`amount` >= 0)),
    CONSTRAINT `fee_rates_period_chk` CHECK (((`effective_to` IS NULL) OR (`effective_to` >= `effective_from`))),
    CONSTRAINT `fee_rates_scope_chk` CHECK (((`course_id` IS NULL) OR (`program_id` IS NULL))),
    KEY `fee_rates_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `fee_rates_course_fk_idx` (`company_id`, `course_id`),
    KEY `fee_rates_created_by_fk_idx` (`created_by`),
    KEY `fee_rates_fee_revision_fk_idx` (`company_id`, `fee_revision_id`),
    KEY `fee_rates_fee_type_fk_idx` (`company_id`, `fee_type_id`, `effective_from` DESC),
    KEY `fee_rates_pace_plan_fk_idx` (`company_id`, `pace_plan_id`),
    KEY `fee_rates_program_fk_idx` (`company_id`, `program_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `discount_schemes` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(30) NOT NULL,
    `name` varchar(80) NOT NULL,
    `type` varchar(7) NOT NULL,
    `value` decimal(12,2) NOT NULL,
    `valid_from` date NULL,
    `valid_to` date NULL,
    `coupon_code` varchar(30) NULL,
    `max_redemptions` int NULL,
    `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `discount_schemes_code_uq` (`company_id`, `code`),
    UNIQUE KEY `discount_schemes_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `discount_schemes_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z][a-z0-9_]*$')),
    CONSTRAINT `discount_schemes_coupon_code_check` CHECK (((`coupon_code` = upper(`coupon_code`) COLLATE utf8mb4_bin) AND (`coupon_code` REGEXP '(?-i)^[A-Z0-9-]{3,30}$'))),
    CONSTRAINT `discount_schemes_max_redemptions_check` CHECK ((`max_redemptions` > 0)),
    CONSTRAINT `discount_schemes_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `discount_schemes_percent_chk` CHECK (((`type` <> 'percent') OR (`value` <= 100))),
    CONSTRAINT `discount_schemes_period_chk` CHECK (((`valid_to` IS NULL) OR (`valid_from` IS NULL) OR (`valid_to` >= `valid_from`))),
    CONSTRAINT `discount_schemes_type_check` CHECK ((CAST(`type` AS binary) IN ('percent', 'flat'))),
    CONSTRAINT `discount_schemes_value_check` CHECK ((`value` > 0)),
    UNIQUE KEY `discount_schemes_coupon_uq` (`company_id`, `coupon_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `discount_scheme_fee_kinds` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `discount_scheme_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `fee_kind` varchar(12) NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `discount_scheme_fee_kinds_uq` (`discount_scheme_id`, `fee_kind`),
    PRIMARY KEY (`id`),
    CONSTRAINT `discount_scheme_fee_kinds_fee_kind_check` CHECK ((CAST(`fee_kind` AS binary) IN ('registration', 'tuition', 'diploma', 'exam', 'material', 'fine', 'other'))),
    KEY `discount_scheme_fee_kinds_scheme_fk_idx` (`company_id`, `discount_scheme_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment_discounts` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `discount_scheme_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `type` varchar(7) NOT NULL,
    `value` decimal(12,2) NOT NULL,
    `concession_reason_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `note` varchar(255) NULL,
    `requested_by` bigint unsigned NULL,
    `approved_by` bigint unsigned NULL,
    `approved_at` datetime(6) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `manual_scope` varchar(6) NULL,
    `manual_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `discount_scheme_id` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `enrollment_discounts_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `enrollment_discounts_uq` (`enrollment_id`, `discount_scheme_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `enrollment_discounts_approval_chk` CHECK (((`approved_by` IS NULL) = (`approved_at` IS NULL))),
    CONSTRAINT `enrollment_discounts_manual_chk` CHECK (((`discount_scheme_id` IS NULL) = (`manual_scope` IS NOT NULL))),
    CONSTRAINT `enrollment_discounts_manual_scope_check` CHECK ((CAST(`manual_scope` AS binary) IN ('course', 'plan'))),
    CONSTRAINT `enrollment_discounts_percent_chk` CHECK (((`type` <> 'percent') OR (`value` <= 100))),
    CONSTRAINT `enrollment_discounts_type_check` CHECK ((CAST(`type` AS binary) IN ('percent', 'flat'))),
    CONSTRAINT `enrollment_discounts_value_check` CHECK ((`value` > 0)),
    KEY `enrollment_discounts_approved_by_fk_idx` (`approved_by`),
    KEY `enrollment_discounts_enrollment_fk_idx` (`company_id`, `enrollment_id`),
    UNIQUE KEY `enrollment_discounts_manual_uq` (`enrollment_id`, `manual_flag`),
    KEY `enrollment_discounts_pending_idx` (`company_id`, `created_at`),
    KEY `enrollment_discounts_reason_fk_idx` (`company_id`, `concession_reason_id`),
    KEY `enrollment_discounts_requested_by_fk_idx` (`requested_by`),
    KEY `enrollment_discounts_scheme_fk_idx` (`company_id`, `discount_scheme_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `late_fee_rules` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `fee_type_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `grace_days` smallint NOT NULL DEFAULT 0,
    `type` varchar(7) NOT NULL,
    `value` decimal(12,2) NOT NULL,
    `cap` decimal(14,2) NULL,
    `effective_from` date NOT NULL,
    `effective_to` date NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `late_fee_rules_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `late_fee_rules_cap_check` CHECK ((`cap` > 0)),
    CONSTRAINT `late_fee_rules_grace_days_check` CHECK (((`grace_days` >= 0) AND (`grace_days` <= 365))),
    CONSTRAINT `late_fee_rules_percent_chk` CHECK (((`type` <> 'percent') OR (`value` <= 100))),
    CONSTRAINT `late_fee_rules_period_chk` CHECK (((`effective_to` IS NULL) OR (`effective_to` >= `effective_from`))),
    CONSTRAINT `late_fee_rules_type_check` CHECK ((CAST(`type` AS binary) IN ('percent', 'flat'))),
    CONSTRAINT `late_fee_rules_value_check` CHECK ((`value` > 0)),
    KEY `late_fee_rules_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `late_fee_rules_created_by_fk_idx` (`created_by`),
    KEY `late_fee_rules_fee_type_fk_idx` (`company_id`, `fee_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoices` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `number` varchar(30) NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `issue_date` date NOT NULL,
    `due_date` date NOT NULL,
    `status` varchar(9) NOT NULL DEFAULT 'scheduled',
    `subtotal` decimal(14,2) NOT NULL DEFAULT 0,
    `discount_total` decimal(14,2) NOT NULL DEFAULT 0,
    `fine_total` decimal(14,2) NOT NULL DEFAULT 0,
    `total` decimal(14,2) GENERATED ALWAYS AS (((`subtotal` - `discount_total`) + `fine_total`)) STORED,
    `paid_amount` decimal(14,2) NOT NULL DEFAULT 0,
    `balance` decimal(14,2) GENERATED ALWAYS AS ((((`subtotal` - `discount_total`) + `fine_total`) - `paid_amount`)) STORED,
    `voided_at` datetime(6) NULL,
    `voided_by` bigint unsigned NULL,
    `void_reason` varchar(255) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `held_at` datetime(6) NULL,
    `held_reason` varchar(255) NULL,
    `due_anchor` date NULL,
    `due_offset` smallint NULL DEFAULT 0,
    `due_late_since` date NULL,
    UNIQUE KEY `invoices_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `invoices_dates_chk` CHECK ((`due_date` >= `issue_date`)),
    CONSTRAINT `invoices_discount_chk` CHECK ((`discount_total` <= (`subtotal` + `fine_total`))),
    CONSTRAINT `invoices_discount_total_check` CHECK ((`discount_total` >= 0)),
    CONSTRAINT `invoices_fine_total_check` CHECK ((`fine_total` >= 0)),
    CONSTRAINT `invoices_held_chk` CHECK (((`held_at` IS NULL) OR (CAST(`status` AS binary) IN ('scheduled', 'void')))),
    CONSTRAINT `invoices_number_chk` CHECK (((CAST(`status` AS binary) IN ('scheduled', 'void')) OR (`number` IS NOT NULL))),
    CONSTRAINT `invoices_overpaid_chk` CHECK (((`status` = 'void') OR (`paid_amount` <= ((`subtotal` - `discount_total`) + `fine_total`)))),
    CONSTRAINT `invoices_paid_amount_check` CHECK ((`paid_amount` >= 0)),
    CONSTRAINT `invoices_status_check` CHECK ((CAST(`status` AS binary) IN ('scheduled', 'issued', 'partial', 'paid', 'void'))),
    CONSTRAINT `invoices_subtotal_check` CHECK ((`subtotal` >= 0)),
    CONSTRAINT `invoices_void_chk` CHECK (((`status` = 'void') = ((`voided_at` IS NOT NULL) AND (`void_reason` IS NOT NULL)))),
    CONSTRAINT `invoices_void_unpaid_chk` CHECK (((`status` <> 'void') OR (`paid_amount` = 0))),
    KEY `invoices_created_by_fk_idx` (`created_by`),
    KEY `invoices_enrollment_fk_idx` (`company_id`, `enrollment_id`, `due_date`),
    KEY `invoices_held_idx` (`company_id`, `enrollment_id`),
    KEY `invoices_issue_month_idx` (`company_id`, `branch_id`, `issue_date`),
    KEY `invoices_list_idx` (`company_id`, `branch_id`, `status`, `due_date`),
    KEY `invoices_number_search_idx` (`company_id`, `number`),
    UNIQUE KEY `invoices_number_uq` (`branch_id`, `number`),
    KEY `invoices_outstanding_idx` (`company_id`, `due_date`),
    KEY `invoices_student_fk_idx` (`company_id`, `student_id`, `due_date`),
    KEY `invoices_to_issue_idx` (`company_id`, `issue_date`),
    KEY `invoices_voided_by_fk_idx` (`voided_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_lines` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `invoice_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `fee_type_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_item_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `enrollment_discount_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `fee_rate_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `description` varchar(160) NOT NULL,
    `qty` smallint NOT NULL DEFAULT 1,
    `unit_amount` decimal(14,2) NOT NULL,
    `discount_amount` decimal(14,2) NOT NULL DEFAULT 0,
    `amount` decimal(14,2) GENERATED ALWAYS AS (((`qty` * `unit_amount`) - `discount_amount`)) STORED,
    `sort` smallint NOT NULL DEFAULT 0,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `invoice_lines_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `invoice_lines_description_check` CHECK ((TRIM(`description`) <> '')),
    CONSTRAINT `invoice_lines_discount_amount_check` CHECK ((`discount_amount` >= 0)),
    CONSTRAINT `invoice_lines_discount_chk` CHECK ((`discount_amount` <= (`qty` * `unit_amount`))),
    CONSTRAINT `invoice_lines_qty_check` CHECK ((`qty` > 0)),
    CONSTRAINT `invoice_lines_unit_amount_check` CHECK ((`unit_amount` >= 0)),
    KEY `invoice_lines_discount_fk_idx` (`company_id`, `enrollment_discount_id`),
    KEY `invoice_lines_fee_type_fk_idx` (`company_id`, `fee_type_id`),
    KEY `invoice_lines_invoice_fk_idx` (`company_id`, `invoice_id`),
    KEY `invoice_lines_invoice_idx` (`invoice_id`),
    KEY `invoice_lines_item_idx` (`enrollment_item_id`),
    KEY `invoice_lines_item_fk_idx` (`company_id`, `enrollment_item_id`),
    KEY `invoice_lines_rate_fk_idx` (`company_id`, `fee_rate_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `number` varchar(30) NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `received_on` date NOT NULL,
    `method` varchar(9) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `reference` varchar(60) NULL,
    `bank_account_id` bigint unsigned NULL,
    `received_by` bigint unsigned NOT NULL,
    `status` varchar(6) NOT NULL DEFAULT 'posted',
    `voided_at` datetime(6) NULL,
    `voided_by` bigint unsigned NULL,
    `void_reason` varchar(255) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `from_refund_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY `payments_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payments_amount_check` CHECK ((`amount` > 0)),
    CONSTRAINT `payments_method_check` CHECK ((CAST(`method` AS binary) IN ('cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card', 'transfer'))),
    CONSTRAINT `payments_status_check` CHECK ((CAST(`status` AS binary) IN ('posted', 'void'))),
    CONSTRAINT `payments_transfer_chk` CHECK (((`method` = 'transfer') = (`from_refund_id` IS NOT NULL))),
    CONSTRAINT `payments_void_chk` CHECK (((`status` = 'void') = ((`voided_at` IS NOT NULL) AND (`void_reason` IS NOT NULL)))),
    KEY `payments_bank_account_idx` (`bank_account_id`),
    KEY `payments_collection_idx` (`company_id`, `received_on`, `branch_id`, `method`),
    UNIQUE KEY `payments_from_refund_uq` (`company_id`, `from_refund_id`),
    KEY `payments_list_idx` (`company_id`, `branch_id`, `received_on` DESC, `id` DESC),
    KEY `payments_number_search_idx` (`company_id`, `number`),
    UNIQUE KEY `payments_number_uq` (`branch_id`, `number`),
    KEY `payments_received_by_fk_idx` (`received_by`, `received_on`),
    KEY `payments_student_fk_idx` (`company_id`, `student_id`, `received_on` DESC),
    KEY `payments_voided_by_fk_idx` (`voided_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payment_allocations` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `payment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `invoice_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payment_allocations_uq` (`payment_id`, `invoice_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payment_allocations_amount_check` CHECK ((`amount` > 0)),
    KEY `payment_allocations_invoice_fk_idx` (`company_id`, `invoice_id`),
    KEY `payment_allocations_invoice_idx` (`invoice_id`),
    KEY `payment_allocations_payment_fk_idx` (`company_id`, `payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `refunds` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `number` varchar(30) NOT NULL,
    `payment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `method` varchar(9) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `refunded_on` date NOT NULL,
    `reason` varchar(255) NOT NULL,
    `status` varchar(6) NOT NULL DEFAULT 'posted',
    `created_by` bigint unsigned NOT NULL,
    `approved_by` bigint unsigned NULL,
    `voided_at` datetime(6) NULL,
    `voided_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `void_reason` varchar(255) NULL,
    UNIQUE KEY `refunds_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `refunds_amount_check` CHECK ((`amount` > 0)),
    CONSTRAINT `refunds_method_check` CHECK ((CAST(`method` AS binary) IN ('cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card', 'transfer'))),
    CONSTRAINT `refunds_reason_check` CHECK ((TRIM(`reason`) <> '')),
    CONSTRAINT `refunds_status_check` CHECK ((CAST(`status` AS binary) IN ('posted', 'void'))),
    CONSTRAINT `refunds_void_chk` CHECK (((`status` = 'void') = (`voided_at` IS NOT NULL))),
    KEY `refunds_approved_by_fk_idx` (`approved_by`),
    KEY `refunds_created_by_fk_idx` (`created_by`),
    KEY `refunds_list_idx` (`company_id`, `branch_id`, `refunded_on` DESC),
    UNIQUE KEY `refunds_number_uq` (`branch_id`, `number`),
    KEY `refunds_payment_fk_idx` (`company_id`, `payment_id`),
    KEY `refunds_payment_idx` (`payment_id`),
    KEY `refunds_voided_by_fk_idx` (`voided_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_revisions` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `title` varchar(120) NOT NULL,
    `reason` varchar(500) NULL,
    `effective_from` date NOT NULL,
    `apply_to` varchar(17) NOT NULL,
    `honour_price_lock` tinyint(1) NOT NULL DEFAULT 1,
    `status` varchar(9) NOT NULL DEFAULT 'draft',
    `created_by` bigint unsigned NULL,
    `applied_by` bigint unsigned NULL,
    `applied_at` datetime(6) NULL,
    `reversed_by` bigint unsigned NULL,
    `reversed_at` datetime(6) NULL,
    `reversal_reason` varchar(255) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `fee_revisions_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `fee_revisions_applied_chk` CHECK (((CAST(`status` AS binary) IN ('applied', 'reversed')) = ((`applied_at` IS NOT NULL) AND (`applied_by` IS NOT NULL)))),
    CONSTRAINT `fee_revisions_apply_to_check` CHECK ((CAST(`apply_to` AS binary) IN ('new_admissions', 'unissued', 'issued_unpaid', 'selected_students'))),
    CONSTRAINT `fee_revisions_reversed_chk` CHECK (((`status` = 'reversed') = ((`reversed_at` IS NOT NULL) AND (`reversed_by` IS NOT NULL)))),
    CONSTRAINT `fee_revisions_status_check` CHECK ((CAST(`status` AS binary) IN ('draft', 'previewed', 'applied', 'reversed'))),
    CONSTRAINT `fee_revisions_title_check` CHECK ((TRIM(`title`) <> '')),
    KEY `fee_revisions_applied_by_fk_idx` (`applied_by`),
    KEY `fee_revisions_created_by_fk_idx` (`created_by`),
    KEY `fee_revisions_list_idx` (`company_id`, `created_at` DESC),
    KEY `fee_revisions_reversed_by_fk_idx` (`reversed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_revision_rates` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `fee_revision_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `previous_rate_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `new_amount` decimal(14,2) NOT NULL,
    `new_rate_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `fee_revision_rates_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `fee_revision_rates_uq` (`fee_revision_id`, `previous_rate_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `fee_revision_rates_new_amount_check` CHECK ((`new_amount` >= 0)),
    KEY `fee_revision_rates_new_fk_idx` (`company_id`, `new_rate_id`),
    KEY `fee_revision_rates_previous_fk_idx` (`company_id`, `previous_rate_id`),
    KEY `fee_revision_rates_revision_fk_idx` (`company_id`, `fee_revision_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_revision_items` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `fee_revision_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `invoice_line_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `old_fee_rate_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `old_unit_amount` decimal(14,2) NOT NULL,
    `new_fee_rate_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `new_unit_amount` decimal(14,2) NOT NULL,
    `is_selected` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `old_discount_amount` decimal(14,2) NOT NULL DEFAULT 0,
    `new_discount_amount` decimal(14,2) NOT NULL DEFAULT 0,
    UNIQUE KEY `fee_revision_items_uq` (`fee_revision_id`, `invoice_line_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `fee_revision_items_new_discount_amount_check` CHECK ((`new_discount_amount` >= 0)),
    CONSTRAINT `fee_revision_items_new_unit_amount_check` CHECK ((`new_unit_amount` >= 0)),
    CONSTRAINT `fee_revision_items_old_discount_amount_check` CHECK ((`old_discount_amount` >= 0)),
    CONSTRAINT `fee_revision_items_old_unit_amount_check` CHECK ((`old_unit_amount` >= 0)),
    KEY `fee_revision_items_line_fk_idx` (`company_id`, `invoice_line_id`),
    KEY `fee_revision_items_new_rate_fk_idx` (`company_id`, `new_fee_rate_id`),
    KEY `fee_revision_items_old_rate_fk_idx` (`company_id`, `old_fee_rate_id`),
    KEY `fee_revision_items_revision_fk_idx` (`company_id`, `fee_revision_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `certificate_templates` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `key` varchar(40) NOT NULL,
    `name` varchar(80) NOT NULL,
    `orientation` varchar(9) NOT NULL DEFAULT 'landscape',
    `layout_view` varchar(100) NOT NULL,
    `accent_primary` char(7) NULL,
    `accent_secondary` char(7) NULL,
    `logo_placement` varchar(6) NOT NULL DEFAULT 'center',
    `default_wording` text NULL,
    `is_bw_friendly` tinyint(1) NOT NULL DEFAULT 0,
    `sort` smallint NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `certificate_templates_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `certificate_templates_key_uq` (`company_id`, `key`),
    PRIMARY KEY (`id`),
    CONSTRAINT `certificate_templates_accent_primary_check` CHECK ((`accent_primary` REGEXP '(?-i)^#[0-9A-Fa-f]{6}$')),
    CONSTRAINT `certificate_templates_accent_secondary_check` CHECK ((`accent_secondary` REGEXP '(?-i)^#[0-9A-Fa-f]{6}$')),
    CONSTRAINT `certificate_templates_default_wording_check` CHECK ((CHAR_LENGTH(`default_wording`) <= 2000)),
    CONSTRAINT `certificate_templates_key_check` CHECK ((`key` REGEXP '(?-i)^[a-z0-9_-]+$')),
    CONSTRAINT `certificate_templates_logo_placement_check` CHECK ((CAST(`logo_placement` AS binary) IN ('left', 'center', 'right', 'none'))),
    CONSTRAINT `certificate_templates_orientation_check` CHECK ((CAST(`orientation` AS binary) IN ('portrait', 'landscape')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `certificate_issues` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `template_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `serial` varchar(30) NOT NULL,
    `verify_code` char(8) NOT NULL,
    `issued_on` date NOT NULL,
    `grade` varchar(10) NULL,
    `snapshot` json NOT NULL,
    `issued_by` bigint unsigned NOT NULL,
    `revoked_at` datetime(6) NULL,
    `revoke_reason` varchar(255) NULL,
    `revoked_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `print_bw` tinyint(1) NOT NULL DEFAULT 0,
    `language` varchar(9) NOT NULL DEFAULT 'en',
    `pdf_sha256` char(64) NULL,
    `reissued_from_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `kind` varchar(20) NOT NULL DEFAULT 'completion',
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `one_valid_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `revoked_at` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `certificate_issues_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `certificate_issues_serial_uq` (`company_id`, `serial`),
    UNIQUE KEY `certificate_issues_verify_code_uq` (`verify_code`),
    PRIMARY KEY (`id`),
    CONSTRAINT `certificate_issues_kind_check` CHECK ((`kind` REGEXP '(?-i)^[a-z_]+$')),
    CONSTRAINT `certificate_issues_language_check` CHECK ((CAST(`language` AS binary) IN ('en', 'ur', 'bilingual'))),
    CONSTRAINT `certificate_issues_pdf_sha256_check` CHECK ((`pdf_sha256` REGEXP '(?-i)^[0-9a-f]{64}$')),
    CONSTRAINT `certificate_issues_revoke_chk` CHECK ((((`revoked_at` IS NULL) = (`revoke_reason` IS NULL)) AND ((`revoked_at` IS NULL) = (`revoked_by` IS NULL)))),
    CONSTRAINT `certificate_issues_snapshot_check` CHECK ((JSON_TYPE(`snapshot`) = 'OBJECT')),
    CONSTRAINT `certificate_issues_target_chk` CHECK (((`kind` = 'completion') = (`enrollment_id` IS NOT NULL))),
    CONSTRAINT `certificate_issues_verify_code_check` CHECK ((`verify_code` REGEXP '(?-i)^[A-Z2-7]{8}$')),
    KEY `certificate_issues_created_idx` (`company_id`, `created_at` DESC),
    KEY `certificate_issues_enrollment_fk_idx` (`company_id`, `enrollment_id`),
    KEY `certificate_issues_issued_by_fk_idx` (`issued_by`),
    KEY `certificate_issues_kind_idx` (`company_id`, `kind`, `issued_on` DESC),
    KEY `certificate_issues_list_idx` (`company_id`, `branch_id`, `issued_on` DESC),
    UNIQUE KEY `certificate_issues_one_valid_uq` (`enrollment_id`, `one_valid_flag`),
    KEY `certificate_issues_reissued_from_fk_idx` (`company_id`, `reissued_from_id`),
    KEY `certificate_issues_revoked_by_fk_idx` (`revoked_by`),
    KEY `certificate_issues_student_fk_idx` (`company_id`, `student_id`),
    KEY `certificate_issues_template_fk_idx` (`company_id`, `template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `message_templates` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `key` varchar(60) NOT NULL,
    `channel` varchar(8) NOT NULL,
    `locale` varchar(2) NOT NULL DEFAULT 'en',
    `subject` varchar(200) NULL,
    `body` text NOT NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `message_templates_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `message_templates_uq` (`company_id`, `key`, `channel`, `locale`),
    PRIMARY KEY (`id`),
    CONSTRAINT `message_templates_body_check` CHECK (((CHAR_LENGTH(`body`) >= 1) AND (CHAR_LENGTH(`body`) <= 4000))),
    CONSTRAINT `message_templates_channel_check` CHECK ((CAST(`channel` AS binary) IN ('sms', 'whatsapp', 'email', 'inapp'))),
    CONSTRAINT `message_templates_key_check` CHECK ((`key` REGEXP '(?-i)^[a-z0-9_.]+$')),
    CONSTRAINT `message_templates_locale_check` CHECK ((CAST(`locale` AS binary) IN ('en', 'ur'))),
    CONSTRAINT `message_templates_subject_chk` CHECK (((CAST(`channel` AS binary) IN ('email', 'inapp')) OR (`subject` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `message_outbox` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `channel` varchar(8) NOT NULL,
    `to_address` varchar(190) NOT NULL,
    `template_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `payload` json NOT NULL DEFAULT ('{}'),
    `subject` varchar(200) NULL,
    `body` text NULL,
    `status` varchar(7) NOT NULL DEFAULT 'queued',
    `attempts` smallint NOT NULL DEFAULT 0,
    `scheduled_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `sent_at` datetime(6) NULL,
    `provider_message_id` varchar(120) NULL,
    `error` varchar(500) NULL,
    `related_type` varchar(40) NULL,
    `related_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `dedupe_key` varchar(120) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `template_key` varchar(60) NULL,
    `attachment_path` varchar(255) NULL,
    `delivered_at` datetime(6) NULL,
    `read_at` datetime(6) NULL,
    `last_attempt_at` datetime(6) NULL,
    `created_by` bigint unsigned NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `message_outbox_attempts_check` CHECK ((`attempts` >= 0)),
    CONSTRAINT `message_outbox_channel_check` CHECK ((CAST(`channel` AS binary) IN ('sms', 'whatsapp', 'email', 'inapp'))),
    CONSTRAINT `message_outbox_payload_check` CHECK ((JSON_TYPE(`payload`) = 'OBJECT')),
    CONSTRAINT `message_outbox_related_chk` CHECK (((`related_type` IS NULL) = (`related_id` IS NULL))),
    CONSTRAINT `message_outbox_related_type_chk` CHECK (((`related_type` IS NULL) OR (CAST(`related_type` AS binary) IN ('student', 'guardian', 'user', 'announcement')))),
    CONSTRAINT `message_outbox_sent_chk` CHECK (((`status` <> 'sent') OR (`sent_at` IS NOT NULL))),
    CONSTRAINT `message_outbox_status_check` CHECK ((CAST(`status` AS binary) IN ('queued', 'sent', 'failed', 'skipped'))),
    KEY `message_outbox_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `message_outbox_created_by_fk_idx` (`created_by`),
    UNIQUE KEY `message_outbox_dedupe_uq` (`company_id`, `dedupe_key`),
    KEY `message_outbox_due_idx` (`scheduled_at`),
    KEY `message_outbox_list_idx` (`company_id`, `created_at` DESC),
    KEY `message_outbox_provider_idx` (`provider_message_id`),
    KEY `message_outbox_related_idx` (`company_id`, `related_type`, `related_id`),
    KEY `message_outbox_status_idx` (`company_id`, `status`, `created_at` DESC),
    KEY `message_outbox_template_fk_idx` (`company_id`, `template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reminder_rules` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `event` varchar(16) NOT NULL,
    `offset_days` smallint NOT NULL DEFAULT 0,
    `template_key` varchar(60) NOT NULL,
    `send_time` time NOT NULL DEFAULT '10:00:00',
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `branch_id_key` varchar(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (COALESCE(`branch_id`, '')) VIRTUAL INVISIBLE,
    `program_id_key` varchar(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (COALESCE(`program_id`, '')) VIRTUAL INVISIBLE,
    UNIQUE KEY `reminder_rules_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `reminder_rules_event_check` CHECK ((CAST(`event` AS binary) IN ('fee_due', 'fee_overdue', 'payment_received', 'class_start', 'birthday'))),
    CONSTRAINT `reminder_rules_offset_days_check` CHECK (((`offset_days` >= -365) AND (`offset_days` <= 365))),
    CONSTRAINT `reminder_rules_template_key_check` CHECK ((`template_key` REGEXP '(?-i)^[a-z0-9_.]+$')),
    KEY `reminder_rules_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `reminder_rules_program_fk_idx` (`company_id`, `program_id`),
    UNIQUE KEY `reminder_rules_uq` (`company_id`, `branch_id_key`, `program_id_key`, `event`, `offset_days`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reminder_rule_channels` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `reminder_rule_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `channel` varchar(8) NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `reminder_rule_channels_uq` (`reminder_rule_id`, `channel`),
    PRIMARY KEY (`id`),
    CONSTRAINT `reminder_rule_channels_channel_check` CHECK ((CAST(`channel` AS binary) IN ('sms', 'whatsapp', 'email', 'inapp'))),
    KEY `reminder_rule_channels_rule_fk_idx` (`company_id`, `reminder_rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cash_closings` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `business_date` date NOT NULL,
    `expected_cash` decimal(14,2) NOT NULL,
    `counted_cash` decimal(14,2) NOT NULL,
    `difference` decimal(14,2) GENERATED ALWAYS AS ((`counted_cash` - `expected_cash`)) STORED,
    `note` varchar(255) NULL,
    `closed_by` bigint unsigned NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `reopened_at` datetime(6) NULL,
    `reopened_by` bigint unsigned NULL,
    `reopen_reason` varchar(255) NULL,
    `day_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `reopened_at` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `cash_closings_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `cash_closings_counted_cash_check` CHECK ((`counted_cash` >= 0)),
    CONSTRAINT `cash_closings_reopened_chk` CHECK (((`reopened_at` IS NOT NULL) = (`reopen_reason` IS NOT NULL))),
    KEY `cash_closings_branch_fk_idx` (`company_id`, `branch_id`, `business_date` DESC),
    KEY `cash_closings_closed_by_fk_idx` (`closed_by`),
    UNIQUE KEY `cash_closings_day_uq` (`branch_id`, `business_date`, `day_flag`),
    KEY `cash_closings_reopened_by_fk_idx` (`reopened_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acc_student_parties` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `accounting_party_id` bigint unsigned NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `acc_student_parties_party_uq` (`accounting_party_id`),
    PRIMARY KEY (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acc_postings` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `source_type` varchar(10) NOT NULL,
    `source_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `role` varchar(12) NOT NULL,
    `idempotency_key` varchar(120) NOT NULL,
    `accounting_document_id` bigint unsigned NULL,
    `accounting_payment_id` bigint unsigned NULL,
    `journal_entry_id` bigint unsigned NULL,
    `status` varchar(6) NOT NULL DEFAULT 'posted',
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `acc_postings_idempotency_uq` (`idempotency_key`),
    PRIMARY KEY (`id`),
    CONSTRAINT `acc_postings_one_target_chk` CHECK ((((`accounting_document_id` IS NOT NULL) + (`accounting_payment_id` IS NOT NULL) + (`journal_entry_id` IS NOT NULL)) = 1)),
    CONSTRAINT `acc_postings_role_check` CHECK ((CAST(`role` AS binary) IN ('invoice', 'adjust_up', 'credit', 'receipt', 'refund_doc', 'refund_cash'))),
    CONSTRAINT `acc_postings_source_type_check` CHECK ((CAST(`source_type` AS binary) IN ('invoice', 'payment', 'refund'))),
    CONSTRAINT `acc_postings_status_check` CHECK ((CAST(`status` AS binary) IN ('posted', 'void'))),
    KEY `acc_postings_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `acc_postings_document_fk_idx` (`accounting_document_id`),
    KEY `acc_postings_entry_fk_idx` (`journal_entry_id`),
    KEY `acc_postings_payment_fk_idx` (`accounting_payment_id`),
    KEY `acc_postings_source_id_idx` (`source_id`),
    KEY `acc_postings_source_idx` (`company_id`, `source_type`, `source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messaging_webhook_events` (
    `event_key` char(64) NOT NULL,
    `kind` varchar(12) NOT NULL,
    `received_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`event_key`),
    KEY `messaging_webhook_events_received_idx` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ai_usage` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `day` date NOT NULL,
    `calls` int NOT NULL DEFAULT 0,
    `chars_in` int NOT NULL DEFAULT 0,
    `chars_out` int NOT NULL DEFAULT 0,
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`company_id`, `day`),
    CONSTRAINT `ai_usage_calls_check` CHECK ((`calls` >= 0)),
    CONSTRAINT `ai_usage_chars_in_check` CHECK ((`chars_in` >= 0)),
    CONSTRAINT `ai_usage_chars_out_check` CHECK ((`chars_out` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `report_views` (
    `id` varchar(64) NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `user_id` bigint unsigned NOT NULL,
    `report` varchar(40) NOT NULL,
    `name` varchar(60) NOT NULL,
    `filters` json NOT NULL DEFAULT ('{}'),
    `sort` varchar(40) NULL,
    `per_page` smallint NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`user_id`, `id`),
    CONSTRAINT `report_views_filters_check` CHECK ((JSON_TYPE(`filters`) = 'OBJECT')),
    CONSTRAINT `report_views_per_page_check` CHECK (((`per_page` >= 5) AND (`per_page` <= 500))),
    CONSTRAINT `report_views_report_check` CHECK ((`report` REGEXP '(?-i)^[a-z0-9._-]+$')),
    KEY `report_views_user_idx` (`company_id`, `user_id`, `report`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_default_grants` (
    `role_id` bigint unsigned NOT NULL,
    `permission_id` bigint unsigned NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`role_id`, `permission_id`),
    KEY `role_default_grants_permission_fk_idx` (`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_notification_preferences` (
    `user_id` bigint unsigned NOT NULL,
    `sound_enabled` tinyint(1) NOT NULL DEFAULT 1,
    `volume` smallint NOT NULL DEFAULT 70,
    `quiet_mode` tinyint(1) NOT NULL DEFAULT 0,
    `reduced_motion` tinyint(1) NOT NULL DEFAULT 0,
    `muted_levels` json NOT NULL DEFAULT ('[]'),
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`user_id`),
    CONSTRAINT `user_notification_preferences_volume_check` CHECK (((`volume` >= 0) AND (`volume` <= 100)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `program_elective_groups` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(80) NOT NULL,
    `name_ur` varchar(80) NULL,
    `min_select` smallint NOT NULL DEFAULT 1,
    `max_select` smallint NOT NULL DEFAULT 1,
    `sort` smallint NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `program_elective_groups_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `program_elective_groups_min_select_check` CHECK ((`min_select` >= 0)),
    CONSTRAINT `program_elective_groups_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `program_elective_groups_select_chk` CHECK (((`max_select` >= `min_select`) AND (`max_select` >= 1))),
    KEY `program_elective_groups_program_fk_idx` (`company_id`, `program_id`, `sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `course_teachers` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `teacher_id` bigint unsigned NOT NULL,
    `role` varchar(40) NULL,
    `sort` smallint NOT NULL DEFAULT 1,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `course_teachers_uq` (`course_id`, `teacher_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `course_teachers_sort_check` CHECK ((`sort` > 0)),
    KEY `course_teachers_course_fk_idx` (`company_id`, `course_id`, `sort`),
    KEY `course_teachers_teacher_fk_idx` (`company_id`, `teacher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment_item_teachers` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_item_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `teacher_id` bigint unsigned NOT NULL,
    `role` varchar(40) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `enrollment_item_teachers_uq` (`enrollment_item_id`, `teacher_id`),
    PRIMARY KEY (`id`),
    KEY `enrollment_item_teachers_item_fk_idx` (`company_id`, `enrollment_item_id`),
    KEY `enrollment_item_teachers_teacher_fk_idx` (`company_id`, `teacher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_applied_programs` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `student_applied_programs_uq` (`student_id`, `program_id`),
    PRIMARY KEY (`id`),
    KEY `student_applied_programs_program_fk_idx` (`company_id`, `program_id`),
    KEY `student_applied_programs_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_profiles` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `user_id` bigint unsigned NULL,
    `name` varchar(120) NOT NULL,
    `designation` varchar(80) NULL,
    `phone` varchar(20) NULL,
    `cnic` varchar(15) NULL,
    `bank_account` varchar(60) NULL,
    `joined_on` date NOT NULL,
    `left_on` date NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `notes` varchar(500) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payroll_profiles_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_profiles_dates_chk` CHECK (((`left_on` IS NULL) OR (`left_on` >= `joined_on`))),
    CONSTRAINT `payroll_profiles_name_check` CHECK ((TRIM(`name`) <> '')),
    KEY `payroll_profiles_branch_fk_idx` (`company_id`, `branch_id`, `name`),
    KEY `payroll_profiles_created_by_fk_idx` (`created_by`),
    UNIQUE KEY `payroll_profiles_user_uq` (`company_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_rules` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(18) NOT NULL,
    `amount` decimal(14,2) NULL,
    `percent` decimal(5,2) NULL,
    `unit` varchar(9) NULL,
    `cap` decimal(14,2) NULL,
    `label` varchar(80) COLLATE utf8mb4_bin NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `effective_from` date NOT NULL,
    `effective_to` date NULL,
    `reason` varchar(255) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `time_from` time NULL,
    `time_to` time NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY `payroll_rules_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_rules_amount_check` CHECK ((`amount` >= 0)),
    CONSTRAINT `payroll_rules_cap_check` CHECK ((`cap` > 0)),
    CONSTRAINT `payroll_rules_cap_chk` CHECK (((`cap` IS NULL) OR (`kind` = 'security_retention'))),
    CONSTRAINT `payroll_rules_hours_chk` CHECK ((CASE WHEN (`kind` = 'work_hours') THEN ((`amount` > 0) AND (`amount` <= 24) AND ((`time_from` IS NULL) = (`time_to` IS NULL))) ELSE ((`time_from` IS NULL) AND (`time_to` IS NULL)) END) = 1),
    CONSTRAINT `payroll_rules_kind_check` CHECK ((CAST(`kind` AS binary) IN ('base_salary', 'fee_share', 'per_class', 'per_hour', 'per_student', 'allowance', 'absence_deduction', 'monthly_fine', 'security_retention', 'work_hours'))),
    CONSTRAINT `payroll_rules_percent_check` CHECK (((`percent` >= 0) AND (`percent` <= 100))),
    CONSTRAINT `payroll_rules_period_chk` CHECK (((`effective_to` IS NULL) OR (`effective_to` >= `effective_from`))),
    CONSTRAINT `payroll_rules_scope_chk` CHECK (((`course_id` IS NULL) OR (`program_id` IS NULL))),
    CONSTRAINT `payroll_rules_scope_kind_chk` CHECK (((CAST(`kind` AS binary) IN ('fee_share', 'per_class', 'per_hour', 'per_student')) OR ((`branch_id` IS NULL) AND (`course_id` IS NULL) AND (`program_id` IS NULL)))),
    CONSTRAINT `payroll_rules_student_chk` CHECK ((((`enrollment_id` IS NULL) OR (`student_id` IS NOT NULL)) AND ((`student_id` IS NULL) OR ((`kind` = 'fee_share') AND (`branch_id` IS NULL) AND (`course_id` IS NULL) AND (`program_id` IS NULL))))),
    CONSTRAINT `payroll_rules_unit_check` CHECK ((CAST(`unit` AS binary) IN ('per_day', 'per_class', 'pay', 'share'))),
    CONSTRAINT `payroll_rules_unit_chk` CHECK ((CASE WHEN (`kind` = 'absence_deduction') THEN (CAST(`unit` AS binary) IN ('per_day', 'per_class')) WHEN (`kind` = 'security_retention') THEN (CAST(`unit` AS binary) IN ('pay', 'share')) ELSE (`unit` IS NULL) END) = 1),
    CONSTRAINT `payroll_rules_value_chk` CHECK ((CASE WHEN (CAST(`kind` AS binary) IN ('fee_share', 'security_retention')) THEN ((`percent` IS NOT NULL) AND (`amount` IS NULL)) ELSE ((`amount` IS NOT NULL) AND (`percent` IS NULL)) END) = 1),
    KEY `payroll_rules_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `payroll_rules_course_fk_idx` (`company_id`, `course_id`),
    KEY `payroll_rules_created_by_fk_idx` (`created_by`),
    KEY `payroll_rules_enrollment_fk_idx` (`company_id`, `enrollment_id`),
    KEY `payroll_rules_profile_fk_idx` (`company_id`, `profile_id`, `kind`, `effective_from`),
    KEY `payroll_rules_program_fk_idx` (`company_id`, `program_id`),
    KEY `payroll_rules_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_item_weights` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_item_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `teacher_id` bigint unsigned NOT NULL,
    `weight` smallint NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payroll_item_weights_uq` (`enrollment_item_id`, `teacher_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_item_weights_weight_check` CHECK (((`weight` >= 0) AND (`weight` <= 100))),
    KEY `payroll_item_weights_item_fk_idx` (`company_id`, `enrollment_item_id`),
    KEY `payroll_item_weights_teacher_fk_idx` (`company_id`, `teacher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `teacher_absences` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `absent_on` date NOT NULL,
    `kind` varchar(12) NOT NULL,
    `is_paid` tinyint(1) NOT NULL DEFAULT 0,
    `classes_missed` smallint NOT NULL DEFAULT 1,
    `deduct_amount` decimal(14,2) NULL,
    `reason` varchar(255) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `teacher_absences_day_uq` (`profile_id`, `absent_on`),
    PRIMARY KEY (`id`),
    CONSTRAINT `teacher_absences_classes_missed_check` CHECK (((`classes_missed` >= 0) AND (`classes_missed` <= 24))),
    CONSTRAINT `teacher_absences_deduct_amount_check` CHECK ((`deduct_amount` >= 0)),
    CONSTRAINT `teacher_absences_kind_check` CHECK ((CAST(`kind` AS binary) IN ('leave', 'absent', 'missed_class'))),
    KEY `teacher_absences_created_by_fk_idx` (`created_by`),
    KEY `teacher_absences_list_idx` (`company_id`, `branch_id`, `absent_on` DESC),
    KEY `teacher_absences_profile_fk_idx` (`company_id`, `profile_id`, `absent_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_advances` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(7) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `instalment` decimal(14,2) NOT NULL,
    `given_on` date NOT NULL,
    `method` varchar(4) NOT NULL,
    `reason` varchar(255) NULL,
    `status` varchar(6) NOT NULL DEFAULT 'active',
    `journal_entry_id` bigint NULL,
    `voucher_number` varchar(40) NULL,
    `created_by` bigint unsigned NULL,
    `voided_at` datetime(6) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payroll_advances_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_advances_amount_check` CHECK ((`amount` > 0)),
    CONSTRAINT `payroll_advances_instalment_check` CHECK ((`instalment` > 0)),
    CONSTRAINT `payroll_advances_instalment_chk` CHECK ((`instalment` <= `amount`)),
    CONSTRAINT `payroll_advances_kind_check` CHECK ((CAST(`kind` AS binary) IN ('advance', 'loan'))),
    CONSTRAINT `payroll_advances_method_check` CHECK ((CAST(`method` AS binary) IN ('cash', 'bank'))),
    CONSTRAINT `payroll_advances_status_check` CHECK ((CAST(`status` AS binary) IN ('active', 'closed', 'void'))),
    CONSTRAINT `payroll_advances_void_chk` CHECK (((`status` = 'void') = (`voided_at` IS NOT NULL))),
    KEY `payroll_advances_created_by_fk_idx` (`created_by`),
    KEY `payroll_advances_list_idx` (`company_id`, `branch_id`, `given_on` DESC),
    KEY `payroll_advances_profile_fk_idx` (`company_id`, `profile_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_runs` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `number` varchar(30) NOT NULL,
    `period` date NOT NULL,
    `status` varchar(6) NOT NULL DEFAULT 'draft',
    `basis` varchar(9) NOT NULL,
    `share_from` date NOT NULL,
    `post_count` smallint NOT NULL DEFAULT 0,
    `computed_at` datetime(6) NULL,
    `posted_at` datetime(6) NULL,
    `posted_by` bigint unsigned NULL,
    `journal_entry_id` bigint NULL,
    `voucher_number` varchar(40) NULL,
    `notes` varchar(500) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `starts_on` date NOT NULL,
    `ends_on` date NOT NULL,
    `only_profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY `payroll_runs_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_runs_basis_check` CHECK ((CAST(`basis` AS binary) IN ('collected', 'invoiced', 'completed'))),
    CONSTRAINT `payroll_runs_days_chk` CHECK (((`starts_on` <= `ends_on`) AND (`share_from` <= `starts_on`))),
    CONSTRAINT `payroll_runs_period_check` CHECK ((EXTRACT(day FROM `period`) = 1)),
    CONSTRAINT `payroll_runs_posted_chk` CHECK (((`status` <> 'draft') OR (`journal_entry_id` IS NULL))),
    CONSTRAINT `payroll_runs_status_check` CHECK ((CAST(`status` AS binary) IN ('draft', 'posted', 'paid'))),
    KEY `payroll_runs_created_by_fk_idx` (`created_by`),
    KEY `payroll_runs_days_idx` (`company_id`, `branch_id`, `starts_on` DESC),
    KEY `payroll_runs_list_idx` (`company_id`, `branch_id`, `period` DESC),
    UNIQUE KEY `payroll_runs_number_uq` (`branch_id`, `number`),
    KEY `payroll_runs_only_fk_idx` (`company_id`, `only_profile_id`),
    KEY `payroll_runs_posted_by_fk_idx` (`posted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_run_lines` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `run_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(120) NOT NULL,
    `designation` varchar(80) NULL,
    `earnings` decimal(14,2) NOT NULL DEFAULT 0,
    `deductions` decimal(14,2) NOT NULL DEFAULT 0,
    `retention` decimal(14,2) NOT NULL DEFAULT 0,
    `recovery` decimal(14,2) NOT NULL DEFAULT 0,
    `net` decimal(14,2) GENERATED ALWAYS AS ((((`earnings` - `deductions`) - `retention`) - `recovery`)) STORED,
    `paid_on` date NULL,
    `paid_method` varchar(4) NULL,
    `paid_reference` varchar(60) NULL,
    `paid_by` bigint unsigned NULL,
    `payment_entry_id` bigint NULL,
    `payment_voucher` varchar(40) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `by_hand` tinyint(1) NOT NULL DEFAULT 0,
    `hand_reason` varchar(255) NULL,
    `hand_by` bigint unsigned NULL,
    `auto_net` decimal(14,2) NULL,
    `hand_auto_net` decimal(14,2) NULL,
    UNIQUE KEY `payroll_run_lines_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `payroll_run_lines_uq` (`run_id`, `profile_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_run_lines_hand_chk` CHECK (((NOT `by_hand`) OR (TRIM((COALESCE(`hand_reason`, ''))) <> ''))),
    CONSTRAINT `payroll_run_lines_paid_chk` CHECK (((`paid_on` IS NULL) = (`paid_method` IS NULL))),
    CONSTRAINT `payroll_run_lines_paid_method_check` CHECK ((CAST(`paid_method` AS binary) IN ('cash', 'bank'))),
    CONSTRAINT `payroll_run_lines_recovery_check` CHECK ((`recovery` >= 0)),
    CONSTRAINT `payroll_run_lines_retention_check` CHECK ((`retention` >= 0)),
    KEY `payroll_run_lines_hand_by_fk_idx` (`hand_by`),
    KEY `payroll_run_lines_paid_by_fk_idx` (`paid_by`),
    KEY `payroll_run_lines_profile_fk_idx` (`company_id`, `profile_id`),
    KEY `payroll_run_lines_run_fk_idx` (`company_id`, `run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_run_items` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `line_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(11) NOT NULL,
    `label` varchar(160) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `qty` decimal(10,2) NULL,
    `rate` decimal(14,2) NULL,
    `percent` decimal(5,2) NULL,
    `basis` decimal(14,2) NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `rule_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `advance_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `is_manual` tinyint(1) NOT NULL DEFAULT 0,
    `reason` varchar(255) NULL,
    `meta` json NULL,
    `sort` smallint NOT NULL DEFAULT 0,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `auto_amount` decimal(14,2) NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_run_items_advance_chk` CHECK (((`kind` = 'advance') = (`advance_id` IS NOT NULL))),
    CONSTRAINT `payroll_run_items_amount_check` CHECK ((`amount` >= 0)),
    CONSTRAINT `payroll_run_items_kind_check` CHECK ((CAST(`kind` AS binary) IN ('base', 'share', 'per_class', 'per_hour', 'per_student', 'allowance', 'bonus', 'release', 'clawback', 'absence', 'fine', 'deduction', 'advance', 'retention'))),
    CONSTRAINT `payroll_run_items_manual_chk` CHECK (((NOT `is_manual`) OR (TRIM((COALESCE(`reason`, ''))) <> ''))),
    KEY `payroll_run_items_advance_fk_idx` (`company_id`, `advance_id`),
    KEY `payroll_run_items_course_fk_idx` (`company_id`, `course_id`),
    KEY `payroll_run_items_created_by_fk_idx` (`created_by`),
    KEY `payroll_run_items_line_fk_idx` (`company_id`, `line_id`, `sort`),
    KEY `payroll_run_items_rule_fk_idx` (`company_id`, `rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_share_basis` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `run_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `line_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `source` varchar(10) NOT NULL,
    `source_key` varchar(120) NOT NULL,
    `allocation_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `invoice_line_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `invoice_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `payment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `basis_on` date NOT NULL,
    `fee_amount` decimal(14,2) NOT NULL,
    `weight_share` decimal(7,4) NOT NULL,
    `percent` decimal(5,2) NOT NULL,
    `share_amount` decimal(14,2) NOT NULL,
    `rule_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `counted` tinyint(1) NOT NULL DEFAULT 0,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `left_out` tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_share_basis_left_out_chk` CHECK ((NOT (`left_out` AND `counted`))),
    CONSTRAINT `payroll_share_basis_source_check` CHECK ((CAST(`source` AS binary) IN ('allocation', 'invoice'))),
    CONSTRAINT `payroll_share_basis_weight_share_check` CHECK (((`weight_share` > 0) AND (`weight_share` <= 1))),
    KEY `payroll_share_basis_counted_idx` (`company_id`, `branch_id`, `source_key`),
    KEY `payroll_share_basis_invoice_line_idx` (`company_id`, `invoice_line_id`),
    KEY `payroll_share_basis_left_out_idx` (`company_id`, `branch_id`, `source_key`),
    KEY `payroll_share_basis_line_fk_idx` (`company_id`, `line_id`),
    KEY `payroll_share_basis_profile_fk_idx` (`company_id`, `profile_id`),
    KEY `payroll_share_basis_rule_fk_idx` (`company_id`, `rule_id`),
    KEY `payroll_share_basis_run_fk_idx` (`company_id`, `run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_security_entries` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(7) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `entry_on` date NOT NULL,
    `run_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `line_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `method` varchar(4) NULL,
    `note` varchar(255) NULL,
    `journal_entry_id` bigint NULL,
    `voucher_number` varchar(40) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_security_entries_amount_check` CHECK ((`amount` > 0)),
    CONSTRAINT `payroll_security_entries_kind_check` CHECK ((CAST(`kind` AS binary) IN ('retain', 'release', 'refund'))),
    CONSTRAINT `payroll_security_entries_method_check` CHECK ((CAST(`method` AS binary) IN ('cash', 'bank'))),
    CONSTRAINT `payroll_security_entries_source_chk` CHECK ((CASE WHEN (`kind` = 'refund') THEN ((`run_id` IS NULL) AND (`method` IS NOT NULL)) ELSE (`run_id` IS NOT NULL) END) = 1),
    KEY `payroll_security_entries_branch_fk_idx` (`company_id`, `branch_id`, `entry_on` DESC),
    KEY `payroll_security_entries_created_by_fk_idx` (`created_by`),
    KEY `payroll_security_entries_line_fk_idx` (`company_id`, `line_id`),
    KEY `payroll_security_entries_profile_fk_idx` (`company_id`, `profile_id`, `entry_on`),
    KEY `payroll_security_entries_run_fk_idx` (`company_id`, `run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `leads` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(120) NOT NULL,
    `phone` varchar(20) NULL,
    `phone2` varchar(20) NULL,
    `email` varchar(190) NULL,
    `source` varchar(20) NOT NULL DEFAULT 'walk_in',
    `preferred_time` varchar(120) NULL,
    `notes` text NULL,
    `status` varchar(12) NOT NULL DEFAULT 'new',
    `lost_reason` varchar(200) NULL,
    `assigned_to` bigint unsigned NULL,
    `next_follow_up_on` date NULL,
    `consent_sms` tinyint(1) NOT NULL DEFAULT 0,
    `consent_whatsapp` tinyint(1) NOT NULL DEFAULT 0,
    `consent_email` tinyint(1) NOT NULL DEFAULT 0,
    `consent_at` datetime(6) NULL,
    `opted_out_at` datetime(6) NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `admitted_at` datetime(6) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `deleted_at` datetime(6) NULL,
    UNIQUE KEY `leads_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `leads_lost_chk` CHECK (((`status` <> 'lost') OR (`lost_reason` IS NOT NULL))),
    CONSTRAINT `leads_reachable_chk` CHECK (((`phone` IS NOT NULL) OR (`email` IS NOT NULL))),
    CONSTRAINT `leads_source_check` CHECK ((CAST(`source` AS binary) IN ('walk_in', 'phone', 'whatsapp', 'facebook', 'instagram', 'website', 'referral', 'campaign', 'event', 'other'))),
    CONSTRAINT `leads_status_check` CHECK ((CAST(`status` AS binary) IN ('new', 'contacted', 'appointment', 'visited', 'admitted', 'lost'))),
    KEY `leads_assignee_idx` (`company_id`, `assigned_to`),
    KEY `leads_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `leads_email_idx` (`company_id`, `email`),
    KEY `leads_follow_up_idx` (`company_id`, `branch_id`, `next_follow_up_on`),
    KEY `leads_phone2_idx` (`company_id`, `phone2`),
    KEY `leads_phone_idx` (`company_id`, `phone`),
    KEY `leads_pipeline_idx` (`company_id`, `branch_id`, `status`, `created_at` DESC),
    KEY `leads_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lead_programs` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `lead_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`lead_id`, `program_id`),
    KEY `lead_programs_program_idx` (`company_id`, `program_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lead_activities` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `lead_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(12) NOT NULL,
    `body` varchar(1000) NULL,
    `user_id` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `lead_activities_kind_check` CHECK ((CAST(`kind` AS binary) IN ('created', 'note', 'call', 'whatsapp', 'status', 'assignment', 'appointment', 'converted'))),
    KEY `lead_activities_lead_idx` (`company_id`, `lead_id`, `created_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `appointments` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` varchar(12) NOT NULL,
    `contact_name` varchar(120) NOT NULL,
    `contact_phone` varchar(20) NULL,
    `lead_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `starts_at` datetime(6) NOT NULL,
    `duration_minutes` smallint NOT NULL DEFAULT 30,
    `staff_id` bigint unsigned NULL,
    `room_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `status` varchar(10) NOT NULL DEFAULT 'scheduled',
    `notes` varchar(500) NULL,
    `remind_before_minutes` smallint NULL,
    `reminder_sent_at` datetime(6) NULL,
    `staff_notified_at` datetime(6) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `appointments_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `appointments_duration_minutes_check` CHECK (((`duration_minutes` >= 5) AND (`duration_minutes` <= 600))),
    CONSTRAINT `appointments_kind_check` CHECK ((CAST(`kind` AS binary) IN ('counselling', 'visit', 'demo_class', 'fee_followup'))),
    CONSTRAINT `appointments_remind_before_minutes_check` CHECK (((`remind_before_minutes` IS NULL) OR ((`remind_before_minutes` >= 5) AND (`remind_before_minutes` <= 10080)))),
    CONSTRAINT `appointments_status_check` CHECK ((CAST(`status` AS binary) IN ('scheduled', 'done', 'no_show', 'cancelled'))),
    KEY `appointments_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `appointments_calendar_idx` (`company_id`, `branch_id`, `starts_at`),
    KEY `appointments_lead_fk_idx` (`company_id`, `lead_id`),
    KEY `appointments_reminder_idx` (`starts_at`),
    KEY `appointments_room_idx` (`company_id`, `room_id`, `starts_at`),
    KEY `appointments_staff_idx` (`company_id`, `staff_id`, `starts_at`),
    KEY `appointments_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `marketing_imports` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `user_id` bigint unsigned NULL,
    `filename` varchar(190) NOT NULL,
    `path` varchar(255) NOT NULL,
    `format` varchar(4) NOT NULL,
    `status` varchar(10) NOT NULL DEFAULT 'uploaded',
    `total_rows` int NOT NULL DEFAULT 0,
    `processed_rows` int NOT NULL DEFAULT 0,
    `new_count` int NOT NULL DEFAULT 0,
    `duplicate_count` int NOT NULL DEFAULT 0,
    `invalid_count` int NOT NULL DEFAULT 0,
    `mapping` json NOT NULL DEFAULT ('{}'),
    `options` json NOT NULL DEFAULT ('{}'),
    `consent_confirmed_at` datetime(6) NULL,
    `consent_confirmed_by` bigint unsigned NULL,
    `error` varchar(500) NULL,
    `started_at` datetime(6) NULL,
    `finished_at` datetime(6) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `marketing_imports_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `marketing_imports_format_check` CHECK ((CAST(`format` AS binary) IN ('csv', 'xlsx'))),
    CONSTRAINT `marketing_imports_mapping_check` CHECK ((JSON_TYPE(`mapping`) = 'OBJECT')),
    CONSTRAINT `marketing_imports_options_check` CHECK ((JSON_TYPE(`options`) = 'OBJECT')),
    CONSTRAINT `marketing_imports_processed_rows_check` CHECK ((`processed_rows` >= 0)),
    CONSTRAINT `marketing_imports_status_check` CHECK ((CAST(`status` AS binary) IN ('uploaded', 'queued', 'running', 'done', 'failed', 'cancelled'))),
    CONSTRAINT `marketing_imports_total_rows_check` CHECK ((`total_rows` >= 0)),
    KEY `marketing_imports_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `marketing_imports_list_idx` (`company_id`, `created_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `marketing_contacts` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `name` varchar(120) NOT NULL,
    `phone` varchar(20) NULL,
    `email` varchar(190) NULL,
    `source` varchar(14) NOT NULL DEFAULT 'other',
    `notes` varchar(500) NULL,
    `sms_consent` tinyint(1) NOT NULL DEFAULT 0,
    `whatsapp_consent` tinyint(1) NOT NULL DEFAULT 0,
    `email_consent` tinyint(1) NOT NULL DEFAULT 0,
    `consent_at` datetime(6) NULL,
    `consent_source` varchar(80) NULL,
    `opted_out_at` datetime(6) NULL,
    `import_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `deleted_at` datetime(6) NULL,
    `email_flag` tinyint GENERATED ALWAYS AS (CASE WHEN (`deleted_at` IS NULL) THEN 1 END) VIRTUAL INVISIBLE,
    `phone_flag` tinyint GENERATED ALWAYS AS (CASE WHEN (`deleted_at` IS NULL) THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `marketing_contacts_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `marketing_contacts_consent_chk` CHECK ((((NOT `sms_consent`) AND (NOT `whatsapp_consent`) AND (NOT `email_consent`)) OR (`consent_at` IS NOT NULL))),
    CONSTRAINT `marketing_contacts_reachable_chk` CHECK (((`phone` IS NOT NULL) OR (`email` IS NOT NULL))),
    CONSTRAINT `marketing_contacts_source_check` CHECK ((CAST(`source` AS binary) IN ('old_students', 'campaign', 'walk_in', 'referral', 'website', 'social', 'event', 'import', 'other'))),
    KEY `marketing_contacts_branch_fk_idx` (`company_id`, `branch_id`),
    UNIQUE KEY `marketing_contacts_email_uq` (`company_id`, `email`, `email_flag`),
    KEY `marketing_contacts_import_fk_idx` (`company_id`, `import_id`),
    KEY `marketing_contacts_list_idx` (`company_id`, `branch_id`, `created_at` DESC),
    UNIQUE KEY `marketing_contacts_phone_uq` (`company_id`, `phone`, `phone_flag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `marketing_contact_tags` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `contact_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `tag` varchar(40) NOT NULL,
    PRIMARY KEY (`contact_id`, `tag`),
    CONSTRAINT `marketing_contact_tags_tag_check` CHECK (((`tag` = lower(`tag`) COLLATE utf8mb4_bin) AND (CHAR_LENGTH(`tag`) > 0))),
    KEY `marketing_contact_tags_tag_idx` (`company_id`, `tag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `campaigns` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `name` varchar(120) NOT NULL,
    `status` varchar(10) NOT NULL DEFAULT 'draft',
    `audience` json NOT NULL DEFAULT ('{}'),
    `channels` json NOT NULL DEFAULT ('[]'),
    `locale` varchar(2) NOT NULL DEFAULT 'en',
    `template_key` varchar(60) NULL,
    `subject` varchar(200) NULL,
    `body` text NOT NULL,
    `scheduled_at` datetime(6) NULL,
    `started_at` datetime(6) NULL,
    `finished_at` datetime(6) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `campaigns_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `campaigns_audience_check` CHECK ((JSON_TYPE(`audience`) = 'OBJECT')),
    CONSTRAINT `campaigns_body_check` CHECK (((CHAR_LENGTH(`body`) >= 1) AND (CHAR_LENGTH(`body`) <= 4000))),
    CONSTRAINT `campaigns_channels_check` CHECK ((JSON_TYPE(`channels`) = 'ARRAY')),
    CONSTRAINT `campaigns_locale_check` CHECK ((CAST(`locale` AS binary) IN ('en', 'ur'))),
    CONSTRAINT `campaigns_status_check` CHECK ((CAST(`status` AS binary) IN ('draft', 'scheduled', 'running', 'done', 'cancelled', 'failed'))),
    KEY `campaigns_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `campaigns_due_idx` (`scheduled_at`),
    KEY `campaigns_list_idx` (`company_id`, `created_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `campaign_recipients` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `campaign_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `source_type` varchar(8) NOT NULL,
    `source_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `channel` varchar(8) NOT NULL,
    `address` varchar(190) NOT NULL,
    `status` varchar(8) NOT NULL,
    `skip_reason` varchar(60) NULL,
    `outbox_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `address_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `address` <> '-' THEN 1 END) VIRTUAL INVISIBLE,
    PRIMARY KEY (`id`),
    CONSTRAINT `campaign_recipients_channel_check` CHECK ((CAST(`channel` AS binary) IN ('sms', 'whatsapp', 'email'))),
    CONSTRAINT `campaign_recipients_skip_chk` CHECK (((`status` <> 'skipped') OR (`skip_reason` IS NOT NULL))),
    CONSTRAINT `campaign_recipients_source_type_check` CHECK ((CAST(`source_type` AS binary) IN ('student', 'lead', 'contact'))),
    CONSTRAINT `campaign_recipients_status_check` CHECK ((CAST(`status` AS binary) IN ('queued', 'skipped'))),
    UNIQUE KEY `campaign_recipients_address_uq` (`campaign_id`, `channel`, `address`, `address_flag`),
    KEY `campaign_recipients_outbox_idx` (`outbox_id`),
    UNIQUE KEY `campaign_recipients_person_uq` (`campaign_id`, `source_type`, `source_id`, `channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `category_room_rules` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `category` varchar(16) NOT NULL,
    `room_kind` varchar(16) NOT NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `category_room_rules_uq` (`company_id`, `category`, `room_kind`),
    PRIMARY KEY (`id`),
    CONSTRAINT `category_room_rules_category_check` CHECK ((CAST(`category` AS binary) IN ('computer', 'design', 'programming', 'office', 'language', 'exam_prep', 'vocational', 'other'))),
    CONSTRAINT `category_room_rules_room_kind_check` CHECK ((CAST(`room_kind` AS binary) IN ('lab', 'classroom', 'computer_lab', 'design_lab', 'english_room', 'workshop', 'seminar')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_promises` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `invoice_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `promised_date` date NOT NULL,
    `note` varchar(255) NULL,
    `status` varchar(9) NOT NULL DEFAULT 'open',
    `created_by` bigint unsigned NULL,
    `cancelled_by` bigint unsigned NULL,
    `cancelled_at` datetime(6) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `fee_promises_cancel_chk` CHECK (((`status` = 'cancelled') = (`cancelled_at` IS NOT NULL))),
    CONSTRAINT `fee_promises_status_check` CHECK ((CAST(`status` AS binary) IN ('open', 'cancelled'))),
    KEY `fee_promises_branch_fk_idx` (`company_id`, `branch_id`, `promised_date`),
    KEY `fee_promises_cancelled_by_fk_idx` (`cancelled_by`),
    KEY `fee_promises_created_by_fk_idx` (`created_by`),
    KEY `fee_promises_invoice_idx` (`company_id`, `invoice_id`),
    KEY `fee_promises_student_idx` (`company_id`, `student_id`, `promised_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `offers` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `discount_scheme_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `name` varchar(80) NOT NULL,
    `headline_en` varchar(80) NULL,
    `headline_ur` varchar(120) NULL,
    `terms_en` varchar(600) NULL,
    `terms_ur` varchar(600) NULL,
    `design` varchar(10) NOT NULL DEFAULT 'classic',
    `accent` varchar(7) NOT NULL DEFAULT '#0A66C2',
    `one_per_student` tinyint(1) NOT NULL DEFAULT 1,
    `stackable` tinyint(1) NOT NULL DEFAULT 0,
    `is_paused` tinyint(1) NOT NULL DEFAULT 0,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `deleted_at` datetime(6) NULL,
    `scheme_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `deleted_at` IS NULL THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `offers_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `offers_accent_check` CHECK ((`accent` REGEXP '(?-i)^#[0-9A-Fa-f]{6}$')),
    CONSTRAINT `offers_design_check` CHECK ((CAST(`design` AS binary) IN ('classic', 'bold', 'ticket', 'minimal'))),
    CONSTRAINT `offers_name_check` CHECK ((TRIM(`name`) <> '')),
    KEY `offers_list_idx` (`company_id`, `created_at` DESC),
    UNIQUE KEY `offers_scheme_uq` (`company_id`, `discount_scheme_id`, `scheme_flag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `offer_branches` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `offer_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`offer_id`, `branch_id`),
    KEY `offer_branches_branch_idx` (`company_id`, `branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `offer_programs` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `offer_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`offer_id`, `program_id`),
    KEY `offer_programs_program_idx` (`company_id`, `program_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `offer_courses` (
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `offer_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `course_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`offer_id`, `course_id`),
    KEY `offer_courses_course_idx` (`company_id`, `course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupons` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `offer_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `code` varchar(24) NOT NULL,
    `kind` varchar(8) NOT NULL,
    `recipient_type` varchar(8) NULL,
    `recipient_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `recipient_name` varchar(120) NULL,
    `max_uses` int NULL,
    `expires_on` date NULL,
    `is_void` tinyint(1) NOT NULL DEFAULT 0,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `coupons_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `coupons_code_check` CHECK (((`code` = upper(`code`) COLLATE utf8mb4_bin) AND (`code` REGEXP '(?-i)^[A-Z0-9-]{4,24}$'))),
    CONSTRAINT `coupons_kind_check` CHECK ((CAST(`kind` AS binary) IN ('shared', 'personal', 'batch'))),
    CONSTRAINT `coupons_max_uses_check` CHECK ((`max_uses` > 0)),
    CONSTRAINT `coupons_recipient_chk` CHECK ((((CAST(`kind` AS binary) IN ('shared', 'batch')) AND (`recipient_id` IS NULL)) OR ((`kind` = 'personal') AND (`recipient_id` IS NOT NULL) AND (`recipient_type` IS NOT NULL)))),
    CONSTRAINT `coupons_recipient_type_check` CHECK ((CAST(`recipient_type` AS binary) IN ('student', 'lead', 'contact'))),
    UNIQUE KEY `coupons_code_uq` (`code`),
    KEY `coupons_offer_idx` (`company_id`, `offer_id`, `created_at` DESC),
    UNIQUE KEY `coupons_recipient_uq` (`offer_id`, `recipient_type`, `recipient_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupon_sends` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `coupon_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `offer_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `recipient_type` varchar(8) NOT NULL,
    `recipient_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `channel` varchar(8) NOT NULL,
    `status` varchar(8) NOT NULL,
    `skip_reason` varchar(60) NULL,
    `outbox_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `sent_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `coupon_sends_channel_check` CHECK ((CAST(`channel` AS binary) IN ('sms', 'whatsapp', 'email'))),
    CONSTRAINT `coupon_sends_recipient_type_check` CHECK ((CAST(`recipient_type` AS binary) IN ('student', 'lead', 'contact'))),
    CONSTRAINT `coupon_sends_skip_chk` CHECK (((`status` <> 'skipped') OR (`skip_reason` IS NOT NULL))),
    CONSTRAINT `coupon_sends_status_check` CHECK ((CAST(`status` AS binary) IN ('queued', 'skipped'))),
    KEY `coupon_sends_coupon_idx` (`company_id`, `coupon_id`),
    KEY `coupon_sends_offer_idx` (`company_id`, `offer_id`, `created_at` DESC),
    KEY `coupon_sends_outbox_idx` (`outbox_id`),
    KEY `coupon_sends_recipient_idx` (`company_id`, `recipient_type`, `recipient_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupon_redemptions` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `coupon_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `offer_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_discount_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `redeemed_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    KEY `coupon_redemptions_branch_idx` (`company_id`, `branch_id`),
    KEY `coupon_redemptions_coupon_idx` (`company_id`, `coupon_id`),
    KEY `coupon_redemptions_discount_idx` (`company_id`, `enrollment_discount_id`),
    UNIQUE KEY `coupon_redemptions_enrollment_uq` (`enrollment_id`, `coupon_id`),
    KEY `coupon_redemptions_offer_idx` (`company_id`, `offer_id`, `redeemed_at` DESC),
    KEY `coupon_redemptions_student_idx` (`company_id`, `student_id`, `offer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment_attempts` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_item_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `attempt_no` smallint NOT NULL,
    `obtained` decimal(7,2) NULL,
    `max_marks` decimal(7,2) NULL,
    `percent` decimal(5,2) NULL,
    `grade` varchar(10) NULL,
    `passed` tinyint(1) NOT NULL,
    `marks` json NOT NULL DEFAULT ('[]'),
    `note` varchar(255) NULL,
    `recorded_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `enrollment_attempts_uq` (`enrollment_item_id`, `attempt_no`),
    PRIMARY KEY (`id`),
    CONSTRAINT `enrollment_attempts_attempt_no_check` CHECK ((`attempt_no` >= 1)),
    CONSTRAINT `enrollment_attempts_marks_check` CHECK ((JSON_TYPE(`marks`) = 'ARRAY')),
    KEY `enrollment_attempts_item_fk_idx` (`company_id`, `enrollment_item_id`),
    KEY `enrollment_attempts_recorded_by_fk_idx` (`recorded_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_reminder_settings` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `muted` tinyint(1) NOT NULL DEFAULT 0,
    `muted_until` date NULL,
    `channels` varchar(40) NULL,
    `note` varchar(255) NULL,
    `updated_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `student_reminder_settings_uq` (`company_id`, `student_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `student_reminder_settings_channels_chk` CHECK (((`channels` IS NULL) OR (`channels` REGEXP '(?-i)^(sms|whatsapp|email|inapp)(,(sms|whatsapp|email|inapp))*$'))),
    KEY `student_reminder_settings_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `student_reminder_settings_updated_by_fk_idx` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `saved_reports` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `name` varchar(120) NOT NULL,
    `source` varchar(30) NOT NULL,
    `definition` json NOT NULL DEFAULT ('{}'),
    `shared` tinyint(1) NOT NULL DEFAULT 0,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `saved_reports_name_uq` (`company_id`, `name`),
    PRIMARY KEY (`id`),
    KEY `saved_reports_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `saved_reports_created_by_fk_idx` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `online_links` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `code` varchar(16) COLLATE utf8mb4_bin NOT NULL,
    `name` varchar(120) NOT NULL,
    `page` varchar(10) NOT NULL,
    `channel` varchar(12) NOT NULL DEFAULT 'other',
    `utm_source` varchar(60) NULL,
    `utm_medium` varchar(60) NULL,
    `utm_campaign` varchar(80) NULL,
    `coupon_code` varchar(40) NULL,
    `is_default` tinyint(1) NOT NULL DEFAULT 0,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `expires_on` date NULL,
    `visits` int NOT NULL DEFAULT 0,
    `submissions` int NOT NULL DEFAULT 0,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `default_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_default` THEN 1 END) VIRTUAL INVISIBLE,
    UNIQUE KEY `online_links_code_uq` (`code`),
    UNIQUE KEY `online_links_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `online_links_channel_check` CHECK ((CAST(`channel` AS binary) IN ('facebook', 'whatsapp', 'sms', 'qr', 'instagram', 'website', 'other'))),
    CONSTRAINT `online_links_code_chk` CHECK ((`code` REGEXP '(?-i)^[A-Za-z0-9]{4,16}$')),
    CONSTRAINT `online_links_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `online_links_page_check` CHECK ((CAST(`page` AS binary) IN ('register', 'book', 'courses', 'offer'))),
    CONSTRAINT `online_links_submissions_check` CHECK ((`submissions` >= 0)),
    CONSTRAINT `online_links_visits_check` CHECK ((`visits` >= 0)),
    KEY `online_links_company_idx` (`company_id`, `branch_id`, `created_at` DESC),
    UNIQUE KEY `online_links_default_uq` (`company_id`, `branch_id`, `page`, `default_flag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `online_registrations` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `link_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `reference` varchar(12) NOT NULL,
    `token_hash` char(64) NOT NULL,
    `status` varchar(10) NOT NULL DEFAULT 'pending',
    `name` varchar(120) NOT NULL,
    `father_name` varchar(120) NULL,
    `gender` varchar(10) NOT NULL,
    `mobile` varchar(20) NOT NULL,
    `whatsapp_opt_in` tinyint(1) NOT NULL DEFAULT 0,
    `cnic` varchar(13) NULL,
    `email` varchar(190) NULL,
    `city` varchar(80) NULL,
    `program_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `slot_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `coupon_code` varchar(40) NULL,
    `photo_path` varchar(255) NULL,
    `channel` varchar(12) NULL,
    `utm` json NOT NULL DEFAULT ('{}'),
    `locale` varchar(2) NOT NULL DEFAULT 'en',
    `idempotency_key` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `lead_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `reviewed_by` bigint unsigned NULL,
    `reviewed_at` datetime(6) NULL,
    `reject_reason` varchar(300) NULL,
    `ip_hash` char(64) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `online_registrations_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `online_registrations_idempotency_uq` (`company_id`, `idempotency_key`),
    UNIQUE KEY `online_registrations_reference_uq` (`company_id`, `reference`),
    UNIQUE KEY `online_registrations_token_uq` (`token_hash`),
    PRIMARY KEY (`id`),
    CONSTRAINT `online_registrations_cnic_check` CHECK (((`cnic` IS NULL) OR (`cnic` REGEXP '(?-i)^[0-9]{13}$'))),
    CONSTRAINT `online_registrations_gender_check` CHECK ((CAST(`gender` AS binary) IN ('male', 'female', 'other'))),
    CONSTRAINT `online_registrations_locale_check` CHECK ((CAST(`locale` AS binary) IN ('en', 'ur'))),
    CONSTRAINT `online_registrations_mobile_check` CHECK ((`mobile` REGEXP '(?-i)^[+]923[0-9]{9}$')),
    CONSTRAINT `online_registrations_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `online_registrations_reject_chk` CHECK (((`status` <> 'rejected') OR (`reject_reason` IS NOT NULL))),
    CONSTRAINT `online_registrations_status_check` CHECK ((CAST(`status` AS binary) IN ('pending', 'approved', 'rejected'))),
    KEY `online_registrations_inbox_idx` (`company_id`, `branch_id`, `status`, `created_at` DESC),
    KEY `online_registrations_lead_idx` (`company_id`, `lead_id`),
    KEY `online_registrations_link_idx` (`company_id`, `link_id`),
    KEY `online_registrations_mobile_idx` (`company_id`, `mobile`),
    KEY `online_registrations_program_idx` (`company_id`, `program_id`),
    KEY `online_registrations_slot_idx` (`company_id`, `slot_id`),
    KEY `online_registrations_student_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `online_bookings` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `link_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `appointment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `lead_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `reference` varchar(12) NOT NULL,
    `token_hash` char(64) NOT NULL,
    `purpose` varchar(12) NOT NULL,
    `name` varchar(120) NOT NULL,
    `mobile` varchar(20) NOT NULL,
    `whatsapp_opt_in` tinyint(1) NOT NULL DEFAULT 0,
    `locale` varchar(2) NOT NULL DEFAULT 'en',
    `idempotency_key` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `reschedules` smallint NOT NULL DEFAULT 0,
    `cancelled_at` datetime(6) NULL,
    `channel` varchar(12) NULL,
    `utm` json NOT NULL DEFAULT ('{}'),
    `ip_hash` char(64) NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `online_bookings_company_id_id_uq` (`company_id`, `id`),
    UNIQUE KEY `online_bookings_idempotency_uq` (`company_id`, `idempotency_key`),
    UNIQUE KEY `online_bookings_reference_uq` (`company_id`, `reference`),
    UNIQUE KEY `online_bookings_token_uq` (`token_hash`),
    PRIMARY KEY (`id`),
    CONSTRAINT `online_bookings_locale_check` CHECK ((CAST(`locale` AS binary) IN ('en', 'ur'))),
    CONSTRAINT `online_bookings_mobile_check` CHECK ((`mobile` REGEXP '(?-i)^[+]923[0-9]{9}$')),
    CONSTRAINT `online_bookings_name_check` CHECK ((TRIM(`name`) <> '')),
    CONSTRAINT `online_bookings_purpose_check` CHECK ((CAST(`purpose` AS binary) IN ('counselling', 'demo_class', 'admission', 'test'))),
    CONSTRAINT `online_bookings_reschedules_check` CHECK (((`reschedules` >= 0) AND (`reschedules` <= 10))),
    KEY `online_bookings_appointment_idx` (`company_id`, `appointment_id`),
    KEY `online_bookings_lead_idx` (`company_id`, `lead_id`),
    KEY `online_bookings_link_idx` (`company_id`, `link_id`),
    KEY `online_bookings_list_idx` (`company_id`, `branch_id`, `created_at` DESC),
    KEY `online_bookings_mobile_idx` (`company_id`, `mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lifecycle_events` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `enrollment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `event` varchar(20) NOT NULL,
    `from_status` varchar(20) NULL,
    `to_status` varchar(20) NULL,
    `effective_on` date NOT NULL,
    `reason` varchar(255) NULL,
    `meta` json NOT NULL DEFAULT ('{}'),
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `lifecycle_events_event_check` CHECK ((CAST(`event` AS binary) IN ('admitted', 'readmitted', 'status_changed', 'frozen', 'inactive', 'rejoined', 'completed', 'dropped', 'transferred', 'graduated', 'enrolled'))),
    CONSTRAINT `lifecycle_events_meta_check` CHECK ((JSON_TYPE(`meta`) = 'OBJECT')),
    KEY `lifecycle_events_created_by_idx` (`created_by`),
    KEY `lifecycle_events_enrollment_idx` (`company_id`, `enrollment_id`, `created_at` DESC),
    KEY `lifecycle_events_report_idx` (`company_id`, `branch_id`, `event`, `effective_on`),
    KEY `lifecycle_events_student_idx` (`company_id`, `student_id`, `created_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payment_attachments` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `payment_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `disk` varchar(20) NOT NULL DEFAULT 'private',
    `path` varchar(255) NOT NULL,
    `original_name` varchar(160) NOT NULL,
    `mime` varchar(80) NOT NULL,
    `size_bytes` int NOT NULL,
    `uploaded_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payment_attachments_path_uq` (`disk`, `path`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payment_attachments_mime_check` CHECK ((`mime` REGEXP '(?-i)^[a-z]+/[a-z0-9.+-]+$')),
    CONSTRAINT `payment_attachments_size_bytes_check` CHECK (((`size_bytes` >= 1) AND (`size_bytes` <= 5242880))),
    KEY `payment_attachments_branch_fk_idx` (`company_id`, `branch_id`),
    KEY `payment_attachments_payment_fk_idx` (`company_id`, `payment_id`, `created_at`),
    KEY `payment_attachments_uploaded_by_fk_idx` (`uploaded_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_item_types` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `direction` varchar(9) NOT NULL,
    `name` varchar(80) NOT NULL,
    `name_ur` varchar(80) NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payroll_item_types_company_id_id_uq` (`company_id`, `id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_item_types_direction_check` CHECK ((CAST(`direction` AS binary) IN ('earning', 'deduction'))),
    CONSTRAINT `payroll_item_types_name_check` CHECK ((TRIM(`name`) <> '')),
    KEY `payroll_item_types_created_by_fk_idx` (`created_by`),
    UNIQUE KEY `payroll_item_types_name_uq` (`company_id`, `direction`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_extras` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `period` date NOT NULL,
    `direction` varchar(9) NOT NULL,
    `label` varchar(80) NOT NULL,
    `amount` decimal(14,2) NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `reason` varchar(255) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_extras_amount_check` CHECK ((`amount` > 0)),
    CONSTRAINT `payroll_extras_direction_check` CHECK ((CAST(`direction` AS binary) IN ('earning', 'deduction'))),
    CONSTRAINT `payroll_extras_label_check` CHECK ((TRIM(`label`) <> '')),
    CONSTRAINT `payroll_extras_period_check` CHECK ((EXTRACT(day FROM `period`) = 1)),
    KEY `payroll_extras_branch_fk_idx` (`company_id`, `branch_id`, `period`),
    KEY `payroll_extras_created_by_fk_idx` (`created_by`),
    KEY `payroll_extras_profile_fk_idx` (`company_id`, `profile_id`, `period`),
    KEY `payroll_extras_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_share_holds` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `run_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `student_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `reason` varchar(255) NOT NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY `payroll_share_holds_once_uq` (`company_id`, `run_id`, `profile_id`, `student_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_share_holds_reason_check` CHECK ((TRIM(`reason`) <> '')),
    KEY `payroll_share_holds_created_by_fk_idx` (`created_by`),
    KEY `payroll_share_holds_profile_fk_idx` (`company_id`, `profile_id`),
    KEY `payroll_share_holds_student_fk_idx` (`company_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payroll_leaves` (
    `id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `profile_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `starts_on` date NOT NULL,
    `ends_on` date NOT NULL,
    `pay` varchar(6) NOT NULL,
    `amount` decimal(14,2) NULL,
    `cut_share` tinyint(1) NOT NULL DEFAULT 0,
    `reason` varchar(255) NULL,
    `created_by` bigint unsigned NULL,
    `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (`id`),
    CONSTRAINT `payroll_leaves_amount_check` CHECK ((`amount` > 0)),
    CONSTRAINT `payroll_leaves_amount_chk` CHECK (((`pay` = 'custom') = (`amount` IS NOT NULL))),
    CONSTRAINT `payroll_leaves_days_chk` CHECK ((`starts_on` <= `ends_on`)),
    CONSTRAINT `payroll_leaves_pay_check` CHECK ((CAST(`pay` AS binary) IN ('unpaid', 'half', 'paid', 'custom'))),
    CONSTRAINT `payroll_leaves_share_chk` CHECK (((NOT `cut_share`) OR (CAST(`pay` AS binary) IN ('unpaid', 'half')))),
    KEY `payroll_leaves_created_by_fk_idx` (`created_by`),
    KEY `payroll_leaves_list_idx` (`company_id`, `branch_id`, `starts_on` DESC),
    KEY `payroll_leaves_profile_fk_idx` (`company_id`, `profile_id`, `starts_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `users`
    MODIFY COLUMN `email_verified_at` datetime(6) NULL,
    MODIFY COLUMN `created_at` datetime(6) NULL,
    MODIFY COLUMN `updated_at` datetime(6) NULL,
    ADD COLUMN `uuid` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ADD COLUMN `company_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN `default_branch_id` varchar(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN `phone` varchar(30) NULL,
    ADD COLUMN `is_active` tinyint(1) NOT NULL DEFAULT 1,
    ADD COLUMN `locale` varchar(5) NOT NULL DEFAULT 'en',
    ADD COLUMN `account_type` varchar(20) NOT NULL DEFAULT 'staff',
    ADD COLUMN `password_changed_at` datetime(6) NULL,
    ADD COLUMN `last_login_at` datetime(6) NULL,
    ADD COLUMN `two_factor_secret` text NULL,
    ADD COLUMN `two_factor_recovery_codes` text NULL,
    ADD COLUMN `two_factor_confirmed_at` datetime(6) NULL,
    ADD COLUMN `deleted_at` datetime(6) NULL,
    ADD UNIQUE KEY `users_uuid_uq` (`uuid`),
    ADD UNIQUE KEY `users_company_id_id_uq` (`company_id`, `id`),
    ADD KEY `users_company_fk_idx` (`company_id`),
    ADD KEY `users_default_branch_fk_idx` (`company_id`, `default_branch_id`),
    ADD CONSTRAINT `users_account_type_chk` CHECK ((CAST(`account_type` AS binary) IN ('staff', 'teacher', 'student', 'guardian', 'platform'))),
    ADD CONSTRAINT `users_branch_requires_company_chk` CHECK (((`default_branch_id` IS NULL) OR (`company_id` IS NOT NULL))),
    ADD CONSTRAINT `users_locale_chk` CHECK ((CAST(`locale` AS binary) IN ('en', 'ur')));

-- on its own: MySQL refuses a uuid() default in the statement that adds the column
ALTER TABLE `users` ALTER COLUMN `uuid` SET DEFAULT (uuid());

ALTER TABLE `companies`
    ADD CONSTRAINT `companies_accounting_company_fk` FOREIGN KEY (`accounting_company_id`) REFERENCES `accounting_companies` (`id`) ON DELETE RESTRICT;

ALTER TABLE `branches`
    ADD CONSTRAINT `branches_accounting_branch_fk` FOREIGN KEY (`accounting_branch_id`) REFERENCES `accounting_branches` (`id`) ON DELETE RESTRICT,
    ADD CONSTRAINT `branches_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `branch_user`
    ADD CONSTRAINT `branch_user_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `branch_user_user_fk` FOREIGN KEY (`company_id`, `user_id`) REFERENCES `users` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `branch_user_user_id_fkey` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `roles`
    ADD CONSTRAINT `roles_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `model_has_permissions`
    ADD CONSTRAINT `model_has_permissions_permission_id_fkey` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE;

ALTER TABLE `model_has_roles`
    ADD CONSTRAINT `model_has_roles_role_id_fkey` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

ALTER TABLE `role_has_permissions`
    ADD CONSTRAINT `role_has_permissions_permission_id_fkey` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
    ADD CONSTRAINT `role_has_permissions_role_id_fkey` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_permission_overrides`
    ADD CONSTRAINT `user_permission_overrides_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    ADD CONSTRAINT `user_permission_overrides_granted_by_fkey` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `user_permission_overrides_permission_id_fkey` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
    ADD CONSTRAINT `user_permission_overrides_user_id_fkey` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `activity_log`
    ADD CONSTRAINT `activity_log_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `settings`
    ADD CONSTRAINT `settings_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `settings_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `number_sequences`
    ADD CONSTRAINT `number_sequences_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `number_sequences_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `notifications`
    ADD CONSTRAINT `notifications_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `notifications_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `districts`
    ADD CONSTRAINT `districts_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `qualifications`
    ADD CONSTRAINT `qualifications_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `phone_networks`
    ADD CONSTRAINT `phone_networks_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `blood_groups`
    ADD CONSTRAINT `blood_groups_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `student_statuses`
    ADD CONSTRAINT `student_statuses_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `lookups`
    ADD CONSTRAINT `lookups_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `students`
    ADD CONSTRAINT `students_admission_type_fk` FOREIGN KEY (`company_id`, `admission_type_id`) REFERENCES `lookups` (`company_id`, `id`),
    ADD CONSTRAINT `students_blood_group_fk` FOREIGN KEY (`company_id`, `blood_group_id`) REFERENCES `blood_groups` (`company_id`, `id`),
    ADD CONSTRAINT `students_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `students_certification_required_fk` FOREIGN KEY (`company_id`, `certification_required_id`) REFERENCES `lookups` (`company_id`, `id`),
    ADD CONSTRAINT `students_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `students_computer_knowledge_fk` FOREIGN KEY (`company_id`, `computer_knowledge_id`) REFERENCES `lookups` (`company_id`, `id`),
    ADD CONSTRAINT `students_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `students_district_fk` FOREIGN KEY (`company_id`, `district_id`) REFERENCES `districts` (`company_id`, `id`),
    ADD CONSTRAINT `students_qualification_fk` FOREIGN KEY (`company_id`, `qualification_id`) REFERENCES `qualifications` (`company_id`, `id`),
    ADD CONSTRAINT `students_referral_source_fk` FOREIGN KEY (`company_id`, `referral_source_id`) REFERENCES `lookups` (`company_id`, `id`),
    ADD CONSTRAINT `students_status_fk` FOREIGN KEY (`company_id`, `status_id`) REFERENCES `student_statuses` (`company_id`, `id`);

ALTER TABLE `guardians`
    ADD CONSTRAINT `guardians_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `student_guardians`
    ADD CONSTRAINT `student_guardians_guardian_fk` FOREIGN KEY (`company_id`, `guardian_id`) REFERENCES `guardians` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `student_guardians_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `contact_points`
    ADD CONSTRAINT `contact_points_guardian_fk` FOREIGN KEY (`company_id`, `guardian_id`) REFERENCES `guardians` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `contact_points_network_fk` FOREIGN KEY (`company_id`, `phone_network_id`) REFERENCES `phone_networks` (`company_id`, `id`),
    ADD CONSTRAINT `contact_points_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `contact_points_user_fk` FOREIGN KEY (`company_id`, `user_id`) REFERENCES `users` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `student_documents`
    ADD CONSTRAINT `student_documents_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `student_documents_uploaded_by_fkey` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`);

ALTER TABLE `student_notes`
    ADD CONSTRAINT `student_notes_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `student_notes_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `student_status_history`
    ADD CONSTRAINT `student_status_history_changed_by_fkey` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `student_status_history_status_fk` FOREIGN KEY (`company_id`, `status_id`) REFERENCES `student_statuses` (`company_id`, `id`),
    ADD CONSTRAINT `student_status_history_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `student_transfers`
    ADD CONSTRAINT `student_transfers_approved_by_fkey` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `student_transfers_from_fk` FOREIGN KEY (`company_id`, `from_branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `student_transfers_requested_by_fkey` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `student_transfers_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`),
    ADD CONSTRAINT `student_transfers_to_fk` FOREIGN KEY (`company_id`, `to_branch_id`) REFERENCES `branches` (`company_id`, `id`);

ALTER TABLE `courses`
    ADD CONSTRAINT `courses_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `programs`
    ADD CONSTRAINT `programs_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `program_courses`
    ADD CONSTRAINT `program_courses_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`),
    ADD CONSTRAINT `program_courses_elective_group_fk` FOREIGN KEY (`elective_group_id`) REFERENCES `program_elective_groups` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `program_courses_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `pace_plans`
    ADD CONSTRAINT `pace_plans_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `rooms`
    ADD CONSTRAINT `rooms_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`);

ALTER TABLE `time_slots`
    ADD CONSTRAINT `time_slots_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`);

ALTER TABLE `holidays`
    ADD CONSTRAINT `holidays_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `holidays_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `assessment_components`
    ADD CONSTRAINT `assessment_components_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `enrollments`
    ADD CONSTRAINT `enrollments_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `enrollments_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `enrollments_pace_plan_fk` FOREIGN KEY (`company_id`, `pace_plan_id`) REFERENCES `pace_plans` (`company_id`, `id`),
    ADD CONSTRAINT `enrollments_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`),
    ADD CONSTRAINT `enrollments_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`),
    ADD CONSTRAINT `enrollments_teacher_fk` FOREIGN KEY (`company_id`, `teacher_id`) REFERENCES `users` (`company_id`, `id`);

ALTER TABLE `enrollment_items`
    ADD CONSTRAINT `enrollment_items_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`),
    ADD CONSTRAINT `enrollment_items_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`) REFERENCES `enrollments` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `enrollment_items_room_fk` FOREIGN KEY (`company_id`, `room_id`) REFERENCES `rooms` (`company_id`, `id`),
    ADD CONSTRAINT `enrollment_items_slot_fk` FOREIGN KEY (`company_id`, `slot_id`) REFERENCES `time_slots` (`company_id`, `id`),
    ADD CONSTRAINT `enrollment_items_teacher_fk` FOREIGN KEY (`company_id`, `teacher_id`) REFERENCES `users` (`company_id`, `id`);

ALTER TABLE `enrollment_marks`
    ADD CONSTRAINT `enrollment_marks_component_fk` FOREIGN KEY (`company_id`, `component_id`) REFERENCES `assessment_components` (`company_id`, `id`),
    ADD CONSTRAINT `enrollment_marks_entered_by_fkey` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `enrollment_marks_item_fk` FOREIGN KEY (`company_id`, `enrollment_item_id`) REFERENCES `enrollment_items` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `attendance`
    ADD CONSTRAINT `attendance_item_fk` FOREIGN KEY (`company_id`, `enrollment_item_id`) REFERENCES `enrollment_items` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `attendance_marked_by_fkey` FOREIGN KEY (`marked_by`) REFERENCES `users` (`id`);

ALTER TABLE `fee_types`
    ADD CONSTRAINT `fee_types_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `fee_rates`
    ADD CONSTRAINT `fee_rates_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `fee_rates_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`),
    ADD CONSTRAINT `fee_rates_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `fee_rates_fee_revision_fk` FOREIGN KEY (`company_id`, `fee_revision_id`) REFERENCES `fee_revisions` (`company_id`, `id`),
    ADD CONSTRAINT `fee_rates_fee_type_fk` FOREIGN KEY (`company_id`, `fee_type_id`) REFERENCES `fee_types` (`company_id`, `id`),
    ADD CONSTRAINT `fee_rates_pace_plan_fk` FOREIGN KEY (`company_id`, `pace_plan_id`) REFERENCES `pace_plans` (`company_id`, `id`),
    ADD CONSTRAINT `fee_rates_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`);

ALTER TABLE `discount_schemes`
    ADD CONSTRAINT `discount_schemes_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `discount_scheme_fee_kinds`
    ADD CONSTRAINT `discount_scheme_fee_kinds_scheme_fk` FOREIGN KEY (`company_id`, `discount_scheme_id`) REFERENCES `discount_schemes` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `enrollment_discounts`
    ADD CONSTRAINT `enrollment_discounts_approved_by_fkey` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `enrollment_discounts_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`) REFERENCES `enrollments` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `enrollment_discounts_reason_fk` FOREIGN KEY (`company_id`, `concession_reason_id`) REFERENCES `lookups` (`company_id`, `id`),
    ADD CONSTRAINT `enrollment_discounts_requested_by_fkey` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `enrollment_discounts_scheme_fk` FOREIGN KEY (`company_id`, `discount_scheme_id`) REFERENCES `discount_schemes` (`company_id`, `id`);

ALTER TABLE `late_fee_rules`
    ADD CONSTRAINT `late_fee_rules_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `late_fee_rules_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `late_fee_rules_fee_type_fk` FOREIGN KEY (`company_id`, `fee_type_id`) REFERENCES `fee_types` (`company_id`, `id`);

ALTER TABLE `invoices`
    ADD CONSTRAINT `invoices_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `invoices_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `invoices_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`, `student_id`) REFERENCES `enrollments` (`company_id`, `id`, `student_id`),
    ADD CONSTRAINT `invoices_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`),
    ADD CONSTRAINT `invoices_voided_by_fkey` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`);

ALTER TABLE `invoice_lines`
    ADD CONSTRAINT `invoice_lines_discount_fk` FOREIGN KEY (`company_id`, `enrollment_discount_id`) REFERENCES `enrollment_discounts` (`company_id`, `id`),
    ADD CONSTRAINT `invoice_lines_fee_type_fk` FOREIGN KEY (`company_id`, `fee_type_id`) REFERENCES `fee_types` (`company_id`, `id`),
    ADD CONSTRAINT `invoice_lines_invoice_fk` FOREIGN KEY (`company_id`, `invoice_id`) REFERENCES `invoices` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `invoice_lines_item_fk` FOREIGN KEY (`company_id`, `enrollment_item_id`) REFERENCES `enrollment_items` (`company_id`, `id`),
    ADD CONSTRAINT `invoice_lines_rate_fk` FOREIGN KEY (`company_id`, `fee_rate_id`) REFERENCES `fee_rates` (`company_id`, `id`);

ALTER TABLE `payments`
    ADD CONSTRAINT `payments_bank_account_fk` FOREIGN KEY (`bank_account_id`) REFERENCES `accounting_bank_accounts` (`id`) ON DELETE RESTRICT,
    ADD CONSTRAINT `payments_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payments_from_refund_fk` FOREIGN KEY (`company_id`, `from_refund_id`) REFERENCES `refunds` (`company_id`, `id`),
    ADD CONSTRAINT `payments_received_by_fkey` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payments_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`),
    ADD CONSTRAINT `payments_voided_by_fkey` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`);

ALTER TABLE `payment_allocations`
    ADD CONSTRAINT `payment_allocations_invoice_fk` FOREIGN KEY (`company_id`, `invoice_id`) REFERENCES `invoices` (`company_id`, `id`),
    ADD CONSTRAINT `payment_allocations_payment_fk` FOREIGN KEY (`company_id`, `payment_id`) REFERENCES `payments` (`company_id`, `id`);

ALTER TABLE `refunds`
    ADD CONSTRAINT `refunds_approved_by_fkey` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `refunds_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `refunds_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `refunds_payment_fk` FOREIGN KEY (`company_id`, `payment_id`) REFERENCES `payments` (`company_id`, `id`),
    ADD CONSTRAINT `refunds_voided_by_fkey` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`);

ALTER TABLE `fee_revisions`
    ADD CONSTRAINT `fee_revisions_applied_by_fkey` FOREIGN KEY (`applied_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `fee_revisions_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `fee_revisions_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `fee_revisions_reversed_by_fkey` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`);

ALTER TABLE `fee_revision_rates`
    ADD CONSTRAINT `fee_revision_rates_new_fk` FOREIGN KEY (`company_id`, `new_rate_id`) REFERENCES `fee_rates` (`company_id`, `id`),
    ADD CONSTRAINT `fee_revision_rates_previous_fk` FOREIGN KEY (`company_id`, `previous_rate_id`) REFERENCES `fee_rates` (`company_id`, `id`),
    ADD CONSTRAINT `fee_revision_rates_revision_fk` FOREIGN KEY (`company_id`, `fee_revision_id`) REFERENCES `fee_revisions` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `fee_revision_items`
    ADD CONSTRAINT `fee_revision_items_line_fk` FOREIGN KEY (`company_id`, `invoice_line_id`) REFERENCES `invoice_lines` (`company_id`, `id`),
    ADD CONSTRAINT `fee_revision_items_new_rate_fk` FOREIGN KEY (`company_id`, `new_fee_rate_id`) REFERENCES `fee_rates` (`company_id`, `id`),
    ADD CONSTRAINT `fee_revision_items_old_rate_fk` FOREIGN KEY (`company_id`, `old_fee_rate_id`) REFERENCES `fee_rates` (`company_id`, `id`),
    ADD CONSTRAINT `fee_revision_items_revision_fk` FOREIGN KEY (`company_id`, `fee_revision_id`) REFERENCES `fee_revisions` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `certificate_templates`
    ADD CONSTRAINT `certificate_templates_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `certificate_issues`
    ADD CONSTRAINT `certificate_issues_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `certificate_issues_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`) REFERENCES `enrollments` (`company_id`, `id`),
    ADD CONSTRAINT `certificate_issues_issued_by_fkey` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `certificate_issues_reissued_from_fk` FOREIGN KEY (`company_id`, `reissued_from_id`) REFERENCES `certificate_issues` (`company_id`, `id`),
    ADD CONSTRAINT `certificate_issues_revoked_by_fkey` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `certificate_issues_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`),
    ADD CONSTRAINT `certificate_issues_template_fk` FOREIGN KEY (`company_id`, `template_id`) REFERENCES `certificate_templates` (`company_id`, `id`);

ALTER TABLE `message_templates`
    ADD CONSTRAINT `message_templates_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `message_outbox`
    ADD CONSTRAINT `message_outbox_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `message_outbox_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `message_outbox_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `message_outbox_template_fk` FOREIGN KEY (`template_id`) REFERENCES `message_templates` (`id`) ON DELETE SET NULL;

ALTER TABLE `reminder_rules`
    ADD CONSTRAINT `reminder_rules_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `reminder_rules_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `reminder_rules_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `reminder_rule_channels`
    ADD CONSTRAINT `reminder_rule_channels_rule_fk` FOREIGN KEY (`company_id`, `reminder_rule_id`) REFERENCES `reminder_rules` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `cash_closings`
    ADD CONSTRAINT `cash_closings_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `cash_closings_closed_by_fkey` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `cash_closings_reopened_by_fkey` FOREIGN KEY (`reopened_by`) REFERENCES `users` (`id`);

ALTER TABLE `acc_student_parties`
    ADD CONSTRAINT `acc_student_parties_accounting_party_id_fkey` FOREIGN KEY (`accounting_party_id`) REFERENCES `accounting_parties` (`id`) ON DELETE RESTRICT,
    ADD CONSTRAINT `acc_student_parties_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE RESTRICT;

ALTER TABLE `acc_postings`
    ADD CONSTRAINT `acc_postings_accounting_document_id_fkey` FOREIGN KEY (`accounting_document_id`) REFERENCES `accounting_party_documents` (`id`) ON DELETE RESTRICT,
    ADD CONSTRAINT `acc_postings_accounting_payment_id_fkey` FOREIGN KEY (`accounting_payment_id`) REFERENCES `accounting_party_payments` (`id`) ON DELETE RESTRICT,
    ADD CONSTRAINT `acc_postings_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `acc_postings_journal_entry_id_fkey` FOREIGN KEY (`journal_entry_id`) REFERENCES `accounting_journal_entries` (`id`) ON DELETE RESTRICT;

ALTER TABLE `ai_usage`
    ADD CONSTRAINT `ai_usage_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `report_views`
    ADD CONSTRAINT `report_views_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `report_views_user_id_fkey` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `role_default_grants`
    ADD CONSTRAINT `role_default_grants_permission_id_fkey` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
    ADD CONSTRAINT `role_default_grants_role_id_fkey` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

ALTER TABLE `user_notification_preferences`
    ADD CONSTRAINT `user_notification_preferences_user_id_fkey` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `program_elective_groups`
    ADD CONSTRAINT `program_elective_groups_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `course_teachers`
    ADD CONSTRAINT `course_teachers_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `course_teachers_teacher_fk` FOREIGN KEY (`company_id`, `teacher_id`) REFERENCES `users` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `enrollment_item_teachers`
    ADD CONSTRAINT `enrollment_item_teachers_item_fk` FOREIGN KEY (`company_id`, `enrollment_item_id`) REFERENCES `enrollment_items` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `enrollment_item_teachers_teacher_fk` FOREIGN KEY (`company_id`, `teacher_id`) REFERENCES `users` (`company_id`, `id`);

ALTER TABLE `student_applied_programs`
    ADD CONSTRAINT `student_applied_programs_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `student_applied_programs_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `payroll_profiles`
    ADD CONSTRAINT `payroll_profiles_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_profiles_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_profiles_user_fk` FOREIGN KEY (`company_id`, `user_id`) REFERENCES `users` (`company_id`, `id`);

ALTER TABLE `payroll_rules`
    ADD CONSTRAINT `payroll_rules_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_rules_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_rules_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_rules_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`, `student_id`) REFERENCES `enrollments` (`company_id`, `id`, `student_id`),
    ADD CONSTRAINT `payroll_rules_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_rules_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_rules_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `payroll_item_weights`
    ADD CONSTRAINT `payroll_item_weights_item_fk` FOREIGN KEY (`company_id`, `enrollment_item_id`) REFERENCES `enrollment_items` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_item_weights_teacher_fk` FOREIGN KEY (`company_id`, `teacher_id`) REFERENCES `users` (`company_id`, `id`);

ALTER TABLE `teacher_absences`
    ADD CONSTRAINT `teacher_absences_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `teacher_absences_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `teacher_absences_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `payroll_advances`
    ADD CONSTRAINT `payroll_advances_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_advances_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_advances_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`);

ALTER TABLE `payroll_runs`
    ADD CONSTRAINT `payroll_runs_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_runs_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_runs_only_fk` FOREIGN KEY (`company_id`, `only_profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_runs_posted_by_fkey` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`);

ALTER TABLE `payroll_run_lines`
    ADD CONSTRAINT `payroll_run_lines_hand_by_fkey` FOREIGN KEY (`hand_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_run_lines_paid_by_fkey` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_run_lines_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_run_lines_run_fk` FOREIGN KEY (`company_id`, `run_id`) REFERENCES `payroll_runs` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `payroll_run_items`
    ADD CONSTRAINT `payroll_run_items_advance_fk` FOREIGN KEY (`company_id`, `advance_id`) REFERENCES `payroll_advances` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_run_items_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_run_items_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_run_items_line_fk` FOREIGN KEY (`company_id`, `line_id`) REFERENCES `payroll_run_lines` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_run_items_rule_fk` FOREIGN KEY (`rule_id`) REFERENCES `payroll_rules` (`id`) ON DELETE SET NULL;

ALTER TABLE `payroll_share_basis`
    ADD CONSTRAINT `payroll_share_basis_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_share_basis_line_fk` FOREIGN KEY (`company_id`, `line_id`) REFERENCES `payroll_run_lines` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_share_basis_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_share_basis_rule_fk` FOREIGN KEY (`rule_id`) REFERENCES `payroll_rules` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `payroll_share_basis_run_fk` FOREIGN KEY (`company_id`, `run_id`) REFERENCES `payroll_runs` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `payroll_security_entries`
    ADD CONSTRAINT `payroll_security_entries_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_security_entries_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_security_entries_line_fk` FOREIGN KEY (`company_id`, `line_id`) REFERENCES `payroll_run_lines` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_security_entries_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_security_entries_run_fk` FOREIGN KEY (`company_id`, `run_id`) REFERENCES `payroll_runs` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `leads`
    ADD CONSTRAINT `leads_assigned_to_fkey` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `leads_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `leads_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `leads_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `leads_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL;

ALTER TABLE `lead_programs`
    ADD CONSTRAINT `lead_programs_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `lead_programs_lead_fk` FOREIGN KEY (`company_id`, `lead_id`) REFERENCES `leads` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `lead_programs_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`);

ALTER TABLE `lead_activities`
    ADD CONSTRAINT `lead_activities_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `lead_activities_lead_fk` FOREIGN KEY (`company_id`, `lead_id`) REFERENCES `leads` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `lead_activities_user_id_fkey` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `appointments`
    ADD CONSTRAINT `appointments_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `appointments_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `appointments_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `appointments_lead_fk` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `appointments_room_fk` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `appointments_staff_id_fkey` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `appointments_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL;

ALTER TABLE `marketing_imports`
    ADD CONSTRAINT `marketing_imports_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `marketing_imports_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `marketing_imports_consent_confirmed_by_fkey` FOREIGN KEY (`consent_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `marketing_imports_user_id_fkey` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `marketing_contacts`
    ADD CONSTRAINT `marketing_contacts_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `marketing_contacts_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `marketing_contacts_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `marketing_contacts_import_fk` FOREIGN KEY (`import_id`) REFERENCES `marketing_imports` (`id`) ON DELETE SET NULL;

ALTER TABLE `marketing_contact_tags`
    ADD CONSTRAINT `marketing_contact_tags_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `marketing_contact_tags_contact_fk` FOREIGN KEY (`company_id`, `contact_id`) REFERENCES `marketing_contacts` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `campaigns`
    ADD CONSTRAINT `campaigns_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `campaigns_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `campaigns_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `campaign_recipients`
    ADD CONSTRAINT `campaign_recipients_campaign_fk` FOREIGN KEY (`company_id`, `campaign_id`) REFERENCES `campaigns` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `campaign_recipients_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `campaign_recipients_outbox_id_fkey` FOREIGN KEY (`outbox_id`) REFERENCES `message_outbox` (`id`) ON DELETE SET NULL;

ALTER TABLE `category_room_rules`
    ADD CONSTRAINT `category_room_rules_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `fee_promises`
    ADD CONSTRAINT `fee_promises_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `fee_promises_cancelled_by_fkey` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `fee_promises_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `fee_promises_invoice_fk` FOREIGN KEY (`company_id`, `invoice_id`) REFERENCES `invoices` (`company_id`, `id`),
    ADD CONSTRAINT `fee_promises_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `offers`
    ADD CONSTRAINT `offers_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `offers_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `offers_scheme_fk` FOREIGN KEY (`company_id`, `discount_scheme_id`) REFERENCES `discount_schemes` (`company_id`, `id`);

ALTER TABLE `offer_branches`
    ADD CONSTRAINT `offer_branches_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `offer_branches_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `offer_branches_offer_fk` FOREIGN KEY (`company_id`, `offer_id`) REFERENCES `offers` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `offer_programs`
    ADD CONSTRAINT `offer_programs_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `offer_programs_offer_fk` FOREIGN KEY (`company_id`, `offer_id`) REFERENCES `offers` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `offer_programs_program_fk` FOREIGN KEY (`company_id`, `program_id`) REFERENCES `programs` (`company_id`, `id`);

ALTER TABLE `offer_courses`
    ADD CONSTRAINT `offer_courses_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `offer_courses_course_fk` FOREIGN KEY (`company_id`, `course_id`) REFERENCES `courses` (`company_id`, `id`),
    ADD CONSTRAINT `offer_courses_offer_fk` FOREIGN KEY (`company_id`, `offer_id`) REFERENCES `offers` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `coupons`
    ADD CONSTRAINT `coupons_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `coupons_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `coupons_offer_fk` FOREIGN KEY (`company_id`, `offer_id`) REFERENCES `offers` (`company_id`, `id`);

ALTER TABLE `coupon_sends`
    ADD CONSTRAINT `coupon_sends_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `coupon_sends_coupon_fk` FOREIGN KEY (`company_id`, `coupon_id`) REFERENCES `coupons` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `coupon_sends_offer_fk` FOREIGN KEY (`company_id`, `offer_id`) REFERENCES `offers` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `coupon_sends_outbox_id_fkey` FOREIGN KEY (`outbox_id`) REFERENCES `message_outbox` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `coupon_sends_sent_by_fkey` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `coupon_redemptions`
    ADD CONSTRAINT `coupon_redemptions_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `coupon_redemptions_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `coupon_redemptions_coupon_fk` FOREIGN KEY (`company_id`, `coupon_id`) REFERENCES `coupons` (`company_id`, `id`),
    ADD CONSTRAINT `coupon_redemptions_discount_fk` FOREIGN KEY (`enrollment_discount_id`) REFERENCES `enrollment_discounts` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `coupon_redemptions_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`) REFERENCES `enrollments` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `coupon_redemptions_offer_fk` FOREIGN KEY (`company_id`, `offer_id`) REFERENCES `offers` (`company_id`, `id`),
    ADD CONSTRAINT `coupon_redemptions_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `enrollment_attempts`
    ADD CONSTRAINT `enrollment_attempts_item_fk` FOREIGN KEY (`company_id`, `enrollment_item_id`) REFERENCES `enrollment_items` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `enrollment_attempts_recorded_by_fkey` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

ALTER TABLE `student_reminder_settings`
    ADD CONSTRAINT `student_reminder_settings_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `student_reminder_settings_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `student_reminder_settings_updated_by_fkey` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`);

ALTER TABLE `saved_reports`
    ADD CONSTRAINT `saved_reports_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `saved_reports_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `saved_reports_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

ALTER TABLE `online_links`
    ADD CONSTRAINT `online_links_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `online_links_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `online_links_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `online_registrations`
    ADD CONSTRAINT `online_registrations_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `online_registrations_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `online_registrations_lead_fk` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `online_registrations_link_fk` FOREIGN KEY (`link_id`) REFERENCES `online_links` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `online_registrations_program_fk` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `online_registrations_reviewed_by_fkey` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `online_registrations_slot_fk` FOREIGN KEY (`slot_id`) REFERENCES `time_slots` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `online_registrations_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL;

ALTER TABLE `online_bookings`
    ADD CONSTRAINT `online_bookings_appointment_fk` FOREIGN KEY (`company_id`, `appointment_id`) REFERENCES `appointments` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `online_bookings_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `online_bookings_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `online_bookings_lead_fk` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `online_bookings_link_fk` FOREIGN KEY (`link_id`) REFERENCES `online_links` (`id`) ON DELETE SET NULL;

ALTER TABLE `lifecycle_events`
    ADD CONSTRAINT `lifecycle_events_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `lifecycle_events_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `lifecycle_events_enrollment_fk` FOREIGN KEY (`company_id`, `enrollment_id`) REFERENCES `enrollments` (`company_id`, `id`),
    ADD CONSTRAINT `lifecycle_events_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `payment_attachments`
    ADD CONSTRAINT `payment_attachments_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payment_attachments_payment_fk` FOREIGN KEY (`company_id`, `payment_id`) REFERENCES `payments` (`company_id`, `id`),
    ADD CONSTRAINT `payment_attachments_uploaded_by_fkey` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`);

ALTER TABLE `payroll_item_types`
    ADD CONSTRAINT `payroll_item_types_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `payroll_item_types_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

ALTER TABLE `payroll_extras`
    ADD CONSTRAINT `payroll_extras_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_extras_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_extras_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_extras_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `payroll_share_holds`
    ADD CONSTRAINT `payroll_share_holds_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_share_holds_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_share_holds_run_fk` FOREIGN KEY (`company_id`, `run_id`) REFERENCES `payroll_runs` (`company_id`, `id`) ON DELETE CASCADE,
    ADD CONSTRAINT `payroll_share_holds_student_fk` FOREIGN KEY (`company_id`, `student_id`) REFERENCES `students` (`company_id`, `id`);

ALTER TABLE `payroll_leaves`
    ADD CONSTRAINT `payroll_leaves_branch_fk` FOREIGN KEY (`company_id`, `branch_id`) REFERENCES `branches` (`company_id`, `id`),
    ADD CONSTRAINT `payroll_leaves_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
    ADD CONSTRAINT `payroll_leaves_profile_fk` FOREIGN KEY (`company_id`, `profile_id`) REFERENCES `payroll_profiles` (`company_id`, `id`) ON DELETE CASCADE;

ALTER TABLE `users`
    ADD CONSTRAINT `users_company_id_fkey` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
    ADD CONSTRAINT `users_default_branch_fk` FOREIGN KEY (`company_id`, `default_branch_id`) REFERENCES `branches` (`company_id`, `id`);

-- the accounting package adds these rules on PostgreSQL only
ALTER TABLE `accounting_account_types` ADD CONSTRAINT `acct_types_report_group_chk` CHECK (CAST(`report_group` AS binary) IN ('BalanceSheet', 'IncomeStatement'));
ALTER TABLE `accounting_currencies`
    ADD COLUMN `single_base_flag` tinyint GENERATED ALWAYS AS (CASE WHEN `is_base` THEN 1 END) VIRTUAL INVISIBLE,
    ADD CONSTRAINT `acct_currencies_fx_positive_chk` CHECK (`exchange_rate_to_base` > 0),
    ADD UNIQUE KEY `acct_currencies_single_base_idx` (`single_base_flag`);
ALTER TABLE `accounting_journal_entries` ADD CONSTRAINT `acct_journals_fx_positive_chk` CHECK (`fx_rate_to_base` > 0);
ALTER TABLE `accounting_journal_entry_lines` ADD CONSTRAINT `acct_lines_debit_credit_chk` CHECK ((`debit` > 0 AND `credit` = 0) OR (`credit` > 0 AND `debit` = 0));

-- for searches without company_id: PostgreSQL can use an index that starts with company_id for them, MariaDB reads (and locks) the whole table
ALTER TABLE `attendance` ADD KEY `attendance_date_idx` (`date`);
ALTER TABLE `contact_points` ADD KEY `contact_points_value_only_idx` (`value`);
ALTER TABLE `coupon_redemptions` ADD KEY `coupon_redemptions_coupon_id_only_idx` (`coupon_id`), ADD KEY `coupon_redemptions_offer_id_only_idx` (`offer_id`);
ALTER TABLE `coupon_sends` ADD KEY `coupon_sends_coupon_id_only_idx` (`coupon_id`), ADD KEY `coupon_sends_offer_id_only_idx` (`offer_id`);
ALTER TABLE `enrollment_items` ADD KEY `enrollment_items_capacity_idx` (`room_id`, `slot_id`);
ALTER TABLE `invoices` ADD KEY `invoices_enrollment_id_only_idx` (`enrollment_id`);
ALTER TABLE `leads` ADD KEY `leads_phone_only_idx` (`phone`);
ALTER TABLE `marketing_contacts` ADD KEY `marketing_contacts_phone_only_idx` (`phone`);
ALTER TABLE `payroll_advances` ADD KEY `payroll_advances_profile_id_only_idx` (`profile_id`);
ALTER TABLE `payroll_rules` ADD KEY `payroll_rules_profile_id_only_idx` (`profile_id`);
ALTER TABLE `payroll_run_items` ADD KEY `payroll_run_items_advance_id_only_idx` (`advance_id`), ADD KEY `payroll_run_items_line_id_only_idx` (`line_id`);
ALTER TABLE `payroll_run_lines` ADD KEY `payroll_run_lines_profile_id_only_idx` (`profile_id`);
ALTER TABLE `payroll_security_entries` ADD KEY `payroll_security_entries_profile_id_only_idx` (`profile_id`), ADD KEY `payroll_security_entries_run_id_only_idx` (`run_id`);
ALTER TABLE `payroll_share_basis` ADD KEY `payroll_share_basis_line_id_only_idx` (`line_id`), ADD KEY `payroll_share_basis_run_id_only_idx` (`run_id`);
ALTER TABLE `payroll_share_holds` ADD KEY `payroll_share_holds_run_id_only_idx` (`run_id`);
ALTER TABLE `student_guardians` ADD KEY `student_guardians_guardian_id_only_idx` (`guardian_id`);
ALTER TABLE `student_reminder_settings` ADD KEY `student_reminder_settings_student_id_only_idx` (`student_id`);
