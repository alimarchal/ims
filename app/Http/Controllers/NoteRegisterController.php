<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreNoteRegisterRequest;
use App\Http\Requests\UpdateNoteRegisterRequest;
use App\Models\AuditObservation;
use App\Models\Note;
use App\Models\NoteRegister;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class NoteRegisterController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // Initialize the query builder for NoteRegister.
        $query = QueryBuilder::for(NoteRegister::class)
            ->allowedIncludes([
                'branch',
                'user',
                'notes',
            ])
            ->allowedFilters([
                'id',
                'title',
                'description',
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('priority'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('user_id_assigned_to'),
                AllowedFilter::exact('due_date'),
            ])
            ->defaultSort('status')
            ->with([
                'branch',
                'user',
                'notes',
            ]);

        // Conditionally add date filtering if start_date is provided.
//        if ($request->has('start_date')) {
//            $start_date = Carbon::parse($request->start_date)->startOfDay();
//            // Use the end date from the request if provided, otherwise default to the current date.
//            $end_date = $request->has('end_date') ? Carbon::parse($request->end_date)->endOfDay() : Carbon::now()->endOfDay();
//            $query->whereBetween('created_at', [$start_date, $end_date]);
//        }

        // Execute the query and get the results.
        $noteRegister = $query->get();

        // Return the view with the note registers.
        return view('note-registers.index', compact('noteRegister'));
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('note-registers.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreNoteRegisterRequest $request)
    {
        // Corrected file storage logic for each file type
        if ($request->hasFile('attachment_one')) {
            $profilePic = $request->file('attachment_one')->store('note_register_attachments', 'public');
            $request->merge(['attachment_path' => $profilePic]);
        }
        $request->merge(['user_id' => auth()->user()->id]);
        NoteRegister::create($request->all());
        return redirect()->route('noteRegister.index')->with('success', 'Note resister data created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {

        $noteRegister = NoteRegister::find($id);
//        dd($noteRegister);
        return view('note-registers.show', compact('noteRegister'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(NoteRegister $noteRegister)
    {
        return view('certificate-category.edit', compact('certificateCategory'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateNoteRegisterRequest $request, NoteRegister $noteRegister)
    {
        // Corrected file storage logic for each file type
        if ($request->hasFile('attachment_one')) {
            $profilePic = $request->file('attachment_one')->store('note_register_attachments', 'public');
            $request->merge(['attachment_path' => $profilePic]);
        }

        Note::create([
            'user_id' => auth()->user()->id,
            'note_register_id' => $noteRegister->id,
            'remarks' => $request->remarks,
            'attachment' => $request->attachment_path,
        ]);

        $noteRegister->status = $request->status;
        $noteRegister->save();

        return redirect()->route('noteRegister.show', $noteRegister->id)->with('success', 'Your remarks has been successfully updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(NoteRegister $noteRegister)
    {
        //
    }


    public function update_audit_observation(Request $request, AuditObservation $auditObservation)
    {
        // Corrected file storage logic for each file type
        if ($request->hasFile('attachment_one')) {
            $profilePic = $request->file('attachment_one')->store('audit_observation_notes', 'public');
            $request->merge(['attachment' => $profilePic]);
        }

        $note = Note::create([
            'user_id' => auth()->user()->id,
            'student_id' => $auditObservation->student_id,
            'branch_id' => $auditObservation->branch_id,
            'audit_observation_id' => $auditObservation->id,
            'type' => $auditObservation->type,
            'priority' => $auditObservation->priority,
            'status' => $request->status,
            'assigned_to' => $auditObservation->assigned_to,
            'due_date' => $auditObservation->due_date,
            'remarks' => $request->remarks,
            'attachment' => $request->attachment,
        ]);

        $auditObservation->status = $request->status;
        $auditObservation->save();

        return redirect()->route('auditObservation.show', $auditObservation->id)->with('success', 'Your remarks has been successfully updated.');
    }
}
