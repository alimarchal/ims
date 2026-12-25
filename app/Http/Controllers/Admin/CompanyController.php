<?php

namespace App\Http\Controllers\Admin;

use App\Models\Company;
use App\Services\Audit\AuditLogger;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Institute profile + branding (name, short name, contacts, logo). */
class CompanyController extends AdminController
{
    private const FIELDS = ['name', 'short_name', 'legal_name', 'ntn', 'phone', 'email', 'website', 'address', 'city'];

    public function edit(): Response
    {
        $company = $this->company();

        return Inertia::render('Admin/Company/Edit', [
            'company' => $company->only([...self::FIELDS, 'currency', 'timezone', 'country']) + ['logo_url' => $company->logoUrl()],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $this->company();
        Normalize::request($request, ['phone' => 'phone', 'email' => 'email', 'name' => 'text', 'ntn' => 'text']);
        if (is_string($site = $request->input('website')) && $site !== '' && ! str_contains($site, '://')) {
            $request->merge(['website' => 'https://'.trim($site)]); // "www.example.com" is what people type
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 _.-]+$/'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'ntn' => ['nullable', 'string', 'max:30'],
            'phone' => Fields::phone(),
            'email' => Fields::email(),
            'website' => ['nullable', 'url', 'max:190'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['sometimes', 'boolean'],
        ]);

        $before = $company->only(self::FIELDS);
        $company->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        if ($request->boolean('remove_logo') && $company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
            $company->logo_path = null;
        }

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }
            $company->logo_path = $request->file('logo')->storeAs('logos', $company->id.'-'.time().'.'.$request->file('logo')->extension(), 'public');
        }

        $company->save();
        app(AuditLogger::class)->log('company.updated', $company, ['old' => $before, 'new' => $company->only(self::FIELDS)]);

        return back(303)->with('success', __('Institute profile saved.'));
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->companyId());
    }
}
