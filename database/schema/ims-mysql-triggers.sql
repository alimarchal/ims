-- Triggers of the IMS tables for MariaDB and MySQL, separated by a line with $$.
-- They keep the same rules, error codes and message keys as the PostgreSQL trigger functions and exclusion constraints.
-- CAST(.. AS binary): a change of capital letters or accents only is a change too.
CREATE TRIGGER `student_status_history_no_update_trg` BEFORE UPDATE ON `student_status_history` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '42501' SET MESSAGE_TEXT = 'append_only: student_status_history rows cannot be changed or deleted';
END
$$
CREATE TRIGGER `student_status_history_no_delete_trg` BEFORE DELETE ON `student_status_history` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '42501' SET MESSAGE_TEXT = 'append_only: student_status_history rows cannot be changed or deleted';
END
$$
CREATE TRIGGER `lifecycle_events_no_update_trg` BEFORE UPDATE ON `lifecycle_events` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '42501' SET MESSAGE_TEXT = 'append_only: lifecycle_events rows cannot be changed or deleted';
END
$$
CREATE TRIGGER `lifecycle_events_no_delete_trg` BEFORE DELETE ON `lifecycle_events` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '42501' SET MESSAGE_TEXT = 'append_only: lifecycle_events rows cannot be changed or deleted';
END
$$
CREATE TRIGGER `payments_no_delete_trg` BEFORE DELETE ON `payments` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'delete_forbidden: payments rows are voided, never deleted';
END
$$
CREATE TRIGGER `refunds_no_delete_trg` BEFORE DELETE ON `refunds` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'delete_forbidden: refunds rows are voided, never deleted';
END
$$
CREATE TRIGGER `students_lookup_types_insert_trg` BEFORE INSERT ON `students` FOR EACH ROW
BEGIN
    IF NEW.`referral_source_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`referral_source_id` AND `type` = 'referral_source') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: referral_source_id is not a referral_source';
    END IF;
    IF NEW.`admission_type_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`admission_type_id` AND `type` = 'admission_type') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: admission_type_id is not a admission_type';
    END IF;
    IF NEW.`computer_knowledge_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`computer_knowledge_id` AND `type` = 'computer_knowledge') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: computer_knowledge_id is not a computer_knowledge';
    END IF;
    IF NEW.`certification_required_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`certification_required_id` AND `type` = 'certification_required') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: certification_required_id is not a certification_required';
    END IF;
END
$$
CREATE TRIGGER `enrollment_discounts_reason_type_insert_trg` BEFORE INSERT ON `enrollment_discounts` FOR EACH ROW
BEGIN
    IF NEW.`concession_reason_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`concession_reason_id` AND `type` = 'concession_reason') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: concession_reason_id is not a concession_reason';
    END IF;
END
$$
CREATE TRIGGER `students_lookup_types_update_trg` BEFORE UPDATE ON `students` FOR EACH ROW
BEGIN
    IF NEW.`referral_source_id` IS NOT NULL AND NOT (NEW.`referral_source_id` <=> OLD.`referral_source_id`) AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`referral_source_id` AND `type` = 'referral_source') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: referral_source_id is not a referral_source';
    END IF;
    IF NEW.`admission_type_id` IS NOT NULL AND NOT (NEW.`admission_type_id` <=> OLD.`admission_type_id`) AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`admission_type_id` AND `type` = 'admission_type') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: admission_type_id is not a admission_type';
    END IF;
    IF NEW.`computer_knowledge_id` IS NOT NULL AND NOT (NEW.`computer_knowledge_id` <=> OLD.`computer_knowledge_id`) AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`computer_knowledge_id` AND `type` = 'computer_knowledge') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: computer_knowledge_id is not a computer_knowledge';
    END IF;
    IF NEW.`certification_required_id` IS NOT NULL AND NOT (NEW.`certification_required_id` <=> OLD.`certification_required_id`) AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`certification_required_id` AND `type` = 'certification_required') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: certification_required_id is not a certification_required';
    END IF;
END
$$
CREATE TRIGGER `enrollment_discounts_reason_type_update_trg` BEFORE UPDATE ON `enrollment_discounts` FOR EACH ROW
BEGIN
    IF NEW.`concession_reason_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `lookups` WHERE `id` = NEW.`concession_reason_id` AND `type` = 'concession_reason') THEN
        SIGNAL SQLSTATE '23514' SET MESSAGE_TEXT = 'lookup_type_mismatch: concession_reason_id is not a concession_reason';
    END IF;
END
$$
CREATE TRIGGER `invoices_before_insert_trg` BEFORE INSERT ON `invoices` FOR EACH ROW
BEGIN
    IF NEW.`status` IN ('issued', 'partial', 'paid') THEN
        SET NEW.`status` = CASE
            WHEN NEW.`paid_amount` >= NEW.`subtotal` - NEW.`discount_total` + NEW.`fine_total` THEN 'paid'
            WHEN NEW.`paid_amount` > 0 THEN 'partial'
            ELSE 'issued' END;
    END IF;
