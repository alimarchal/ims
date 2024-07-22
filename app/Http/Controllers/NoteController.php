<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Models\Note;
use App\Models\Student;
use DB;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class NoteController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [

            new Middleware('role_or_permission:student-notes-access', only: ['note']),
            new Middleware('role_or_permission:student-notes-create', only: ['store']),

        ];
    }
    /**
     * Display a listing of the resource.
     */
    public function note(Student $student)
    {
        return view('students.note', compact('student'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreNoteRequest $request, Student $student)
    {

        DB::beginTransaction();

        try {
            // Handle file storage in a more concise way
            if ($request->hasFile('attachment_one')) {
                $attachmentPath = $request->file('attachment_one')->store('notes_attachments', 'public');
            } else {
                $attachmentPath = null; // No attachment was uploaded
            }

            // Create the note with a single merge operation for better efficiency
            $noteAttributes = $request->all() + [
                    'attachment' => $attachmentPath,
                    'user_id' => \Auth::user()->id,
                    'student_id' => $student->id,
                ];

            Note::create($noteAttributes);

            DB::commit();

            session()->flash('success', 'Student notes recorded created successfully.');
            return to_route('admission.note', $student->id);
        } catch (\Exception $e) {
            DB::rollBack();

            session()->flash('error', 'An error occurred: ' . $e->getMessage());
            return back()->withInput();
        }
    }


    /**
     * Display the specified resource.
     */
    public function show(Note $note)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Note $note)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateNoteRequest $request, Note $note)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Note $note)
    {
        //
    }
}
