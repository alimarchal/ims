<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Offers & coupons (docs/guides/promotions.md). An offer wraps ONE discount scheme (the money rule lives in billing, never copied)
// and adds marketing data: wording, scope (branches/programmes/courses), one-per-student, card design.
// Coupons are the codes (shared or one per recipient); sends are the log of offers pushed through the messaging outbox;
// redemptions link a coupon to the enrolment discount it produced (so "redeemed" and the saving are never typed in by hand).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE TABLE offers (
    id                  uuid PRIMARY KEY,
    company_id          uuid         NOT NULL REFERENCES companies (id),
    discount_scheme_id  uuid         NOT NULL,
    name                varchar(80)  NOT NULL CHECK (btrim(name) <> ''),
    headline_en         varchar(80),                      -- NULL = built from the discount ("20% off tuition")
    headline_ur         varchar(120),
    terms_en            varchar(600),
    terms_ur            varchar(600),
    design              varchar(10)  NOT NULL DEFAULT 'classic' CHECK (design IN ('classic', 'bold', 'ticket', 'minimal')),
    accent              varchar(7)   NOT NULL DEFAULT '#0A66C2' CHECK (accent ~ '^#[0-9A-Fa-f]{6}$'),
    one_per_student     boolean      NOT NULL DEFAULT true,
    stackable           boolean      NOT NULL DEFAULT false,
    is_paused           boolean      NOT NULL DEFAULT false,
    created_by          bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at          timestamptz  NOT NULL DEFAULT now(),
    updated_at          timestamptz  NOT NULL DEFAULT now(),
    deleted_at          timestamptz,
    CONSTRAINT offers_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT offers_scheme_fk FOREIGN KEY (company_id, discount_scheme_id) REFERENCES discount_schemes (company_id, id)
);
CREATE UNIQUE INDEX offers_scheme_uq ON offers (company_id, discount_scheme_id) WHERE deleted_at IS NULL;
CREATE INDEX offers_list_idx ON offers (company_id, created_at DESC) WHERE deleted_at IS NULL;