END
$$
CREATE TRIGGER `invoices_before_update_trg` BEFORE UPDATE ON `invoices` FOR EACH ROW
BEGIN
    IF OLD.`status` = 'void' THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_void: a void invoice cannot change';
    END IF;
    IF NEW.`student_id` <> OLD.`student_id` OR NEW.`branch_id` <> OLD.`branch_id`
       OR (OLD.`number` IS NOT NULL AND NOT (CAST(NEW.`number` AS binary) <=> CAST(OLD.`number` AS binary))) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_immutable: student, branch and number of an invoice cannot change';
    END IF;
    IF OLD.`status` <> 'scheduled' AND NEW.`status` = 'scheduled' THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_immutable: an issued invoice cannot go back to scheduled';
    END IF;
    IF NEW.`status` IN ('issued', 'partial', 'paid') THEN
        SET NEW.`status` = CASE
            WHEN NEW.`paid_amount` >= NEW.`subtotal` - NEW.`discount_total` + NEW.`fine_total` THEN 'paid'
            WHEN NEW.`paid_amount` > 0 THEN 'partial'
            ELSE 'issued' END;
    END IF;
END
$$
CREATE TRIGGER `invoices_before_delete_trg` BEFORE DELETE ON `invoices` FOR EACH ROW
BEGIN
    IF OLD.`status` <> 'scheduled' OR OLD.`paid_amount` > 0 THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_delete_forbidden: void the invoice instead of deleting it';
    END IF;
END
$$
CREATE TRIGGER `invoice_lines_guard_insert_trg` BEFORE INSERT ON `invoice_lines` FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM `invoices` WHERE `id` = NEW.`invoice_id` AND (`status` = 'void' OR (`status` = 'paid' AND `paid_amount` > 0))) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_locked: lines of a paid or void invoice cannot change';
    END IF;
END
$$
CREATE TRIGGER `invoice_lines_totals_insert_trg` AFTER INSERT ON `invoice_lines` FOR EACH ROW
BEGIN
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(CASE WHEN t.`kind` <> 'fine' THEN l.`qty` * l.`unit_amount` ELSE 0 END), 0) AS sub,
                   COALESCE(SUM(l.`discount_amount`), 0) AS disc,
                   COALESCE(SUM(CASE WHEN t.`kind` = 'fine' THEN l.`qty` * l.`unit_amount` ELSE 0 END), 0) AS fine
              FROM `invoice_lines` l JOIN `fee_types` t ON t.`id` = l.`fee_type_id`
             WHERE l.`invoice_id` = NEW.`invoice_id`) s
       SET i.`subtotal` = s.sub, i.`discount_total` = s.disc, i.`fine_total` = s.fine, i.`updated_at` = NOW(6)
     WHERE i.`id` = NEW.`invoice_id` AND NOT (i.`subtotal` = s.sub AND i.`discount_total` = s.disc AND i.`fine_total` = s.fine);
END
$$
CREATE TRIGGER `invoice_lines_guard_update_trg` BEFORE UPDATE ON `invoice_lines` FOR EACH ROW
BEGIN
    IF NEW.`invoice_id` <> OLD.`invoice_id` THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_locked: a line cannot move to another invoice';
    END IF;
    IF EXISTS (SELECT 1 FROM `invoices` WHERE `id` = NEW.`invoice_id` AND (`status` = 'void' OR (`status` = 'paid' AND `paid_amount` > 0))) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_locked: lines of a paid or void invoice cannot change';
    END IF;
END
$$
CREATE TRIGGER `invoice_lines_totals_update_trg` AFTER UPDATE ON `invoice_lines` FOR EACH ROW
BEGIN
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(CASE WHEN t.`kind` <> 'fine' THEN l.`qty` * l.`unit_amount` ELSE 0 END), 0) AS sub,
                   COALESCE(SUM(l.`discount_amount`), 0) AS disc,
                   COALESCE(SUM(CASE WHEN t.`kind` = 'fine' THEN l.`qty` * l.`unit_amount` ELSE 0 END), 0) AS fine
              FROM `invoice_lines` l JOIN `fee_types` t ON t.`id` = l.`fee_type_id`
             WHERE l.`invoice_id` = NEW.`invoice_id`) s
       SET i.`subtotal` = s.sub, i.`discount_total` = s.disc, i.`fine_total` = s.fine, i.`updated_at` = NOW(6)
     WHERE i.`id` = NEW.`invoice_id` AND NOT (i.`subtotal` = s.sub AND i.`discount_total` = s.disc AND i.`fine_total` = s.fine);
END
$$
CREATE TRIGGER `invoice_lines_guard_delete_trg` BEFORE DELETE ON `invoice_lines` FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM `invoices` WHERE `id` = OLD.`invoice_id` AND (`status` = 'void' OR (`status` = 'paid' AND `paid_amount` > 0))) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'invoice_locked: lines of a paid or void invoice cannot change';
    END IF;
END
$$
CREATE TRIGGER `invoice_lines_totals_delete_trg` AFTER DELETE ON `invoice_lines` FOR EACH ROW
BEGIN
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(CASE WHEN t.`kind` <> 'fine' THEN l.`qty` * l.`unit_amount` ELSE 0 END), 0) AS sub,
                   COALESCE(SUM(l.`discount_amount`), 0) AS disc,
                   COALESCE(SUM(CASE WHEN t.`kind` = 'fine' THEN l.`qty` * l.`unit_amount` ELSE 0 END), 0) AS fine
              FROM `invoice_lines` l JOIN `fee_types` t ON t.`id` = l.`fee_type_id`
             WHERE l.`invoice_id` = OLD.`invoice_id`) s
       SET i.`subtotal` = s.sub, i.`discount_total` = s.disc, i.`fine_total` = s.fine, i.`updated_at` = NOW(6)
     WHERE i.`id` = OLD.`invoice_id` AND NOT (i.`subtotal` = s.sub AND i.`discount_total` = s.disc AND i.`fine_total` = s.fine);
