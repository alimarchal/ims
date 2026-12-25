<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Optional proof of a payment (deposit slip, cheque photo, transfer screenshot) on the PRIVATE disk. Several per receipt, addable later;
// the receipt row itself stays immutable. Files are only streamed by PaymentAttachmentController after authorisation.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE TABLE payment_attachments (
    id             uuid PRIMARY KEY,
    company_id     uuid         NOT NULL,
    branch_id      uuid         NOT NULL,
    payment_id     uuid         NOT NULL,
    disk           varchar(20)  NOT NULL DEFAULT 'private',
    path           varchar(255) NOT NULL,
    original_name  varchar(160) NOT NULL,
    mime           varchar(80)  NOT NULL CHECK (mime ~ '^[a-z]+/[a-z0-9.+-]+$'),
    size_bytes     integer      NOT NULL CHECK (size_bytes BETWEEN 1 AND 5242880),
    uploaded_by    bigint       REFERENCES users (id),
    created_at     timestamptz  NOT NULL DEFAULT now(),
    updated_at     timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT payment_attachments_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id),
    CONSTRAINT payment_attachments_payment_fk FOREIGN KEY (company_id, payment_id) REFERENCES payments (company_id, id),
    CONSTRAINT payment_attachments_path_uq UNIQUE (disk, path)
);
CREATE INDEX payment_attachments_payment_fk_idx ON payment_attachments (company_id, payment_id, created_at);
CREATE INDEX payment_attachments_branch_fk_idx ON payment_attachments (company_id, branch_id);
CREATE INDEX payment_attachments_uploaded_by_fk_idx ON payment_attachments (uploaded_by) WHERE uploaded_by IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared('DROP TABLE IF EXISTS payment_attachments');
    }
};
