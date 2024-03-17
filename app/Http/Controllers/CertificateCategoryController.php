<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCertificateCategoryRequest;
use App\Http\Requests\UpdateCertificateCategoryRequest;
use App\Models\CertificateCategory;

class CertificateCategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $certificateCategory = CertificateCategory::all();
        return view('certificate-category.index', compact('certificateCategory'));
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
    public function store(StoreCertificateCategoryRequest $request)
    {
        CertificateCategory::create($request->all());
        return redirect()->route('certificateCategory.index')->with('success', 'Course created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(CertificateCategory $certificateCategory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CertificateCategory $certificateCategory)
    {
        return view('certificate-category.edit', compact('certificateCategory'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCertificateCategoryRequest $request, CertificateCategory $certificateCategory)
    {
        $certificateCategory->update($request->all());

        return redirect()->route('certificateCategory.index')->with('success', 'Certificate category updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CertificateCategory $certificateCategory)
    {
        //
    }
}
