<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReissueCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('certificates.revoke') === true; // reissue revokes the old one
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'template' => ['required', Rule::in(CertificateTemplates::keys())],
            'language' => ['required', Rule::in(CertificateData::LOCALES)],
            'bw' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }
}
