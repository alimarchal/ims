<?php

namespace App\Services\Audit;

/**
 * Words of the audit log. An event code is `<thing>.<what happened>` ("fee_type.updated"): the first part names the thing and its area of
 * the program, the last part the action. New events need no entry here when their action is known; an unknown one is still shown as words.
 *
 * Urdu verbs are built with "کو / میں" so that they fit every noun and person regardless of gender.
 */
final class AuditVocabulary
{
    /** area => [English, Urdu] */
    public const AREAS = [
        'access' => ['Users & sign-in', 'صارفین اور لاگ اِن'],
        'institute' => ['Institute & settings', 'ادارہ اور ترتیبات'],
        'students' => ['Students', 'طلبہ'],
        'admissions' => ['Leads & online', 'داخلہ پوچھ گچھ اور آن لائن'],
        'academics' => ['Courses & classes', 'کورسز اور کلاسیں'],
        'fees' => ['Fees & billing', 'فیس اور وصولی'],
        'accounts' => ['Accounts & payroll', 'اکاؤنٹس اور تنخواہ'],
        'certificates' => ['Certificates', 'اسناد'],
        'messages' => ['Messages & reports', 'پیغامات اور رپورٹس'],
    ];

    /** first part of the event => [area, English noun, Urdu noun] */
    public const THINGS = [
        'auth' => ['access', 'the account', 'اکاؤنٹ'],
        'user' => ['access', 'the user', 'صارف'],
        'role' => ['access', 'the role', 'کردار'],
        'teacher' => ['access', 'the teacher', 'استاد'],
        'company' => ['institute', 'the institute', 'ادارہ'],
        'branch' => ['institute', 'the branch', 'برانچ'],
        'settings' => ['institute', 'the settings', 'ترتیبات'],
        'form_list' => ['institute', 'the form list', 'فارم کی فہرست'],
        'audit' => ['institute', 'the audit log', 'آڈٹ لاگ'],
        'student' => ['students', 'the student', 'طالب علم'],
        'students' => ['students', 'students', 'طلبہ'],
        'enrollment' => ['students', 'the enrolment', 'داخلہ'],
        'lead' => ['admissions', 'the lead', 'لیڈ'],
        'crm' => ['admissions', 'the lead', 'لیڈ'],
        'online' => ['admissions', 'the online registration', 'آن لائن رجسٹریشن'],
        'course' => ['academics', 'the course', 'کورس'],
        'program' => ['academics', 'the program', 'پروگرام'],
        'catalog' => ['academics', 'the course catalog', 'کورس کیٹلاگ'],
        'pace_plan' => ['academics', 'the pace plan', 'رفتار پلان'],
        'room' => ['academics', 'the room', 'کمرہ'],
        'room_rules' => ['academics', 'the room rules', 'کمروں کے اصول'],
        'time_slot' => ['academics', 'the time slot', 'وقت کا سلاٹ'],
        'holiday' => ['academics', 'the holiday', 'چھٹی'],
        'calendar' => ['academics', 'the calendar', 'کیلنڈر'],
        'schedule' => ['academics', 'the class schedule', 'کلاس شیڈول'],
        'attendance' => ['academics', 'the attendance', 'حاضری'],
        'marks' => ['academics', 'the marks', 'نمبر'],
        'fee_type' => ['fees', 'the fee type', 'فیس کی قسم'],
        'fee_rate' => ['fees', 'the fee rate', 'فیس کا ریٹ'],
        'fee_revision' => ['fees', 'the fee revision', 'فیس کی نظرثانی'],
        'late_fee_rule' => ['fees', 'the late fee rule', 'لیٹ فیس کا اصول'],
        'discount_scheme' => ['fees', 'the discount scheme', 'رعایتی اسکیم'],
        'offer' => ['fees', 'the offer', 'آفر'],
        'coupon' => ['fees', 'the coupon', 'کوپن'],
        'invoice' => ['fees', 'the invoice', 'انوائس'],
        'payment' => ['fees', 'the receipt', 'رسید'],
        'refund' => ['fees', 'the refund', 'رقم واپسی'],
        'billing' => ['fees', 'the fee document', 'فیس کی دستاویز'],
        'cashbook' => ['fees', 'the cash book', 'کیش بک'],
        'accounting' => ['accounts', 'the voucher', 'واؤچر'],
        'payroll' => ['accounts', 'the payroll', 'پے رول'],
        'certificate' => ['certificates', 'the certificate', 'سند'],
        'messaging' => ['messages', 'the message settings', 'پیغامات کی ترتیبات'],
        'message' => ['messages', 'the message', 'پیغام'],
        'reminders' => ['messages', 'reminders', 'یاد دہانیاں'],
        'fee_day' => ['messages', 'the fee day messages', 'فیس کے دن کے پیغامات'],
        'report' => ['messages', 'the report', 'رپورٹ'],
    ];