END
$$
CREATE TRIGGER `payment_allocations_after_insert_trg` AFTER INSERT ON `payment_allocations` FOR EACH ROW
BEGIN
    DECLARE v_amount decimal(14,2);
    DECLARE v_status varchar(6);
    DECLARE v_used decimal(14,2);
    DECLARE v_message varchar(128);
    IF NOT EXISTS (SELECT 1 FROM `payments` p JOIN `invoices` i ON i.`id` = NEW.`invoice_id`
                    WHERE p.`id` = NEW.`payment_id` AND p.`status` = 'posted' AND i.`status` <> 'void' AND i.`student_id` = p.`student_id`) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'allocation_invalid: payment must be posted, invoice not void, both of the same student';
    END IF;
    SELECT `amount`, `status` INTO v_amount, v_status FROM `payments` WHERE `id` = NEW.`payment_id` FOR UPDATE;
    IF v_status = 'posted' THEN
        SELECT COALESCE((SELECT SUM(`amount`) FROM `payment_allocations` WHERE `payment_id` = NEW.`payment_id`), 0)
             + COALESCE((SELECT SUM(`amount`) FROM `refunds` WHERE `payment_id` = NEW.`payment_id` AND `status` = 'posted'), 0) INTO v_used;
        IF v_used > v_amount THEN
            SET v_message = CONCAT('payment_overallocated: ', v_used, ' allocated/refunded exceeds payment amount ', v_amount);
            SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = v_message;
        END IF;
    END IF;
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(a.`amount`), 0) AS paid FROM `payment_allocations` a JOIN `payments` p ON p.`id` = a.`payment_id`
             WHERE a.`invoice_id` = NEW.`invoice_id` AND p.`status` = 'posted') s
       SET i.`paid_amount` = s.paid, i.`updated_at` = NOW(6)
     WHERE i.`id` = NEW.`invoice_id` AND i.`paid_amount` <> s.paid;
END
$$
CREATE TRIGGER `payment_allocations_after_update_trg` AFTER UPDATE ON `payment_allocations` FOR EACH ROW
BEGIN
    DECLARE v_amount decimal(14,2);
    DECLARE v_status varchar(6);
    DECLARE v_used decimal(14,2);
    DECLARE v_message varchar(128);
    IF NOT EXISTS (SELECT 1 FROM `payments` p JOIN `invoices` i ON i.`id` = NEW.`invoice_id`
                    WHERE p.`id` = NEW.`payment_id` AND p.`status` = 'posted' AND i.`status` <> 'void' AND i.`student_id` = p.`student_id`) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'allocation_invalid: payment must be posted, invoice not void, both of the same student';
    END IF;
    SELECT `amount`, `status` INTO v_amount, v_status FROM `payments` WHERE `id` = NEW.`payment_id` FOR UPDATE;
    IF v_status = 'posted' THEN
        SELECT COALESCE((SELECT SUM(`amount`) FROM `payment_allocations` WHERE `payment_id` = NEW.`payment_id`), 0)
             + COALESCE((SELECT SUM(`amount`) FROM `refunds` WHERE `payment_id` = NEW.`payment_id` AND `status` = 'posted'), 0) INTO v_used;
        IF v_used > v_amount THEN
            SET v_message = CONCAT('payment_overallocated: ', v_used, ' allocated/refunded exceeds payment amount ', v_amount);
            SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = v_message;
        END IF;
    END IF;
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(a.`amount`), 0) AS paid FROM `payment_allocations` a JOIN `payments` p ON p.`id` = a.`payment_id`
             WHERE a.`invoice_id` = NEW.`invoice_id` AND p.`status` = 'posted') s
       SET i.`paid_amount` = s.paid, i.`updated_at` = NOW(6)
     WHERE i.`id` = NEW.`invoice_id` AND i.`paid_amount` <> s.paid;
    IF OLD.`invoice_id` <> NEW.`invoice_id` THEN
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(a.`amount`), 0) AS paid FROM `payment_allocations` a JOIN `payments` p ON p.`id` = a.`payment_id`
             WHERE a.`invoice_id` = OLD.`invoice_id` AND p.`status` = 'posted') s
       SET i.`paid_amount` = s.paid, i.`updated_at` = NOW(6)
     WHERE i.`id` = OLD.`invoice_id` AND i.`paid_amount` <> s.paid;
    END IF;
END
$$
CREATE TRIGGER `payment_allocations_after_delete_trg` AFTER DELETE ON `payment_allocations` FOR EACH ROW
BEGIN
    UPDATE `invoices` i
      JOIN (SELECT COALESCE(SUM(a.`amount`), 0) AS paid FROM `payment_allocations` a JOIN `payments` p ON p.`id` = a.`payment_id`
             WHERE a.`invoice_id` = OLD.`invoice_id` AND p.`status` = 'posted') s
       SET i.`paid_amount` = s.paid, i.`updated_at` = NOW(6)
     WHERE i.`id` = OLD.`invoice_id` AND i.`paid_amount` <> s.paid;
