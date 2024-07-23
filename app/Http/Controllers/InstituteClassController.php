<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInstituteClassRequest;
use App\Http\Requests\UpdateInstituteClassRequest;
use App\Models\InstituteClass;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class InstituteClassController extends Controller implements HasMiddleware
{
    public static function middleware(): array
{
    return [

        new Middleware('role_or_permission:class-rooms-access|class-rooms-view', only: ['index']),
        new Middleware('role_or_permission:class-rooms-create', only: ['create']),
        new Middleware('role_or_permission:class-rooms-edit', only: ['edit']),
        new Middleware('role_or_permission:class-rooms-edit', only: ['update']),

    ];
}
    public function index()
    {
        $instituteClass = InstituteClass::all();
        return view('institute-class.index', compact('instituteClass'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
        return view('certificate-category.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreInstituteClassRequest $request)
    {
        InstituteClass::create($request->all());
        return redirect()->route('instituteClass.index')->with('success', 'Class created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(InstituteClass $instituteClass)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InstituteClass $instituteClass)
    {
        return view('institute-class.edit', compact('instituteClass'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateInstituteClassRequest $request, InstituteClass $instituteClass)
    {

        $instituteClass->update($request->all());

        return redirect()->route('instituteClass.index')->with('success', 'Institute class category updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InstituteClass $instituteClass)
    {
        //
    }
}
