<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCertificateCategoryRequest;
use App\Http\Requests\UpdateCertificateCategoryRequest;
use App\Models\CertificateCategory;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class CertificateCategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [

            new Middleware('role_or_permission:certificate-category-access|certificate-category-view', only: ['index']),
            new Middleware('role_or_permission:certificate-category-create', only: ['create']),
            new Middleware('role_or_permission:certificate-category-edit', only: ['edit']),
            new Middleware('role_or_permission:certificate-category-edit', only: ['update']),

        ];
    }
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