END
$$
CREATE TRIGGER `payments_before_update_trg` BEFORE UPDATE ON `payments` FOR EACH ROW
BEGIN
    IF OLD.`status` = 'void' THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'payment_void: a void payment cannot change';
    END IF;
    IF NOT (NEW.`company_id` <=> OLD.`company_id` AND NEW.`branch_id` <=> OLD.`branch_id` AND CAST(NEW.`number` AS binary) <=> CAST(OLD.`number` AS binary) AND NEW.`student_id` <=> OLD.`student_id` AND NEW.`received_on` <=> OLD.`received_on` AND CAST(NEW.`method` AS binary) <=> CAST(OLD.`method` AS binary) AND NEW.`amount` <=> OLD.`amount` AND NEW.`received_by` <=> OLD.`received_by`) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'payment_immutable: void the receipt and enter a new one';
    END IF;
    IF NEW.`status` = 'void' AND EXISTS (SELECT 1 FROM `refunds` WHERE `payment_id` = OLD.`id` AND `status` = 'posted') THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'payment_has_refunds: void the refunds of the payment first';
    END IF;
END
$$
CREATE TRIGGER `payments_after_void_trg` AFTER UPDATE ON `payments` FOR EACH ROW
BEGIN
    IF OLD.`status` <> NEW.`status` THEN
        UPDATE `invoices` i
          JOIN (SELECT a.`invoice_id`, SUM(CASE WHEN p.`status` = 'posted' THEN a.`amount` ELSE 0 END) AS paid
                  FROM `payment_allocations` a JOIN `payments` p ON p.`id` = a.`payment_id`
                 WHERE a.`invoice_id` IN (SELECT x.`invoice_id` FROM `payment_allocations` x WHERE x.`payment_id` = NEW.`id`)
                 GROUP BY a.`invoice_id`) s ON s.`invoice_id` = i.`id`
           SET i.`paid_amount` = s.paid, i.`updated_at` = NOW(6)
         WHERE i.`paid_amount` <> s.paid;
    END IF;
END
$$
CREATE TRIGGER `refunds_before_insert_trg` BEFORE INSERT ON `refunds` FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM `payments` WHERE `id` = NEW.`payment_id` AND `status` = 'posted') THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'refund_invalid: only a posted payment can be refunded';
    END IF;
END
$$
CREATE TRIGGER `refunds_before_update_trg` BEFORE UPDATE ON `refunds` FOR EACH ROW
BEGIN
    IF OLD.`status` = 'void' THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'refund_void: a void refund cannot change';
    END IF;
    IF NOT (NEW.`company_id` <=> OLD.`company_id` AND NEW.`branch_id` <=> OLD.`branch_id` AND CAST(NEW.`number` AS binary) <=> CAST(OLD.`number` AS binary) AND NEW.`payment_id` <=> OLD.`payment_id` AND CAST(NEW.`method` AS binary) <=> CAST(OLD.`method` AS binary) AND NEW.`amount` <=> OLD.`amount` AND NEW.`refunded_on` <=> OLD.`refunded_on`) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'refund_immutable: void the refund and enter a new one';
    END IF;
END
$$
CREATE TRIGGER `refunds_after_insert_trg` AFTER INSERT ON `refunds` FOR EACH ROW
BEGIN
    DECLARE v_amount decimal(14,2);
    DECLARE v_status varchar(6);
    DECLARE v_used decimal(14,2);
    DECLARE v_message varchar(128);
    SELECT `amount`, `status` INTO v_amount, v_status FROM `payments` WHERE `id` = NEW.`payment_id` FOR UPDATE;
    IF v_status = 'posted' THEN
        SELECT COALESCE((SELECT SUM(`amount`) FROM `payment_allocations` WHERE `payment_id` = NEW.`payment_id`), 0)
             + COALESCE((SELECT SUM(`amount`) FROM `refunds` WHERE `payment_id` = NEW.`payment_id` AND `status` = 'posted'), 0) INTO v_used;
        IF v_used > v_amount THEN
            SET v_message = CONCAT('payment_overallocated: ', v_used, ' allocated/refunded exceeds payment amount ', v_amount);
            SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = v_message;
        END IF;
    END IF;
END
$$
CREATE TRIGGER `certificate_issues_no_delete_trg` BEFORE DELETE ON `certificate_issues` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'certificate_immutable: certificates are revoked, never deleted';
END
$$
CREATE TRIGGER `certificate_issues_guard_trg` BEFORE UPDATE ON `certificate_issues` FOR EACH ROW
BEGIN
    IF OLD.`revoked_at` IS NOT NULL THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'certificate_immutable: the certificate is already revoked';
    END IF;
    IF NOT (NEW.`company_id` <=> OLD.`company_id` AND NEW.`branch_id` <=> OLD.`branch_id` AND NEW.`enrollment_id` <=> OLD.`enrollment_id` AND NEW.`template_id` <=> OLD.`template_id` AND CAST(NEW.`serial` AS binary) <=> CAST(OLD.`serial` AS binary) AND CAST(NEW.`verify_code` AS binary) <=> CAST(OLD.`verify_code` AS binary) AND NEW.`issued_on` <=> OLD.`issued_on` AND CAST(NEW.`grade` AS binary) <=> CAST(OLD.`grade` AS binary) AND NEW.`snapshot` <=> OLD.`snapshot` AND NEW.`issued_by` <=> OLD.`issued_by`) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'certificate_immutable: an issued certificate can only be revoked (issue a new one instead)';
    END IF;
