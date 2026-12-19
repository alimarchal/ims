<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCertificateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.settings`
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $image = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'];

        return [
            'require_fee_clearance' => ['required', 'boolean'],
            'require_pass' => ['required', 'boolean'],
            'require_marks' => ['required', 'boolean'],
            'pass_percent' => ['required', 'numeric', 'between:0,100'],
            'grade_bands' => ['required', 'array', 'min:1', 'max:10'],
            'grade_bands.*.min' => ['required', 'numeric', 'between:0,100', 'distinct'],
            'grade_bands.*.grade' => ['required', 'string', 'max:10'],
            'verify_name_display' => ['required', Rule::in(['masked', 'hidden', 'full'])],
            'verification_base_url' => ['nullable', 'url:http,https', 'max:190'],
            'default_template' => ['required', Rule::in(CertificateTemplates::keys())],
            'default_language' => ['required', Rule::in(CertificateData::LOCALES)],
            'default_bw' => ['required', 'boolean'],
            'registration_text' => ['nullable', 'string', 'max:200'],
            'digest_recipients' => ['nullable', 'string', 'max:1000'],
            'logo' => $image,
            'remove_logo' => ['sometimes', 'boolean'],
            'signers' => ['nullable', 'array', 'max:3'],
            'signers.*.name' => ['nullable', 'string', 'max:80'],
            'signers.*.title' => ['nullable', 'string', 'max:80'],
            'signers.*.image' => $image,
            'signers.*.remove_image' => ['sometimes', 'boolean'],
        ];
    }
}
