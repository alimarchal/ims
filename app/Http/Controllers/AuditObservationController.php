<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAuditObservationRequest;
use App\Http\Requests\UpdateAuditObservationRequest;
use App\Models\AuditObservation;
use App\Models\Note;
use App\Models\NoteRegister;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class AuditObservationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // Initialize the query builder for AuditObservation.
        $query = QueryBuilder::for(AuditObservation::class)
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
                AllowedFilter::exact('type'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('assigned_to'),
                AllowedFilter::exact('due_date'),
            ])
            ->defaultSort('status')
            ->with([
                'branch',
                'assignedTo',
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
        $auditObservation = $query->get();

        // Return the view with the audit observations.
        return view('audit-observation.index', compact('auditObservation'));
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $data = ['FINDING', 'RECOMMENDATION', 'COMMENT', 'FINANCIAL', 'OPERATIONAL', 'COMPLIANCE'];
        $status = ['Pending', 'In Progress', 'Resolved', 'Closed', 'Open', 'Deferred', 'Disputed', 'Partially Resolved', 'Reopened', 'Not Applicable'];
        sort($data);
        sort($status);
        return view('audit-observation.create', compact('data', 'status'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAuditObservationRequest $request)
    {
        // Corrected file storage logic for each file type
        if ($request->hasFile('attachment_one')) {
            $profilePic = $request->file('attachment_one')->store('audit_attachments', 'public');
            $request->merge(['attachment' => $profilePic]);
        }
        $request->merge(['user_id' => auth()->user()->id]);
        AuditObservation::create($request->all());
        return redirect()->route('auditObservation.index')->with('success', 'Audit observation has been successfully created.');
    }

    /**
     * Display the specified resource.
     */
    public function show(AuditObservation $auditObservation)
    {

        return view('audit-observation.show', compact('auditObservation'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(AuditObservation $auditObservation)
    {
        return view('certificate-category.edit', compact('certificateCategory'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAuditObservationRequest $request, AuditObservation $auditObservation)
    {
        // Corrected file storage logic for each file type
        if ($request->hasFile('attachment_one')) {
            $profilePic = $request->file('attachment_one')->store('note_register_attachments', 'public');
            $request->merge(['attachment_path' => $profilePic]);
        }

        Note::create([
            'user_id' => auth()->user()->id,
            'note_register_id' => $auditObservation->id,
            'remarks' => $request->remarks,
            'attachment' => $request->attachment_path,
        ]);

        $auditObservation->status = $request->status;
        $auditObservation->save();

        return redirect()->route('noteRegister.show', $auditObservation->id)->with('success', 'Your remarks has been successfully updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AuditObservation $auditObservation)
    {
        //
    }
}
