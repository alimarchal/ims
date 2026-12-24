<?php

namespace App\Services\Students;

use App\Enums\StudentDocumentKind;
use App\Models\Student\Student;
use App\Models\Student\StudentDocument;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Student files live on the PRIVATE disk (`private` when configured, else `local` = storage/app/private, never web-served).
 * Paths: students/{company}/{student}/{kind}-{uuid}.{ext}. Files are only streamed by StudentDocumentController after authorization.
 */
final class StudentFiles
{
    /** One current file each, images only; every other type may have several files (image or PDF). */
    public const SINGLE = ['photo', 'cnic_front', 'cnic_back'];

    public static function diskName(): string
    {
        return config('filesystems.disks.private') !== null ? 'private' : 'local';
    }

    public static function disk(?string $name = null): Filesystem
    {
        return Storage::disk($name ?? self::diskName());
    }

    /** Store an upload and create its student_documents row. Replaces the previous photo / CNIC side (one current file each). */
    public static function store(Student $student, StudentDocumentKind|string $kind, UploadedFile $file, ?int $userId): StudentDocument
    {
        $kind = $kind instanceof StudentDocumentKind ? $kind->value : $kind;
        $disk = self::diskName();
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $path = 'students/'.$student->company_id.'/'.$student->id.'/'.$kind.'-'.Str::uuid7().'.'.$ext;
        self::disk($disk)->put($path, (string) file_get_contents($file->getRealPath()));

        if (in_array($kind, self::SINGLE, true)) {
            $student->documents()->where('kind', $kind)->get()->each(fn (StudentDocument $old) => self::delete($old));
        }

        $doc = new StudentDocument([
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'mime' => strtolower((string) ($file->getMimeType() ?: 'application/octet-stream')),
            'size_bytes' => max(1, (int) $file->getSize()),
            'taken_at' => now(),
        ]);
        $doc->student_id = $student->id;
        $doc->uploaded_by = $userId;
        $doc->save();

        return $doc;
    }

    public static function delete(StudentDocument $doc): void
    {
        self::disk($doc->disk)->delete($doc->path);
        $doc->delete();
    }

    /** Absolute path for mPDF embedding (null when the file is gone). */
    public static function absolutePath(?StudentDocument $doc): ?string
    {
        if ($doc === null) {
            return null;
        }

        $disk = self::disk($doc->disk);

        return $disk->exists($doc->path) ? $disk->path($doc->path) : null;
    }
}