    /** action => [tone, English, Urdu] */
    public const ACTIONS = [
        'created' => ['success', 'Added', 'اندراج'],
        'updated' => ['accent', 'Changed', 'تبدیلی'],
        'removed' => ['danger', 'Removed or voided', 'حذف یا منسوخ'],
        'access' => ['warning', 'Access & security', 'رسائی اور سیکیورٹی'],
        'money' => ['success', 'Money', 'رقم'],
        'sent' => ['info', 'Sent or printed', 'بھیجا یا پرنٹ کیا'],
        'signin' => ['neutral', 'Sign-in', 'لاگ اِن'],
        'other' => ['neutral', 'Other', 'دیگر'],
    ];

    /** last part of the event => [action, English verb, Urdu verb after the noun, sensitive] */
    public const VERBS = [
        'created' => ['created', 'added', 'کا اندراج کیا'],
        'added' => ['created', 'added', 'کا اندراج کیا'],
        'admitted' => ['created', 'admitted', 'کو داخل کیا'],
        'issued' => ['created', 'issued', 'کو جاری کیا'],
        'reissued' => ['created', 'reissued', 'کو دوبارہ جاری کیا'],
        'imported' => ['created', 'imported', 'کو درآمد کیا'],
        'loaded' => ['created', 'loaded', 'کو لوڈ کیا'],
        'uploaded' => ['created', 'uploaded', 'کو اپ لوڈ کیا'],
        'activated' => ['updated', 'activated', 'کو فعال کیا'],
        'deactivated' => ['updated', 'deactivated', 'کو غیر فعال کیا', true],
        'restored' => ['updated', 'restored', 'کو بحال کیا'],
        'updated' => ['updated', 'changed', 'میں تبدیلی کی'],
        'edited' => ['updated', 'edited', 'میں ترمیم کی'],
        'changed' => ['updated', 'changed', 'میں تبدیلی کی'],
        'corrected' => ['updated', 'corrected', 'کی درستی کی'],
        'renamed' => ['updated', 'renamed', 'کا نام تبدیل کیا'],
        'reordered' => ['updated', 'changed the order of', 'کی ترتیب تبدیل کی'],
        'saved' => ['updated', 'saved', 'کو محفوظ کیا'],
        'applied' => ['updated', 'applied', 'کو لاگو کیا'],
        'reversed' => ['removed', 'reversed', 'کو واپس کیا', true],
        'approved' => ['updated', 'approved', 'کو منظور کیا'],
        'rejected' => ['removed', 'rejected', 'کو مسترد کیا'],
        'confirmed' => ['updated', 'confirmed', 'کی تصدیق کی'],
        'paused' => ['updated', 'paused', 'کو روک دیا'],
        'resumed' => ['updated', 'resumed', 'کو دوبارہ شروع کیا'],
        'frozen' => ['updated', 'froze', 'کو منجمد کیا'],
        'transferred' => ['updated', 'transferred', 'کو منتقل کیا', true],
        'archived' => ['removed', 'archived', 'کو محفوظ خانے میں رکھا', true],
        'shifted' => ['updated', 'moved', 'کو آگے پیچھے کیا'],
        'entered' => ['updated', 'entered', 'کا اندراج کیا'],
        'received' => ['created', 'received', 'کو وصول کیا'],
        'closed' => ['money', 'closed', 'کو بند کیا'],
        'posted' => ['money', 'recorded', 'کا اندراج کیا'],
        'waived' => ['updated', 'waived', 'کو معاف کیا', true],
        'moved' => ['updated', 'moved', 'کو منتقل کیا', true],
        'reopened' => ['updated', 'opened again', 'کو دوبارہ کھولا', true],
        'voided' => ['removed', 'voided', 'کو منسوخ کیا', true],
        'revoked' => ['removed', 'revoked', 'کو منسوخ کیا', true],
        'deleted' => ['removed', 'deleted', 'کو حذف کیا', true],
        'removed' => ['removed', 'removed', 'کو ہٹایا', true],
        'sent' => ['sent', 'sent', 'کو بھیجا'],
        'printed' => ['sent', 'printed', 'کو پرنٹ کیا'],
        'exported' => ['sent', 'exported', 'کو ایکسپورٹ کیا', true],
        'cancelled' => ['removed', 'cancelled', 'کو منسوخ کیا'],
        'rescheduled' => ['updated', 'moved', 'کا وقت تبدیل کیا'],
        'adjusted' => ['updated', 'adjusted', 'میں تبدیلی کی'],
        'given' => ['money', 'paid', 'کی ادائیگی کی'],
        'ended' => ['updated', 'ended', 'کو ختم کیا'],
        'unposted' => ['removed', 'took back', 'کو واپس کیا', true],
        'paid' => ['money', 'recorded', 'کا اندراج کیا'],
        'refunded' => ['money', 'recorded', 'کا اندراج کیا'],
        // whole endings that are not one word
        'login' => ['signin', 'signed in', 'لاگ اِن کیا'],
        'logout' => ['signin', 'signed out', 'لاگ آؤٹ کیا'],
        'switched' => ['signin', 'switched to', 'کو منتخب کیا'],
        'password_changed' => ['access', 'changed the password', 'اپنا پاس ورڈ تبدیل کیا', true],
        'password_reset' => ['access', 'reset the password of', 'کا پاس ورڈ دوبارہ مقرر کیا', true],
        'two_factor_enabled' => ['access', 'turned on two-step sign-in', 'دو مرحلہ لاگ اِن آن کیا'],
        'two_factor_disabled' => ['access', 'turned off two-step sign-in', 'دو مرحلہ لاگ اِن بند کیا', true],
        'access_changed' => ['access', 'changed the access of', 'کے اختیارات تبدیل کیے', true],
        'permissions_changed' => ['access', 'changed the permissions of', 'کے اختیارات تبدیل کیے', true],
        'profile_updated' => ['updated', 'changed the profile of', 'کے پروفائل میں تبدیلی کی'],
        'profile_shared' => ['sent', 'shared the profile of', 'کا پروفائل شیئر کیا'],
        'status_changed' => ['updated', 'changed the status of', 'کی حیثیت تبدیل کی'],
        'contacts_updated' => ['updated', 'changed the contacts of', 'کے رابطے تبدیل کیے'],
        'guardians_updated' => ['updated', 'changed the guardians of', 'کے سرپرست تبدیل کیے'],
        'document_uploaded' => ['created', 'added a document to', 'کی دستاویز اپ لوڈ کی'],
        'document_deleted' => ['removed', 'deleted a document of', 'کی دستاویز حذف کی', true],
        'document_sent' => ['sent', 'sent', 'کو بھیجا'],
        'history_printed' => ['sent', 'printed the history of', 'کی تاریخ پرنٹ کی'],
        'note_deleted' => ['removed', 'deleted a note of', 'کا نوٹ حذف کیا', true],
        'note_edited' => ['updated', 'edited a note of', 'کے نوٹ میں ترمیم کی'],
        'cards_printed' => ['sent', 'printed ID cards of', 'کے شناختی کارڈ پرنٹ کیے'],
        'composition' => ['updated', 'changed the courses of', 'کے کورسز تبدیل کیے'],
        'courses_changed' => ['updated', 'changed the courses of', 'کے کورسز تبدیل کیے'],
        'teachers' => ['updated', 'changed the teachers of', 'کے اساتذہ تبدیل کیے'],
        'transferred_in' => ['updated', 'transferred in', 'کو منتقلی سے وصول کیا'],
        'transferred_out' => ['updated', 'transferred out', 'کو دوسری جگہ منتقل کیا'],
        'retake' => ['updated', 'recorded a retake for', 'میں دوبارہ امتحان کا اندراج کیا'],
        'calendar_shift' => ['updated', 'moved later (closed day)', 'کی تاریخیں چھٹی کی وجہ سے آگے کیں'],
        'calendar_return' => ['updated', 'brought back (day open again)', 'کی تاریخیں واپس کیں (دن دوبارہ کھلا)'],
        'schedules_shifted' => ['updated', 'moved later', 'آگے کیں'],
        'schedules_returned' => ['updated', 'brought back', 'واپس کیں'],
        'weekly_off_changed' => ['updated', 'changed the weekly off days in', 'میں ہفتہ وار چھٹی تبدیل کی'],
        'pakistan_loaded' => ['created', 'loaded the public holidays as', 'کی سرکاری فہرست لوڈ کی'],
        'settings_changed' => ['updated', 'changed the settings of', 'کی ترتیبات تبدیل کیں'],
        'settings_updated' => ['updated', 'changed', 'میں تبدیلی کی'],
        'settings_saved' => ['updated', 'changed the settings of', 'کی ترتیبات تبدیل کیں'],
        'default_template_changed' => ['updated', 'changed the default design of', 'کا بنیادی ڈیزائن تبدیل کیا'],
        'pdf_restored' => ['updated', 'restored the PDF of', 'کی پی ڈی ایف بحال کی'],
        'voucher_posted' => ['money', 'posted', 'کو پوسٹ کیا'],
        'voucher_reversed' => ['removed', 'reversed', 'کو واپس کیا', true],
        'value_added' => ['created', 'added a value to', 'میں اندراج شامل کیا'],
        'value_updated' => ['updated', 'changed a value in', 'کا ایک اندراج تبدیل کیا'],
        'value_activated' => ['updated', 'activated a value in', 'کا ایک اندراج فعال کیا'],
        'value_deactivated' => ['updated', 'deactivated a value in', 'کا ایک اندراج غیر فعال کیا'],
        'student' => ['sent', 'sent', 'کو بھیجا'],
    ];