END
$$
CREATE TRIGGER `cash_closings_no_delete_trg` BEFORE DELETE ON `cash_closings` FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'day_closed: a cash closing is final and cannot be changed or deleted';
END
$$
CREATE TRIGGER `cash_closings_guard_trg` BEFORE UPDATE ON `cash_closings` FOR EACH ROW
BEGIN
    -- the only change allowed is opening the day again, once; what was counted and signed off stays
    IF OLD.`reopened_at` IS NOT NULL OR NEW.`reopened_at` IS NULL
       OR NOT (NEW.`id` <=> OLD.`id` AND NEW.`company_id` <=> OLD.`company_id` AND NEW.`branch_id` <=> OLD.`branch_id` AND NEW.`business_date` <=> OLD.`business_date` AND NEW.`expected_cash` <=> OLD.`expected_cash` AND NEW.`counted_cash` <=> OLD.`counted_cash` AND CAST(NEW.`note` AS binary) <=> CAST(OLD.`note` AS binary) AND NEW.`closed_by` <=> OLD.`closed_by` AND NEW.`created_at` <=> OLD.`created_at`) THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'day_closed: a cash closing is final and cannot be changed or deleted';
    END IF;
END
$$
CREATE TRIGGER `enrollment_item_teachers_not_lead_insert_trg` BEFORE INSERT ON `enrollment_item_teachers` FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM `enrollment_items` ei JOIN `enrollments` e ON e.`id` = ei.`enrollment_id`
                WHERE ei.`id` = NEW.`enrollment_item_id` AND COALESCE(ei.`teacher_id`, e.`teacher_id`) = NEW.`teacher_id`) THEN
        SIGNAL SQLSTATE '23505' SET MESSAGE_TEXT = 'teacher_duplicate: this teacher already leads this course run';
    END IF;
END
$$
CREATE TRIGGER `enrollment_item_teachers_not_lead_update_trg` BEFORE UPDATE ON `enrollment_item_teachers` FOR EACH ROW
BEGIN
    IF NEW.`teacher_id` <> OLD.`teacher_id` AND EXISTS (SELECT 1 FROM `enrollment_items` ei JOIN `enrollments` e ON e.`id` = ei.`enrollment_id`
                WHERE ei.`id` = NEW.`enrollment_item_id` AND COALESCE(ei.`teacher_id`, e.`teacher_id`) = NEW.`teacher_id`) THEN
        SIGNAL SQLSTATE '23505' SET MESSAGE_TEXT = 'teacher_duplicate: this teacher already leads this course run';
    END IF;
END
$$
CREATE TRIGGER `enrollments_completed_final_trg` BEFORE UPDATE ON `enrollments` FOR EACH ROW
BEGIN
    IF OLD.`status` = 'completed' AND NEW.`status` <> 'completed' AND COALESCE(@ims_allow_reopen, '') <> 'on' THEN
        SIGNAL SQLSTATE 'P0001' SET MESSAGE_TEXT = 'enrollment_completed_final: the enrolment is completed and cannot be reopened';
    END IF;
END
$$
CREATE TRIGGER `time_slots_no_overlap_insert_trg` AFTER INSERT ON `time_slots` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    IF NEW.`is_active` THEN
        SELECT COUNT(*) INTO v_clash FROM `time_slots` o
         WHERE o.`id` <> NEW.`id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`is_active` AND o.`starts_at` < NEW.`ends_at` AND o.`ends_at` > NEW.`starts_at` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "time_slots_no_overlap"';
        END IF;
    END IF;
END
$$
CREATE TRIGGER `time_slots_no_overlap_update_trg` AFTER UPDATE ON `time_slots` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    IF NEW.`is_active` THEN
        SELECT COUNT(*) INTO v_clash FROM `time_slots` o
         WHERE o.`id` <> NEW.`id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`is_active` AND o.`starts_at` < NEW.`ends_at` AND o.`ends_at` > NEW.`starts_at` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "time_slots_no_overlap"';
        END IF;
    END IF;
