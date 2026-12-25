<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Settings > Form lists > Document types: student_documents.kind holds the code of a lookups row of type 'document_type'. The four kinds the
// program itself uses (photo, CNIC sides, other) are system rows of every institute; stored documents keep their kind.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE lookups DROP CONSTRAINT IF EXISTS lookups_type_check;
ALTER TABLE lookups ADD CONSTRAINT lookups_type_check
    CHECK (type IN ('admission_type', 'computer_knowledge', 'referral_source', 'concession_reason', 'certification_required', 'document_type'));
ALTER TABLE lookups ADD COLUMN IF NOT EXISTS is_system   boolean NOT NULL DEFAULT false;
ALTER TABLE lookups ADD COLUMN IF NOT EXISTS is_required boolean NOT NULL DEFAULT false;

INSERT INTO lookups (id, company_id, type, code, label_en, label_ur, sort, is_system)
SELECT gen_random_uuid(), c.id, 'document_type', v.code, v.en, v.ur, v.sort, true
  FROM companies c
 CROSS JOIN (VALUES ('photo', 'Student photo', 'طالب علم کی تصویر', 1), ('cnic_front', 'CNIC front', 'شناختی کارڈ (سامنے)', 2),
                    ('cnic_back', 'CNIC back', 'شناختی کارڈ (پیچھے)', 3), ('other', 'Other document', 'دیگر دستاویز', 4)) AS v (code, en, ur, sort)
ON CONFLICT (company_id, type, code) DO NOTHING;

ALTER TABLE student_documents DROP CONSTRAINT IF EXISTS student_documents_kind_check;
ALTER TABLE student_documents ALTER COLUMN kind TYPE varchar(30);
ALTER TABLE student_documents ADD CONSTRAINT student_documents_kind_check CHECK (kind ~ '^[a-z][a-z0-9_]*$');
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
UPDATE student_documents SET kind = 'other' WHERE kind NOT IN ('photo', 'cnic_front', 'cnic_back', 'other');
ALTER TABLE student_documents DROP CONSTRAINT IF EXISTS student_documents_kind_check;
ALTER TABLE student_documents ALTER COLUMN kind TYPE varchar(10);
ALTER TABLE student_documents ADD CONSTRAINT student_documents_kind_check CHECK (kind IN ('photo', 'cnic_front', 'cnic_back', 'other'));

DELETE FROM lookups WHERE type = 'document_type';
ALTER TABLE lookups DROP COLUMN IF EXISTS is_required;
ALTER TABLE lookups DROP COLUMN IF EXISTS is_system;
ALTER TABLE lookups DROP CONSTRAINT IF EXISTS lookups_type_check;
ALTER TABLE lookups ADD CONSTRAINT lookups_type_check
    CHECK (type IN ('admission_type', 'computer_knowledge', 'referral_source', 'concession_reason', 'certification_required'));
SQL);
    }
};