    /** Whole events whose noun differs from their first part: event => [English noun, Urdu noun, verb key] */
    public const SPECIAL = [
        'holiday.pakistan_loaded' => ['the public holidays of Pakistan', 'پاکستان کی سرکاری چھٹیاں', 'loaded'],
        'calendar.schedules_shifted' => ['the class and fee dates because of a closed day', 'بند دن کی وجہ سے کلاسوں اور فیس کی تاریخیں', 'schedules_shifted'],
        'calendar.schedules_returned' => ['the class and fee dates because a day is open again', 'دن دوبارہ کھلنے پر کلاسوں اور فیس کی تاریخیں', 'schedules_returned'],
        'calendar.weekly_off_changed' => ['the weekly off days', 'ہفتہ وار چھٹی', 'changed'],
        'invoice.fine_waived' => ['the late fee of the invoice', 'انوائس کی لیٹ فیس', 'waived'],
        'invoice.due_date_changed' => ['the due date of the invoice', 'انوائس کی آخری تاریخ', 'changed'],
        'payment.advance_moved' => ['the advance of a student to another branch', 'دوسری برانچ میں طالب علم کی پیشگی رقم', 'moved'],
        'cashbook.reopened' => ['the closed day', 'بند دن', 'reopened'],
        'billing.document_sent' => ['the fee document', 'فیس کی دستاویز', 'sent'],
        'marks.retake' => ['a retake', 'دوبارہ امتحان', 'entered'],
        'online.booking_created' => ['the test booking', 'ٹیسٹ کی بکنگ', 'created'],
        'online.booking_cancelled' => ['the test booking', 'ٹیسٹ کی بکنگ', 'voided'],
        'online.booking_rescheduled' => ['the test booking', 'ٹیسٹ کی بکنگ', 'updated'],
        'online.link_created' => ['the campaign link', 'مہم لنک', 'created'],
        'enrollment.manual_discount' => ['a manual discount on the enrolment', 'داخلے پر دستی رعایت', 'approved'],
        'students.bulk_status' => ['the status of several students', 'کئی طلبہ کی حیثیت', 'changed'],
        'online.link_updated' => ['the campaign link', 'مہم لنک', 'updated'],
        'online.registration_received' => ['an online registration', 'آن لائن رجسٹریشن', 'received'],
        'online.registration_approved' => ['the online registration', 'آن لائن رجسٹریشن', 'approved'],
        'online.registration_edited' => ['the online registration', 'آن لائن رجسٹریشن', 'edited'],
        'online.registration_rejected' => ['the online registration', 'آن لائن رجسٹریشن', 'rejected'],
        'online.settings_updated' => ['the public pages', 'پبلک صفحات', 'updated'],
        'payroll.absence_saved' => ['staff absences', 'عملے کی غیر حاضری', 'saved'],
        'payroll.adjusted' => ['a salary adjustment', 'تنخواہ کی ایڈجسٹمنٹ', 'added'],
        'payroll.adjustment_removed' => ['a salary adjustment', 'تنخواہ کی ایڈجسٹمنٹ', 'removed'],
        'payroll.advance_given' => ['a salary advance', 'تنخواہ کا ایڈوانس', 'posted'],
        'payroll.advance_voided' => ['the salary advance', 'تنخواہ کا ایڈوانس', 'voided'],
        'payroll.profile_created' => ['the staff profile', 'اسٹاف پروفائل', 'created'],
        'payroll.profile_updated' => ['the staff profile', 'اسٹاف پروفائل', 'updated'],
        'payroll.rule_added' => ['the pay rule', 'تنخواہ کا اصول', 'added'],
        'payroll.rule_deleted' => ['the pay rule', 'تنخواہ کا اصول', 'deleted'],
        'payroll.rule_ended' => ['the pay rule', 'تنخواہ کا اصول', 'closed'],
        'payroll.run_created' => ['the salary sheet', 'تنخواہ شیٹ', 'created'],
        'payroll.run_deleted' => ['the salary sheet', 'تنخواہ شیٹ', 'deleted'],
        'payroll.run_posted' => ['the salary sheet', 'تنخواہ شیٹ', 'posted'],
        'payroll.run_unposted' => ['the salary sheet', 'تنخواہ شیٹ', 'reversed'],
        'payroll.salary_paid' => ['a salary payment', 'تنخواہ کی ادائیگی', 'posted'],
        'payroll.security_refunded' => ['a security refund', 'سیکیورٹی کی واپسی', 'posted'],
        'payroll.setup_saved' => ['the pay setup', 'تنخواہ کی ترتیب', 'saved'],
        'payroll.item_type_saved' => ['an earning or deduction name', 'آمدنی یا کٹوتی کا نام', 'saved'],
        'payroll.share_left_out' => ['a student in the fee share', 'فیس کے حصے میں طالب علم', 'removed'],
        'payroll.share_put_back' => ['a student in the fee share', 'فیس کے حصے میں طالب علم', 'added'],
        'payroll.made_by_hand' => ['a payslip by hand', 'ہاتھ سے پے سلپ', 'saved'],
        'payroll.back_to_automatic' => ['a payslip by hand', 'ہاتھ سے پے سلپ', 'removed'],
        'payroll.approved_alone' => ['one payslip', 'ایک پے سلپ', 'posted'],
        'payroll.leave_saved' => ['staff absences', 'عملے کی غیر حاضری', 'saved'],
        'payroll.leave_removed' => ['staff absences', 'عملے کی غیر حاضری', 'removed'],
        'payroll.weights_saved' => ['the teacher shares', 'اساتذہ کے حصے', 'saved'],
    ];

