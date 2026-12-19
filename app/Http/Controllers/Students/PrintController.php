<?php

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\Student\ContactPoint;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\Messenger;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\Cards\CardSettings;
use App\Services\Students\Cards\StudentCards;
use App\Services\Students\StudentAccess;
use App\Services\Students\StudentPdf;
use App\Services\Students\WhatsAppLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Signed-URL PDFs (A4 admission profile, ID card) and "send profile" (Messenger when installed, else a wa.me / mailto link). */
class PrintController extends Controller
{
    public function profile(Request $request, string $student, StudentPdf $pdf): Response
    {
        $model = StudentAccess::find($student, $request->user());
        $bytes = $pdf->profile($model, ! $request->boolean('color'), $request->boolean('remarks') && $request->user()->can('students.notes'));

        return $this->inline($bytes, 'admission-profile-'.$model->admission_no.'.pdf', $request->boolean('download'));
    }

    /** One ID card (front + back at ID-1 size). Query: design, color, orientation, photo_shape, bleed override the card settings. */
    public function card(Request $request, string $student, StudentCards $cards): Response
    {
        $model = StudentAccess::find($student, $request->user());
        $set = CardSettings::for($model->company_id, $model->branch_id)->with($request->query());

        return $this->inline($cards->single($model, $set), 'student-card-'.$model->admission_no.'.pdf', $request->boolean('download'));
    }

    /**
     * channel=whatsapp|email, contact_id = one of the student's (or a guardian's) contact points.
     * With the messaging module: queued with the PDF attached (consent respected by Messenger). Without it: a link to open.
     */
    public function share(Request $request, string $student, StudentPdf $pdf): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['whatsapp', 'email'])],
            'contact_id' => ['nullable', 'uuid'],
        ]);
        $model = StudentAccess::find($student, $request->user());
        $model->load(['branch:id,name', 'contactPoints']);
        $contact = $data['contact_id'] ? $model->contactPoints->firstWhere('id', $data['contact_id']) : null;
        $contact ??= $model->contactPoints->first(fn (ContactPoint $c) => $data['channel'] === 'email' ? $c->kind->value === 'email' : $c->kind->value === 'mobile');

        $text = __(':name, your admission at :branch is confirmed. Admission no: :no.', [
            'name' => $model->full_name, 'branch' => (string) $model->branch?->name, 'no' => $model->admission_no,
        ]);

        if (class_exists(Messenger::class)) {
            try {
                $path = 'students/'.$model->company_id.'/'.$model->id.'/shared/admission-profile-'.now()->format('YmdHis').'.pdf';
                Storage::disk('local')->put($path, $pdf->profile($model));
                $rows = app(Messenger::class)->queue('announcement', $model, [
                    '_subject' => __('Admission profile :no', ['no' => $model->admission_no]),
                    '_body' => $text,
                    '_created_by' => $request->user()->id,
                ], [$data['channel']], $path);
                $queued = collect($rows)->filter(fn ($r) => $r !== null && (($r->status instanceof \BackedEnum ? $r->status->value : $r->status) === 'queued'))->count();
                app(AuditLogger::class)->log('student.profile_shared', $model, ['channel' => $data['channel'], 'queued' => $queued]);

                if ($queued > 0) {
                    return response()->json(['queued' => $queued, 'link' => $data['channel'] === 'whatsapp' && $contact ? $this->waLink($contact->value, $text) : null]);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($contact === null) {
            return response()->json(['message' => __('This student has no :kind on file.', ['kind' => $data['channel'] === 'email' ? __('e-mail') : __('mobile number')]), 'reason' => 'no_contact'], 422);
        }

        $link = $data['channel'] === 'whatsapp'
            ? $this->waLink($contact->value, $text)
            : 'mailto:'.$contact->value.'?subject='.rawurlencode(__('Admission profile :no', ['no' => $model->admission_no])).'&body='.rawurlencode($text);

        return response()->json(['queued' => 0, 'link' => $link]);
    }

    private function waLink(string $phone, string $text): string
    {
        return class_exists(Messenger::class) ? app(Messenger::class)->whatsappLink($phone, $text) : WhatsAppLink::make($phone, $text);
    }

    private function inline(string $bytes, string $name, bool $download): Response
    {
        $response = class_exists(PdfFactory::class) ? PdfFactory::inline($bytes, $name) : response($bytes, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);

        if ($download) {
            $response->headers->set('Content-Disposition', 'attachment; filename="'.$name.'"');
        } elseif (! $response->headers->has('Content-Disposition')) {
            $response->headers->set('Content-Disposition', 'inline; filename="'.$name.'"');
        }

        return $response;
    }
}
