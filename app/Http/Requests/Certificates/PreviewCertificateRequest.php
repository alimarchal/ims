<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.issue`
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enrollment' => ['required', 'uuid'],
            'template' => ['required', Rule::in(CertificateTemplates::keys())],
            'language' => ['required', Rule::in(CertificateData::LOCALES)],
            'bw' => ['sometimes', 'boolean'],
        ];
    }
}