    /** Fields of the before / after table: key => [English, Urdu]; other keys are shown as words. */
    public const FIELDS = [
        'name' => ['Name', 'نام'], 'name_ur' => ['Name (Urdu)', 'نام (اردو)'], 'label_en' => ['Name', 'نام'], 'label_ur' => ['Name (Urdu)', 'نام (اردو)'],
        'code' => ['Code', 'کوڈ'], 'amount' => ['Amount', 'رقم'], 'is_active' => ['Active', 'فعال'], 'status' => ['Status', 'حیثیت'], 'status_id' => ['Status', 'حیثیت'],
        'reason' => ['Reason', 'وجہ'], 'phone' => ['Phone', 'فون'], 'email' => ['E-mail', 'ای میل'], 'address' => ['Address', 'پتہ'], 'roles' => ['Roles', 'کردار'],
        'branches' => ['Branches', 'برانچیں'], 'branch_id' => ['Branch', 'برانچ'], 'permissions' => ['Permissions', 'اختیارات'], 'sort' => ['Order', 'ترتیب'],
        'value' => ['Value', 'مقدار'], 'type' => ['Type', 'قسم'], 'kind' => ['Kind', 'قسم'], 'number' => ['Number', 'نمبر'], 'date' => ['Date', 'تاریخ'],
        'effective_from' => ['From', 'سے'], 'effective_to' => ['Until', 'تک'], 'first_name' => ['First name', 'پہلا نام'], 'last_name' => ['Last name', 'آخری نام'],
        'dob' => ['Date of birth', 'تاریخ پیدائش'], 'cnic' => ['CNIC', 'شناختی کارڈ'], 'gender' => ['Gender', 'جنس'], 'city' => ['City', 'شہر'], 'list' => ['List', 'فہرست'],
        'region' => ['Region', 'علاقہ'], 'color' => ['Colour', 'رنگ'], 'method' => ['Method', 'طریقہ'], 'total' => ['Total', 'کل'], 'rows' => ['Rows', 'قطاریں'],
        'capacity' => ['Capacity', 'گنجائش'], 'hours_per_day' => ['Hours per day', 'روزانہ گھنٹے'], 'credit_hours' => ['Credit hours', 'کریڈٹ آورز'],
        'locale.timezone' => ['Time zone', 'ٹائم زون'], 'billing.manual_discount_enabled' => ['Manual discount', 'دستی رعایت'],
        'billing.manual_discount_max_percent' => ['Highest manual discount (%)', 'زیادہ سے زیادہ دستی رعایت (%)'],
        'security.two_factor_required' => ['Two-step sign-in required', 'دو مرحلہ لاگ اِن لازمی'],
        'security.password_max_age_days' => ['Password lifetime (days)', 'پاس ورڈ کی مدت (دن)'],
        'calendar.weekly_off_days' => ['Weekly off days', 'ہفتہ وار چھٹی'],
        'billing.holiday_moves_due' => ['Move fee dates when a holiday is added', 'چھٹی شامل ہونے پر فیس کی تاریخیں آگے کریں'],
        'billing.holiday_returns_due' => ['Bring fee dates back when a holiday is removed', 'چھٹی ختم ہونے پر فیس کی تاریخیں واپس لائیں'],
        'enrollments' => ['Enrolments', 'داخلے'], 'runs' => ['Courses', 'کورس'],
        'students_later' => ['Students whose fee dates moved later', 'طلبہ جن کی فیس کی تاریخ آگے ہوئی'], 'students_back' => ['Students whose fee dates came back', 'طلبہ جن کی فیس کی تاریخ واپس آئی'],
        'kept_late' => ['Kept late: seat taken', 'نشست نہ ہونے سے تاریخ آگے ہی رہی'],
    ];

