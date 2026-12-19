<?php

namespace App\Services\Messaging;

use App\Models\Messaging\MessageTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The default message catalogue (English + Urdu). Seeded per company on first use; staff edit the copies in Messages > Templates.
 * Placeholders use {name}; the supported ones are listed in PLACEHOLDERS (with sample values for the live preview).
 */
final class TemplateDefaults
{
    /** @var array<string, array{en: string, ur: string, sample: string}> */
    public const PLACEHOLDERS = [
        'student_name' => ['en' => 'Student name', 'ur' => 'طالب علم کا نام', 'sample' => 'Ayesha Khan'],
        'amount' => ['en' => 'Amount', 'ur' => 'رقم', 'sample' => 'Rs 4,500'],
        'due_date' => ['en' => 'Due date', 'ur' => 'آخری تاریخ', 'sample' => '25-Dec-2026'],
        'balance' => ['en' => 'Balance', 'ur' => 'بقایا', 'sample' => 'Rs 2,500'],
        'institute' => ['en' => 'Institute', 'ur' => 'ادارہ', 'sample' => 'Demo Institute'],
        'branch' => ['en' => 'Branch', 'ur' => 'برانچ', 'sample' => 'Main Branch'],
        'receipt_no' => ['en' => 'Receipt number', 'ur' => 'رسید نمبر', 'sample' => 'RC-26-0042'],
        'receipt_link' => ['en' => 'Receipt link', 'ur' => 'رسید کا لنک', 'sample' => 'https://example.pk/r/AB12'],
        'course' => ['en' => 'Course', 'ur' => 'کورس', 'sample' => 'Graphic Design'],
        'start_date' => ['en' => 'Start date', 'ur' => 'آغاز کی تاریخ', 'sample' => '28-Dec-2026'],
        'certificate_link' => ['en' => 'Certificate link', 'ur' => 'سرٹیفکیٹ کا لنک', 'sample' => 'https://example.pk/c/XY12AB34'],
        'message' => ['en' => 'Announcement text', 'ur' => 'اعلان کا متن', 'sample' => 'The institute stays closed on Friday.'],
    ];

    /** @var list<array{key: string, label: array{en: string, ur: string}, event: ?string}> */
    public const KEYS = [
        ['key' => 'fee_due_soon', 'label' => ['en' => 'Fee due soon', 'ur' => 'فیس جلد واجب الادا'], 'event' => 'fee_due'],
        ['key' => 'fee_overdue', 'label' => ['en' => 'Fee overdue', 'ur' => 'فیس کی تاخیر'], 'event' => 'fee_overdue'],
        ['key' => 'payment_received', 'label' => ['en' => 'Payment received', 'ur' => 'ادائیگی موصول'], 'event' => 'payment_received'],
        ['key' => 'admission_welcome', 'label' => ['en' => 'Welcome / admission', 'ur' => 'خوش آمدید'], 'event' => null],
        ['key' => 'class_start', 'label' => ['en' => 'Class start', 'ur' => 'کلاس کا آغاز'], 'event' => 'class_start'],
        ['key' => 'certificate_ready', 'label' => ['en' => 'Certificate ready', 'ur' => 'سرٹیفکیٹ تیار'], 'event' => null],
        ['key' => 'birthday', 'label' => ['en' => 'Birthday (optional)', 'ur' => 'سالگرہ'], 'event' => 'birthday'],
        ['key' => 'announcement', 'label' => ['en' => 'Announcement', 'ur' => 'اعلان'], 'event' => null],
    ];

