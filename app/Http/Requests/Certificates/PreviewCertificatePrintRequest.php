<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Unsaved settings sent by the settings screen to draw the live preview (nothing is stored). */
class PreviewCertificatePrintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.settings`
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return SaveCertificateSettingsRequest::printRules() + [
            'template' => ['required', Rule::in(CertificateTemplates::keys())],
            'language' => ['required', Rule::in(CertificateData::LOCALES)],
            'bw' => ['sometimes', 'boolean'],
            'registration_text' => ['nullable', 'string', 'max:200'],
            'signers' => ['sometimes', 'array', 'max:3'],
            'signers.*.name' => ['nullable', 'string', 'max:80'],
            'signers.*.title' => ['nullable', 'string', 'max:80'],
        ];
    }
}