    /** Record types: class name => [English, Urdu] */
    public const TYPES = [
        'User' => ['User', 'صارف'], 'Role' => ['Role', 'کردار'], 'Branch' => ['Branch', 'برانچ'], 'Company' => ['Institute', 'ادارہ'], 'Student' => ['Student', 'طالب علم'],
        'Enrollment' => ['Enrolment', 'داخلہ'], 'Course' => ['Course', 'کورس'], 'Program' => ['Program', 'پروگرام'], 'FeeType' => ['Fee type', 'فیس کی قسم'],
        'FeeRate' => ['Fee rate', 'فیس کا ریٹ'], 'FeeRevision' => ['Fee revision', 'فیس کی نظرثانی'], 'DiscountScheme' => ['Discount scheme', 'رعایتی اسکیم'],
        'Offer' => ['Offer', 'آفر'], 'Coupon' => ['Coupon', 'کوپن'], 'Invoice' => ['Invoice', 'انوائس'], 'Payment' => ['Receipt', 'رسید'], 'Refund' => ['Refund', 'رقم واپسی'],
        'Room' => ['Room', 'کمرہ'], 'TimeSlot' => ['Time slot', 'وقت کا سلاٹ'], 'PacePlan' => ['Pace plan', 'رفتار پلان'], 'Holiday' => ['Holiday', 'چھٹی'],
        'CertificateIssue' => ['Certificate', 'سند'], 'Lead' => ['Lead', 'لیڈ'], 'OnlineRegistration' => ['Online registration', 'آن لائن رجسٹریشن'],
        'OnlineLink' => ['Campaign link', 'مہم لنک'], 'PayrollRun' => ['Salary sheet', 'تنخواہ شیٹ'], 'PayrollProfile' => ['Staff profile', 'اسٹاف پروفائل'],
        'District' => ['District', 'ضلع'], 'Qualification' => ['Qualification', 'تعلیمی قابلیت'], 'PhoneNetwork' => ['Phone network', 'فون نیٹ ورک'],
        'StudentStatus' => ['Student status', 'طالب علم کی حیثیت'], 'Lookup' => ['Form list value', 'فارم کی فہرست کا اندراج'], 'BloodGroup' => ['Blood group', 'بلڈ گروپ'],
    ];

