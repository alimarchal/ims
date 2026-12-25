<?php

namespace App\Services\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ProviderRegistry;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\StudentAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Sends an invoice or a receipt PDF to the student (or a guardian) by WhatsApp, e-mail or SMS.
 *  - WhatsApp: when the Cloud API is configured the message is queued with the PDF attached; otherwise a wa.me click-to-chat link
 *    with a signed, expiring download URL is returned for the cashier to open.
 *  - E-mail: queued through the Messenger with the PDF as attachment.
 *  - SMS: an `sms:` link carrying the signed download URL.
 * Every channel needs the contact's opt-in for that channel (own contacts first, then the guardians').
 */
final class DocumentSharer
{
    public const TTL_DAYS = 7;

    public function __construct(private readonly BillingDocuments $docs, private readonly Messenger $messenger, private readonly ProviderRegistry $providers) {}

    public function signedUrl(string $type, string $id, int $days = self::TTL_DAYS): string
    {
        return URL::temporarySignedRoute('documents.download', now()->addDays($days), ['type' => $type, 'id' => $id]);
    }

    /** PDF bytes for a signed download (tenant already switched by the caller). */
    public function pdf(Invoice|Payment $doc): string
    {
        return $doc instanceof Invoice ? $this->docs->invoice($doc, true) : $this->docs->receipt($doc, PdfFactory::A4, true);
    }

    /**
     * @param  'whatsapp'|'email'|'sms'  $channel
     * @return array{channel: string, mode: 'link'|'queued', url?: string, to: string, expires_days: int}
     */
    public function send(Invoice|Payment $doc, string $channel, User $by): array
    {
        $student = $doc->student;
        StudentAccess::assertHere($student);
        $type = $doc instanceof Invoice ? 'invoice' : 'receipt';
        $number = $doc instanceof Invoice ? ($doc->number ?? '') : $doc->number;
        $link = $this->signedUrl($type, $doc->id);
        $text = $this->text($student, $type, $number, $doc, $link);

        $contact = $this->contact($student, $channel);

        if ($contact === null) {
            throw new RuleViolation('no_consent', __('This student has no :channel contact that agreed to receive messages.', ['channel' => $channel]));
        }

        $to = $channel === 'email' ? mb_strtolower($contact->value) : ContactPoint::normalizePhone($contact->value);

        if ($channel === 'whatsapp' && $this->providers->whatsapp()->mode() === 'cloud' || $channel === 'email') {
            $path = 'outbox/'.$doc->company_id.'/documents/'.Str::uuid().'.pdf';
            Storage::disk('local')->put($path, $this->pdf($doc));
            $subject = ucfirst($type).' '.$number;
            $rows = $this->messenger->queue('doc_share', $student, ['_body' => $text, '_subject' => $subject, '_created_by' => $by->id, 'document_link' => $link],
                [$channel], $path);

            if ($rows === [] || (string) ($rows[0]->status->value ?? $rows[0]->status) !== 'queued') {
                Storage::disk('local')->delete($path);
                throw new RuleViolation('no_consent', __('This student has no :channel contact that agreed to receive messages.', ['channel' => $channel]));
            }

            app(AuditLogger::class)->log('billing.document_sent', $doc, ['channel' => $channel, 'mode' => 'queued']);

            return ['channel' => $channel, 'mode' => 'queued', 'to' => $to, 'expires_days' => self::TTL_DAYS];
        }

        $url = $channel === 'whatsapp'
            ? $this->messenger->whatsappLink($contact->value, $text)
            : 'sms:'.$to.'?&body='.rawurlencode($text);
        app(AuditLogger::class)->log('billing.document_sent', $doc, ['channel' => $channel, 'mode' => 'link']);

        return ['channel' => $channel, 'mode' => 'link', 'url' => $url, 'to' => $to, 'expires_days' => self::TTL_DAYS];
    }

    private function text(Student $student, string $type, string $number, Invoice|Payment $doc, string $link): string
    {
        $amount = number_format((float) ($doc instanceof Invoice ? $doc->total : $doc->amount), 2);
        $inst = (string) (DB::table('companies')->where('id', $doc->company_id)->value('name'));
        $what = $type === 'invoice' ? __('Fee invoice :n (Rs :a)', ['n' => $number, 'a' => $amount]) : __('Fee receipt :n (Rs :a)', ['n' => $number, 'a' => $amount]);

        return trim($inst.': '.$what.' - '.$student->first_name.". \n".__('Download (valid :d days):', ['d' => self::TTL_DAYS]).' '.$link);
    }

    /** First active contact of the channel that opted in: the student's own, then the guardians' (primary first). */
    private function contact(Student $student, string $channel): ?ContactPoint
    {
        $kind = $channel === 'email' ? 'email' : 'mobile';
        $flag = $channel.'_opt_in';
        $guardians = DB::table('student_guardians')->where('company_id', $student->company_id)->where('student_id', $student->id)->orderByDesc('is_primary')->pluck('guardian_id');
        $pick = fn ($q) => $q->where('is_active', true)->where($flag, true)->get()->filter(fn (ContactPoint $c) => $c->kind->value === $kind)->sortByDesc('is_primary')->first();

        return $pick(ContactPoint::query()->where('student_id', $student->id))
            ?? ($guardians->isEmpty() ? null : $pick(ContactPoint::query()->whereIn('guardian_id', $guardians)));
    }
}