-- scope lists: no rows = everywhere / every programme / every course
CREATE TABLE offer_branches (
    company_id uuid NOT NULL REFERENCES companies (id),
    offer_id   uuid NOT NULL,
    branch_id  uuid NOT NULL,
    PRIMARY KEY (offer_id, branch_id),
    CONSTRAINT offer_branches_offer_fk FOREIGN KEY (company_id, offer_id) REFERENCES offers (company_id, id) ON DELETE CASCADE,
    CONSTRAINT offer_branches_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE INDEX offer_branches_branch_idx ON offer_branches (company_id, branch_id);
CREATE TABLE offer_programs (
    company_id uuid NOT NULL REFERENCES companies (id),
    offer_id   uuid NOT NULL,
    program_id uuid NOT NULL,
    PRIMARY KEY (offer_id, program_id),
    CONSTRAINT offer_programs_offer_fk FOREIGN KEY (company_id, offer_id) REFERENCES offers (company_id, id) ON DELETE CASCADE,
    CONSTRAINT offer_programs_program_fk FOREIGN KEY (company_id, program_id) REFERENCES programs (company_id, id)
);
CREATE INDEX offer_programs_program_idx ON offer_programs (company_id, program_id);
CREATE TABLE offer_courses (
    company_id uuid NOT NULL REFERENCES companies (id),
    offer_id   uuid NOT NULL,
    course_id  uuid NOT NULL,
    PRIMARY KEY (offer_id, course_id),
    CONSTRAINT offer_courses_offer_fk FOREIGN KEY (company_id, offer_id) REFERENCES offers (company_id, id) ON DELETE CASCADE,
    CONSTRAINT offer_courses_course_fk FOREIGN KEY (company_id, course_id) REFERENCES courses (company_id, id)
);
CREATE INDEX offer_courses_course_idx ON offer_courses (company_id, course_id);

-- shared = one code for many people (poster, social media); personal = one code per recipient, single use;
-- batch = a sheet of single-use codes printed for handing out (nobody named yet)
CREATE TABLE coupons (
    id              uuid PRIMARY KEY,
    company_id      uuid         NOT NULL REFERENCES companies (id),
    offer_id        uuid         NOT NULL,
    code            varchar(24)  NOT NULL CHECK (code = upper(code) AND code ~ '^[A-Z0-9-]{4,24}$'),
    kind            varchar(8)   NOT NULL CHECK (kind IN ('shared', 'personal', 'batch')),
    recipient_type  varchar(8)   CHECK (recipient_type IN ('student', 'lead', 'contact')),
    recipient_id    uuid,
    recipient_name  varchar(120),                         -- staff screens only, never on a public page
    max_uses        integer      CHECK (max_uses > 0),    -- NULL = limited only by the offer's own cap
    expires_on      date,                                 -- NULL = the offer's own end date
    is_void         boolean      NOT NULL DEFAULT false,
    created_by      bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT coupons_company_id_id_uq UNIQUE (company_id, id),
    CONSTRAINT coupons_offer_fk FOREIGN KEY (company_id, offer_id) REFERENCES offers (company_id, id),
    CONSTRAINT coupons_recipient_chk CHECK ((kind IN ('shared', 'batch') AND recipient_id IS NULL) OR (kind = 'personal' AND recipient_id IS NOT NULL AND recipient_type IS NOT NULL))
);
-- codes are looked up across institutes by the public page, so they are globally unique
CREATE UNIQUE INDEX coupons_code_uq ON coupons (code);
CREATE UNIQUE INDEX coupons_recipient_uq ON coupons (offer_id, recipient_type, recipient_id) WHERE recipient_id IS NOT NULL;
CREATE INDEX coupons_offer_idx ON coupons (company_id, offer_id, created_at DESC);

-- every attempt to push a coupon to a person; the outbox row says whether it really went out
CREATE TABLE coupon_sends (
    id              uuid PRIMARY KEY,
    company_id      uuid         NOT NULL REFERENCES companies (id),
    branch_id       uuid,
    coupon_id       uuid         NOT NULL,
    offer_id        uuid         NOT NULL,
    recipient_type  varchar(8)   NOT NULL CHECK (recipient_type IN ('student', 'lead', 'contact')),
    recipient_id    uuid         NOT NULL,
    channel         varchar(8)   NOT NULL CHECK (channel IN ('sms', 'whatsapp', 'email')),
    status          varchar(8)   NOT NULL CHECK (status IN ('queued', 'skipped')),
    skip_reason     varchar(60),
    outbox_id       uuid REFERENCES message_outbox (id) ON DELETE SET NULL,
    sent_by         bigint       REFERENCES users (id) ON DELETE SET NULL,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT coupon_sends_coupon_fk FOREIGN KEY (company_id, coupon_id) REFERENCES coupons (company_id, id) ON DELETE CASCADE,
    CONSTRAINT coupon_sends_offer_fk FOREIGN KEY (company_id, offer_id) REFERENCES offers (company_id, id) ON DELETE CASCADE,
    CONSTRAINT coupon_sends_skip_chk CHECK (status <> 'skipped' OR skip_reason IS NOT NULL)
);
CREATE INDEX coupon_sends_coupon_idx ON coupon_sends (company_id, coupon_id);
CREATE INDEX coupon_sends_offer_idx ON coupon_sends (company_id, offer_id, created_at DESC);
CREATE INDEX coupon_sends_recipient_idx ON coupon_sends (company_id, recipient_type, recipient_id);
CREATE INDEX coupon_sends_outbox_idx ON coupon_sends (outbox_id) WHERE outbox_id IS NOT NULL;

CREATE TABLE coupon_redemptions (
    id                      uuid PRIMARY KEY,
    company_id              uuid         NOT NULL REFERENCES companies (id),
    branch_id               uuid         NOT NULL,
    coupon_id               uuid         NOT NULL,
    offer_id                uuid         NOT NULL,
    student_id              uuid         NOT NULL,
    enrollment_id           uuid         NOT NULL,
    enrollment_discount_id  uuid,
    redeemed_at             timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT coupon_redemptions_coupon_fk FOREIGN KEY (company_id, coupon_id) REFERENCES coupons (company_id, id),
    CONSTRAINT coupon_redemptions_offer_fk FOREIGN KEY (company_id, offer_id) REFERENCES offers (company_id, id),
    CONSTRAINT coupon_redemptions_student_fk FOREIGN KEY (company_id, student_id) REFERENCES students (company_id, id),
    CONSTRAINT coupon_redemptions_enrollment_fk FOREIGN KEY (company_id, enrollment_id) REFERENCES enrollments (company_id, id) ON DELETE CASCADE,
    CONSTRAINT coupon_redemptions_discount_fk FOREIGN KEY (company_id, enrollment_discount_id) REFERENCES enrollment_discounts (company_id, id) ON DELETE SET NULL (enrollment_discount_id),
    CONSTRAINT coupon_redemptions_branch_fk FOREIGN KEY (company_id, branch_id) REFERENCES branches (company_id, id)
);
CREATE UNIQUE INDEX coupon_redemptions_enrollment_uq ON coupon_redemptions (enrollment_id, coupon_id);
CREATE INDEX coupon_redemptions_coupon_idx ON coupon_redemptions (company_id, coupon_id);
CREATE INDEX coupon_redemptions_offer_idx ON coupon_redemptions (company_id, offer_id, redeemed_at DESC);
CREATE INDEX coupon_redemptions_student_idx ON coupon_redemptions (company_id, student_id, offer_id);
CREATE INDEX coupon_redemptions_branch_idx ON coupon_redemptions (company_id, branch_id);
CREATE INDEX coupon_redemptions_discount_idx ON coupon_redemptions (company_id, enrollment_discount_id) WHERE enrollment_discount_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared('DROP TABLE IF EXISTS coupon_redemptions, coupon_sends, coupons, offer_courses, offer_programs, offer_branches, offers CASCADE');
    }
};