    /** Form lists (App\Support\Lists\FormLists): key => [English, Urdu] */
    public const LISTS = [
        'districts' => ['Districts', 'اضلاع'], 'qualifications' => ['Qualifications', 'تعلیمی قابلیت'], 'phone_networks' => ['Phone networks', 'فون نیٹ ورک'],
        'admission_type' => ['Admission types', 'داخلے کی اقسام'], 'computer_knowledge' => ['Computer knowledge', 'کمپیوٹر کا علم'],
        'referral_source' => ['Referral sources', 'ادارے کے بارے میں کیسے پتا چلا'], 'certification_required' => ['Certificate required', 'سند کی ضرورت'],
        'document_type' => ['Document types', 'دستاویزات کی اقسام'],
        'concession_reason' => ['Concession reasons', 'رعایت کی وجوہات'], 'student_statuses' => ['Student statuses', 'طلبہ کی حیثیتیں'], 'blood_groups' => ['Blood groups', 'بلڈ گروپ'],
    ];

    /** @return array{0: string, 1: string, 2: string, 3: bool} action, English verb, Urdu verb, sensitive */
    public static function verb(string $event): array
    {
        $last = self::last(isset(self::SPECIAL[$event]) ? 'x.'.self::SPECIAL[$event][2] : $event);
        $v = self::VERBS[$last] ?? null;

        if ($v === null) {
            // "registration_approved" -> "approved"
            $v = self::VERBS[substr((string) strrchr('_'.$last, '_'), 1)] ?? null;
        }

        return $v === null ? ['other', self::words($last), '('.self::words($last).')', false] : [$v[0], $v[1], $v[2], $v[3] ?? false];
    }

