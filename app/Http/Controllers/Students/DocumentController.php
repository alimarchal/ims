<?php

namespace App\Http\Controllers\Students;

use App\Enums\StudentDocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\UploadDocumentRequest;
use App\Models\Student\StudentDocument;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentAccess;
use App\Services\Students\StudentFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private files. The photo is visible to anyone who may view the student; every other document needs students.documents.
 * Files are streamed with no-store caching and nosniff (never a public URL).
 */
class DocumentController extends Controller
{
    public function show(Request $request, string $student, string $document): StreamedResponse
    {
        $model = StudentAccess::find($student, $request->user(), withTrashed: true);
        $doc = StudentDocument::query()->where('student_id', $model->id)->whereKey($document)->firstOrFail();

        if ($doc->kind !== StudentDocumentKind::Photo->value) {
            abort_unless($request->user()->can('students.documents'), 403);
        }

        $disk = StudentFiles::disk($doc->disk);
        abort_unless($disk->exists($doc->path), 404);
        $name = $model->admission_no.'-'.$doc->kind.'.'.pathinfo($doc->path, PATHINFO_EXTENSION);

        return $disk->response($doc->path, $name, [
            'Content-Type' => $doc->mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    public function store(UploadDocumentRequest $request, string $student): RedirectResponse|JsonResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $kind = (string) $request->validated('kind');
        $doc = StudentFiles::store($model, $kind, $request->file('file'), $request->user()->id);
        app(AuditLogger::class)->log('student.document_uploaded', $model, ['kind' => $kind, 'document' => $doc->id]);

        if ($request->wantsJson()) {
            return response()->json(['id' => $doc->id]);
        }

        return back(303)->with('success', __('Document saved.'));
    }

    public function destroy(Request $request, string $student, string $document): RedirectResponse|JsonResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $doc = StudentDocument::query()->where('student_id', $model->id)->whereKey($document)->firstOrFail();
        StudentFiles::delete($doc);
        app(AuditLogger::class)->log('student.document_deleted', $model, ['kind' => $doc->kind]);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return back(303)->with('success', __('Document removed.'));
    }
}
