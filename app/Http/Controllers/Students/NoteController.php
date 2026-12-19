<?php

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Http\Requests\Students\StudentNoteRequest;
use App\Models\Student\StudentNote;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Official remarks. Anyone with students.notes may add; only the author edits; author or students.delete removes. */
class NoteController extends Controller
{
    public function store(StudentNoteRequest $request, string $student): RedirectResponse
    {
        $model = StudentAccess::find($student, $request->user());
        $note = new StudentNote(['body' => trim($request->validated('body'))]);
        $note->student_id = $model->id;
        $note->created_by = $request->user()->id;
        $note->save();

        return back(303)->with('success', __('Note added.'));
    }

    public function update(StudentNoteRequest $request, string $student, string $note): RedirectResponse
    {
        $row = $this->note($request, $student, $note);
        abort_unless((int) $row->created_by === (int) $request->user()->id, 403, __('Only the author can edit a note.'));
        $old = $row->body;
        $row->body = trim($request->validated('body'));
        $row->save();
        app(AuditLogger::class)->log('student.note_edited', $row, ['old' => mb_substr($old, 0, 200)]);

        return back(303)->with('success', __('Note saved.'));
    }

    public function destroy(Request $request, string $student, string $note): RedirectResponse
    {
        $row = $this->note($request, $student, $note);
        abort_unless((int) $row->created_by === (int) $request->user()->id || $request->user()->can('students.delete'), 403);
        app(AuditLogger::class)->log('student.note_deleted', $row, ['body' => mb_substr($row->body, 0, 200)]);
        $row->delete();

        return back(303)->with('success', __('Note deleted.'));
    }

    private function note(Request $request, string $student, string $note): StudentNote
    {
        $model = StudentAccess::find($student, $request->user());

        return StudentNote::query()->where('student_id', $model->id)->whereKey($note)->firstOrFail();
    }
}