    public static function area(string $event): string
    {
        return self::THINGS[strtok($event, '.')][0] ?? 'institute';
    }

    /** Nouns of an event. @return array{0: string, 1: string} */
    public static function noun(string $event): array
    {
        $prefix = (string) strtok($event, '.');

        return isset(self::SPECIAL[$event])
            ? [self::SPECIAL[$event][0], self::SPECIAL[$event][1]]
            : (isset(self::THINGS[$prefix]) ? [self::THINGS[$prefix][1], self::THINGS[$prefix][2]] : [self::words($prefix), self::words($prefix)]);
    }

    /** One readable sentence in both languages. $name is the record ("Tuition"), already plain text. @return array{en: string, ur: string} */
    public static function sentence(string $event, ?string $actor, ?string $name): array
    {
        $en = $actor ?? 'The system';
        $ur = $actor ?? 'سسٹم';
        [, $verbEn, $verbUr] = self::verb($event);

        // things people do to their own account have no object
        if (str_starts_with($event, 'auth.') && self::isKnown($event)) {
            return ['en' => "{$en} {$verbEn}", 'ur' => "{$ur} نے {$verbUr}"];
        }

        [$nounEn, $nounUr] = self::noun($event);
        $name = $name !== null && $name !== '' ? $name : null;

        return [
            'en' => trim("{$en} {$verbEn} {$nounEn}".($name ? " {$name}" : '')),
            'ur' => trim("{$ur} نے {$nounUr}".($name ? " {$name}" : '')." {$verbUr}"),
        ];
    }

    public static function isKnown(string $event): bool
    {
        return self::verb($event)[0] !== 'other' && isset(self::THINGS[(string) strtok($event, '.')]);
    }

    /** @return array{en: string, ur: string} */
    public static function field(string $key): array
    {
        $f = self::FIELDS[$key] ?? self::FIELDS[self::last($key)] ?? null;

        return $f ? ['en' => $f[0], 'ur' => $f[1]] : ['en' => ucfirst(self::words(self::last($key))), 'ur' => ucfirst(self::words(self::last($key)))];
    }

    /** @return array{en: string, ur: string} */
    public static function type(string $class): array
    {
        $base = class_basename($class);
        $t = self::TYPES[$base] ?? null;
        $words = ucfirst(strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $base)));

        return ['en' => $t[0] ?? $words, 'ur' => $t[1] ?? $words];
    }

    private static function last(string $event): string
    {
        return substr((string) strrchr('.'.$event, '.'), 1);
    }

    private static function words(string $code): string
    {
        return trim(str_replace(['_id', '_'], ['', ' '], $code));
    }
}
