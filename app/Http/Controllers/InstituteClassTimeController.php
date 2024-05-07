<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInstituteClassTimeRequest;
use App\Http\Requests\UpdateInstituteClassTimeRequest;
use App\Models\InstituteClassTime;
use Illuminate\Http\Request;
use Log;

class InstituteClassTimeController extends Controller
{
    public function getClassTime($instituteClassTime)
    {
        $response = InstituteClassTime::where('institute_class_id', $instituteClassTime)->get();
        return response()->json($response);
    }


    public function getLabs($branchId)
    {
        $labs = \App\Models\InstituteClass::where('branch_id', $branchId)->get();
        return response()->json($labs);
    }

    public function getClassTimes($classId)
    {
        $times = \App\Models\InstituteClassTime::where('institute_class_id', $classId)->get();
        return response()->json($times);
    }


    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
    public function store(StoreInstituteClassTimeRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(InstituteClassTime $instituteClassTime)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InstituteClassTime $instituteClassTime)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateInstituteClassTimeRequest $request, InstituteClassTime $instituteClassTime)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InstituteClassTime $instituteClassTime)
    {
        //
    }
}