END
$$
CREATE TRIGGER `fee_rates_no_overlap_insert_trg` AFTER INSERT ON `fee_rates` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `fee_rates` o
         WHERE o.`id` <> NEW.`id` AND o.`company_id` <=> NEW.`company_id` AND o.`fee_type_id` <=> NEW.`fee_type_id` AND o.`course_id` <=> NEW.`course_id` AND o.`program_id` <=> NEW.`program_id` AND o.`pace_plan_id` <=> NEW.`pace_plan_id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`effective_from` <= COALESCE(NEW.`effective_to`, '9999-12-31') AND COALESCE(o.`effective_to`, '9999-12-31') >= NEW.`effective_from` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "fee_rates_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `fee_rates_no_overlap_update_trg` AFTER UPDATE ON `fee_rates` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `fee_rates` o
         WHERE o.`id` <> NEW.`id` AND o.`company_id` <=> NEW.`company_id` AND o.`fee_type_id` <=> NEW.`fee_type_id` AND o.`course_id` <=> NEW.`course_id` AND o.`program_id` <=> NEW.`program_id` AND o.`pace_plan_id` <=> NEW.`pace_plan_id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`effective_from` <= COALESCE(NEW.`effective_to`, '9999-12-31') AND COALESCE(o.`effective_to`, '9999-12-31') >= NEW.`effective_from` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "fee_rates_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `late_fee_rules_no_overlap_insert_trg` AFTER INSERT ON `late_fee_rules` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `late_fee_rules` o
         WHERE o.`id` <> NEW.`id` AND o.`company_id` <=> NEW.`company_id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`effective_from` <= COALESCE(NEW.`effective_to`, '9999-12-31') AND COALESCE(o.`effective_to`, '9999-12-31') >= NEW.`effective_from` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "late_fee_rules_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `late_fee_rules_no_overlap_update_trg` AFTER UPDATE ON `late_fee_rules` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `late_fee_rules` o
         WHERE o.`id` <> NEW.`id` AND o.`company_id` <=> NEW.`company_id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`effective_from` <= COALESCE(NEW.`effective_to`, '9999-12-31') AND COALESCE(o.`effective_to`, '9999-12-31') >= NEW.`effective_from` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "late_fee_rules_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `payroll_rules_no_overlap_insert_trg` AFTER INSERT ON `payroll_rules` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `payroll_rules` o
         WHERE o.`id` <> NEW.`id` AND o.`company_id` <=> NEW.`company_id` AND o.`profile_id` <=> NEW.`profile_id` AND o.`kind` <=> NEW.`kind` AND o.`branch_id` <=> NEW.`branch_id` AND o.`course_id` <=> NEW.`course_id` AND o.`program_id` <=> NEW.`program_id` AND o.`student_id` <=> NEW.`student_id` AND o.`enrollment_id` <=> NEW.`enrollment_id` AND COALESCE(o.`label`, '') = COALESCE(NEW.`label`, '') AND o.`effective_from` <= COALESCE(NEW.`effective_to`, '9999-12-31') AND COALESCE(o.`effective_to`, '9999-12-31') >= NEW.`effective_from` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_rules_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `payroll_rules_no_overlap_update_trg` AFTER UPDATE ON `payroll_rules` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `payroll_rules` o
         WHERE o.`id` <> NEW.`id` AND o.`company_id` <=> NEW.`company_id` AND o.`profile_id` <=> NEW.`profile_id` AND o.`kind` <=> NEW.`kind` AND o.`branch_id` <=> NEW.`branch_id` AND o.`course_id` <=> NEW.`course_id` AND o.`program_id` <=> NEW.`program_id` AND o.`student_id` <=> NEW.`student_id` AND o.`enrollment_id` <=> NEW.`enrollment_id` AND COALESCE(o.`label`, '') = COALESCE(NEW.`label`, '') AND o.`effective_from` <= COALESCE(NEW.`effective_to`, '9999-12-31') AND COALESCE(o.`effective_to`, '9999-12-31') >= NEW.`effective_from` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_rules_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `payroll_runs_no_overlap_insert_trg` AFTER INSERT ON `payroll_runs` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    IF NEW.`only_profile_id` IS NULL THEN
        SELECT COUNT(*) INTO v_clash FROM `payroll_runs` o
         WHERE o.`id` <> NEW.`id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`only_profile_id` IS NULL AND o.`starts_on` <= NEW.`ends_on` AND o.`ends_on` >= NEW.`starts_on` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_runs_no_overlap"';
        END IF;
    END IF;
END
$$
CREATE TRIGGER `payroll_runs_no_overlap_update_trg` AFTER UPDATE ON `payroll_runs` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    IF NEW.`only_profile_id` IS NULL THEN
        SELECT COUNT(*) INTO v_clash FROM `payroll_runs` o
         WHERE o.`id` <> NEW.`id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`only_profile_id` IS NULL AND o.`starts_on` <= NEW.`ends_on` AND o.`ends_on` >= NEW.`starts_on` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_runs_no_overlap"';
        END IF;
    END IF;