    /** @return array<string, array{en: array{0: string, 1: string}, ur: array{0: string, 1: string}}> key => locale => [subject, body] */
    private static function texts(): array
    {
        return [
            'fee_due_soon' => [
                'en' => ['Fee due on {due_date}', "{institute}: Dear {student_name}, your fee of {balance} for {course} is due on {due_date}. Please pay at the {branch} office. Thank you."],
                'ur' => ['فیس کی آخری تاریخ {due_date}', "{institute}: محترم {student_name}، {course} کی {balance} فیس {due_date} تک جمع کرانی ہے۔ براہ کرم {branch} آفس میں ادا کریں۔ شکریہ۔"],
            ],
            'fee_overdue' => [
                'en' => ['Fee overdue', "{institute}: Dear {student_name}, your fee of {balance} was due on {due_date} and is still unpaid. Please pay as soon as possible at the {branch} office."],
                'ur' => ['فیس کی ادائیگی باقی ہے', "{institute}: محترم {student_name}، آپ کی {balance} فیس جس کی آخری تاریخ {due_date} تھی ابھی تک ادا نہیں ہوئی۔ براہ کرم جلد از جلد {branch} آفس میں ادا کریں۔"],
            ],
            'payment_received' => [
                'en' => ['Payment received - {receipt_no}', "{institute}: Dear {student_name}, we received {amount}. Receipt {receipt_no}. Remaining balance: {balance}. {receipt_link}"],
                'ur' => ['ادائیگی موصول - {receipt_no}', "{institute}: محترم {student_name}، آپ کی {amount} کی ادائیگی موصول ہوئی۔ رسید نمبر {receipt_no}۔ باقی رقم: {balance}۔ {receipt_link}"],
            ],
            'admission_welcome' => [
                'en' => ['Welcome to {institute}', "Welcome to {institute}, {student_name}! Your admission in {course} at {branch} is confirmed. We wish you every success."],
                'ur' => ['{institute} میں خوش آمدید', "{institute} میں خوش آمدید {student_name}! {branch} میں {course} میں آپ کا داخلہ مکمل ہو گیا ہے۔ ہم آپ کی کامیابی کے لیے دعاگو ہیں۔"],
            ],
            'class_start' => [
                'en' => ['Your class starts on {start_date}', "{institute}: Dear {student_name}, your {course} class starts on {start_date} at {branch}. Please be on time."],
                'ur' => ['آپ کی کلاس {start_date} سے شروع', "{institute}: محترم {student_name}، آپ کی {course} کی کلاس {start_date} کو {branch} میں شروع ہو رہی ہے۔ براہ کرم وقت پر پہنچیں۔"],
            ],
            'certificate_ready' => [
                'en' => ['Your certificate is ready', "{institute}: Congratulations {student_name}! Your certificate for {course} is ready. {certificate_link}"],
                'ur' => ['آپ کا سرٹیفکیٹ تیار ہے', "{institute}: مبارک ہو {student_name}! {course} کا آپ کا سرٹیفکیٹ تیار ہے۔ {certificate_link}"],
            ],
            'birthday' => [
                'en' => ['Happy birthday!', "Happy birthday {student_name}! Best wishes from everyone at {institute}."],
                'ur' => ['سالگرہ مبارک!', "سالگرہ مبارک {student_name}! {institute} کی طرف سے دلی دعائیں۔"],
            ],
            'announcement' => [
                'en' => ['Announcement from {institute}', "{institute}: {message}"],
                'ur' => ['{institute} کی طرف سے اعلان', "{institute}: {message}"],
            ],
        ];
    }

    /** @return list<array{key: string, channel: string, locale: string, subject: ?string, body: string}> */
    public static function all(): array
    {
        $rows = [];

        foreach (self::texts() as $key => $locales) {
            foreach ($locales as $locale => [$subject, $body]) {
                foreach (['sms', 'whatsapp', 'email'] as $channel) {
                    $text = $body;

                    if ($channel === 'email') {
                        $core = preg_replace('/^\{institute\}: /u', '', $body) ?? $body;
                        $core = preg_replace('/^(?:Dear|محترم) \{student_name\}[,،]\s*/u', '', $core) ?? $core;
                        $core = mb_strtoupper(mb_substr($core, 0, 1)).mb_substr($core, 1);
                        $text = ($locale === 'ur' ? "محترم {student_name}،\n\n" : "Dear {student_name},\n\n").$core."\n\n{institute}";
                    }

                    $rows[] = ['key' => $key, 'channel' => $channel, 'locale' => $locale, 'subject' => $channel === 'email' ? $subject : null, 'body' => $text];
                }
            }
        }

        return $rows;
    }

    /** Idempotent: inserts missing defaults only (never overwrites an edited template). */
    public static function ensure(string $companyId): void
    {
        static $done = [];

        if (isset($done[$companyId])) {
            return;
        }

        $now = now();
        $rows = array_map(fn (array $r) => $r + ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], self::all());

        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table((new MessageTemplate)->getTable())->insertOrIgnore($chunk);
        }

        $done[$companyId] = true;
    }
}
