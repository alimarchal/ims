<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DefaultTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.settings`
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'program' => ['nullable', 'uuid'], // null = the institute-wide default
            'template' => ['nullable', Rule::in(CertificateTemplates::keys())], // null on a program = follow the institute default
        ];
    }
}