END
$$
CREATE TRIGGER `payroll_runs_only_no_overlap_insert_trg` AFTER INSERT ON `payroll_runs` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    IF NEW.`only_profile_id` IS NOT NULL THEN
        SELECT COUNT(*) INTO v_clash FROM `payroll_runs` o
         WHERE o.`id` <> NEW.`id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`only_profile_id` <=> NEW.`only_profile_id` AND o.`starts_on` <= NEW.`ends_on` AND o.`ends_on` >= NEW.`starts_on` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_runs_only_no_overlap"';
        END IF;
    END IF;
END
$$
CREATE TRIGGER `payroll_runs_only_no_overlap_update_trg` AFTER UPDATE ON `payroll_runs` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    IF NEW.`only_profile_id` IS NOT NULL THEN
        SELECT COUNT(*) INTO v_clash FROM `payroll_runs` o
         WHERE o.`id` <> NEW.`id` AND o.`branch_id` <=> NEW.`branch_id` AND o.`only_profile_id` <=> NEW.`only_profile_id` AND o.`starts_on` <= NEW.`ends_on` AND o.`ends_on` >= NEW.`starts_on` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_runs_only_no_overlap"';
        END IF;
    END IF;
END
$$
CREATE TRIGGER `payroll_leaves_no_overlap_insert_trg` AFTER INSERT ON `payroll_leaves` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `payroll_leaves` o
         WHERE o.`id` <> NEW.`id` AND o.`profile_id` <=> NEW.`profile_id` AND o.`starts_on` <= NEW.`ends_on` AND o.`ends_on` >= NEW.`starts_on` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_leaves_no_overlap"';
        END IF;
    END;
END
$$
CREATE TRIGGER `payroll_leaves_no_overlap_update_trg` AFTER UPDATE ON `payroll_leaves` FOR EACH ROW
BEGIN
    DECLARE v_clash int DEFAULT 0;
    BEGIN
        SELECT COUNT(*) INTO v_clash FROM `payroll_leaves` o
         WHERE o.`id` <> NEW.`id` AND o.`profile_id` <=> NEW.`profile_id` AND o.`starts_on` <= NEW.`ends_on` AND o.`ends_on` >= NEW.`starts_on` LOCK IN SHARE MODE;
        IF v_clash > 0 THEN
            SIGNAL SQLSTATE '23P01' SET MESSAGE_TEXT = 'conflicting key value violates exclusion constraint "payroll_leaves_no_overlap"';
        END IF;
    END;
END
$$
-- PostgreSQL empties only the id of these (company_id, id) foreign keys when the row is deleted; MySQL cannot, so its keys hold only the id
CREATE TRIGGER `appointments_same_company_insert_trg` BEFORE INSERT ON `appointments` FOR EACH ROW
BEGIN
    IF NEW.`lead_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `leads` WHERE `id` = NEW.`lead_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "appointments_lead_fk": the row is missing or of another company';
    END IF;
    IF NEW.`room_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `rooms` WHERE `id` = NEW.`room_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "appointments_room_fk": the row is missing or of another company';
    END IF;
    IF NEW.`student_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `students` WHERE `id` = NEW.`student_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "appointments_student_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `appointments_same_company_update_trg` BEFORE UPDATE ON `appointments` FOR EACH ROW
BEGIN
    IF NEW.`lead_id` IS NOT NULL AND NOT (NEW.`lead_id` <=> OLD.`lead_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `leads` WHERE `id` = NEW.`lead_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "appointments_lead_fk": the row is missing or of another company';
    END IF;
    IF NEW.`room_id` IS NOT NULL AND NOT (NEW.`room_id` <=> OLD.`room_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `rooms` WHERE `id` = NEW.`room_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "appointments_room_fk": the row is missing or of another company';
    END IF;
    IF NEW.`student_id` IS NOT NULL AND NOT (NEW.`student_id` <=> OLD.`student_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `students` WHERE `id` = NEW.`student_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "appointments_student_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `coupon_redemptions_same_company_insert_trg` BEFORE INSERT ON `coupon_redemptions` FOR EACH ROW
BEGIN
    IF NEW.`enrollment_discount_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `enrollment_discounts` WHERE `id` = NEW.`enrollment_discount_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "coupon_redemptions_discount_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `coupon_redemptions_same_company_update_trg` BEFORE UPDATE ON `coupon_redemptions` FOR EACH ROW
BEGIN
    IF NEW.`enrollment_discount_id` IS NOT NULL AND NOT (NEW.`enrollment_discount_id` <=> OLD.`enrollment_discount_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `enrollment_discounts` WHERE `id` = NEW.`enrollment_discount_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "coupon_redemptions_discount_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `leads_same_company_insert_trg` BEFORE INSERT ON `leads` FOR EACH ROW
BEGIN
    IF NEW.`student_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `students` WHERE `id` = NEW.`student_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "leads_student_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `leads_same_company_update_trg` BEFORE UPDATE ON `leads` FOR EACH ROW
BEGIN
    IF NEW.`student_id` IS NOT NULL AND NOT (NEW.`student_id` <=> OLD.`student_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `students` WHERE `id` = NEW.`student_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "leads_student_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `marketing_contacts_same_company_insert_trg` BEFORE INSERT ON `marketing_contacts` FOR EACH ROW
BEGIN
    IF NEW.`import_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `marketing_imports` WHERE `id` = NEW.`import_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "marketing_contacts_import_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `marketing_contacts_same_company_update_trg` BEFORE UPDATE ON `marketing_contacts` FOR EACH ROW
BEGIN
    IF NEW.`import_id` IS NOT NULL AND NOT (NEW.`import_id` <=> OLD.`import_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `marketing_imports` WHERE `id` = NEW.`import_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "marketing_contacts_import_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `message_outbox_same_company_insert_trg` BEFORE INSERT ON `message_outbox` FOR EACH ROW
BEGIN
    IF NEW.`template_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `message_templates` WHERE `id` = NEW.`template_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "message_outbox_template_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `message_outbox_same_company_update_trg` BEFORE UPDATE ON `message_outbox` FOR EACH ROW
BEGIN
    IF NEW.`template_id` IS NOT NULL AND NOT (NEW.`template_id` <=> OLD.`template_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `message_templates` WHERE `id` = NEW.`template_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "message_outbox_template_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `online_bookings_same_company_insert_trg` BEFORE INSERT ON `online_bookings` FOR EACH ROW
BEGIN
    IF NEW.`lead_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `leads` WHERE `id` = NEW.`lead_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_bookings_lead_fk": the row is missing or of another company';
    END IF;
    IF NEW.`link_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `online_links` WHERE `id` = NEW.`link_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_bookings_link_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `online_bookings_same_company_update_trg` BEFORE UPDATE ON `online_bookings` FOR EACH ROW
BEGIN
    IF NEW.`lead_id` IS NOT NULL AND NOT (NEW.`lead_id` <=> OLD.`lead_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `leads` WHERE `id` = NEW.`lead_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_bookings_lead_fk": the row is missing or of another company';
    END IF;
    IF NEW.`link_id` IS NOT NULL AND NOT (NEW.`link_id` <=> OLD.`link_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `online_links` WHERE `id` = NEW.`link_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_bookings_link_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `online_registrations_same_company_insert_trg` BEFORE INSERT ON `online_registrations` FOR EACH ROW
BEGIN
    IF NEW.`lead_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `leads` WHERE `id` = NEW.`lead_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_lead_fk": the row is missing or of another company';
    END IF;
    IF NEW.`link_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `online_links` WHERE `id` = NEW.`link_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_link_fk": the row is missing or of another company';
    END IF;
    IF NEW.`program_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `programs` WHERE `id` = NEW.`program_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_program_fk": the row is missing or of another company';
    END IF;
    IF NEW.`slot_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `time_slots` WHERE `id` = NEW.`slot_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_slot_fk": the row is missing or of another company';
    END IF;
    IF NEW.`student_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `students` WHERE `id` = NEW.`student_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_student_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `online_registrations_same_company_update_trg` BEFORE UPDATE ON `online_registrations` FOR EACH ROW
BEGIN
    IF NEW.`lead_id` IS NOT NULL AND NOT (NEW.`lead_id` <=> OLD.`lead_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `leads` WHERE `id` = NEW.`lead_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_lead_fk": the row is missing or of another company';
    END IF;
    IF NEW.`link_id` IS NOT NULL AND NOT (NEW.`link_id` <=> OLD.`link_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `online_links` WHERE `id` = NEW.`link_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_link_fk": the row is missing or of another company';
    END IF;
    IF NEW.`program_id` IS NOT NULL AND NOT (NEW.`program_id` <=> OLD.`program_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `programs` WHERE `id` = NEW.`program_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_program_fk": the row is missing or of another company';
    END IF;
    IF NEW.`slot_id` IS NOT NULL AND NOT (NEW.`slot_id` <=> OLD.`slot_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `time_slots` WHERE `id` = NEW.`slot_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_slot_fk": the row is missing or of another company';
    END IF;
    IF NEW.`student_id` IS NOT NULL AND NOT (NEW.`student_id` <=> OLD.`student_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `students` WHERE `id` = NEW.`student_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "online_registrations_student_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `payroll_run_items_same_company_insert_trg` BEFORE INSERT ON `payroll_run_items` FOR EACH ROW
BEGIN
    IF NEW.`rule_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `payroll_rules` WHERE `id` = NEW.`rule_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "payroll_run_items_rule_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `payroll_run_items_same_company_update_trg` BEFORE UPDATE ON `payroll_run_items` FOR EACH ROW
BEGIN
    IF NEW.`rule_id` IS NOT NULL AND NOT (NEW.`rule_id` <=> OLD.`rule_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `payroll_rules` WHERE `id` = NEW.`rule_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "payroll_run_items_rule_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `payroll_share_basis_same_company_insert_trg` BEFORE INSERT ON `payroll_share_basis` FOR EACH ROW
BEGIN
    IF NEW.`rule_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `payroll_rules` WHERE `id` = NEW.`rule_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "payroll_share_basis_rule_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `payroll_share_basis_same_company_update_trg` BEFORE UPDATE ON `payroll_share_basis` FOR EACH ROW
BEGIN
    IF NEW.`rule_id` IS NOT NULL AND NOT (NEW.`rule_id` <=> OLD.`rule_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `payroll_rules` WHERE `id` = NEW.`rule_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "payroll_share_basis_rule_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `program_courses_same_company_insert_trg` BEFORE INSERT ON `program_courses` FOR EACH ROW
BEGIN
    IF NEW.`elective_group_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `program_elective_groups` WHERE `id` = NEW.`elective_group_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "program_courses_elective_group_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE TRIGGER `program_courses_same_company_update_trg` BEFORE UPDATE ON `program_courses` FOR EACH ROW
BEGIN
    IF NEW.`elective_group_id` IS NOT NULL AND NOT (NEW.`elective_group_id` <=> OLD.`elective_group_id` AND NEW.`company_id` = OLD.`company_id`) AND NOT EXISTS (SELECT 1 FROM `program_elective_groups` WHERE `id` = NEW.`elective_group_id` AND `company_id` = NEW.`company_id`) THEN
        SIGNAL SQLSTATE '23503' SET MESSAGE_TEXT = 'foreign key constraint "program_courses_elective_group_fk": the row is missing or of another company';
    END IF;
END
$$
CREATE OR REPLACE VIEW `enrollment_item_teacher_links` AS
SELECT ei.`company_id`, ei.`id` AS `enrollment_item_id`, COALESCE(ei.`teacher_id`, e.`teacher_id`) AS `teacher_id`, CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `role`, 1 AS `is_lead`
  FROM `enrollment_items` ei JOIN `enrollments` e ON e.`id` = ei.`enrollment_id`
 WHERE COALESCE(ei.`teacher_id`, e.`teacher_id`) IS NOT NULL
UNION ALL
SELECT t.`company_id`, t.`enrollment_item_id`, t.`teacher_id`, t.`role`, 0 AS `is_lead` FROM `enrollment_item_teachers` t
