<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueCertificatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.issue`
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enrollments' => ['required', 'array', 'min:1', 'max:50'],
            'enrollments.*' => ['required', 'uuid', 'distinct'],
            'template' => ['required', Rule::in(CertificateTemplates::keys())],
            'language' => ['required', Rule::in(CertificateData::LOCALES)],
            'bw' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'boolean'],
            'result_mode' => ['nullable', Rule::in(['none', 'grade', 'table'])],
            'qr' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** Per-issue choices that override the institute settings (only what was actually sent). @return array<string, mixed> */
    public function overrides(): array
    {
        $o = [];
        foreach (['photo', 'qr'] as $k) {
            if ($this->input($k) !== null && $this->input($k) !== '') {
                $o[$k] = $this->boolean($k);
            }
        }
        foreach (['result_mode', 'remarks'] as $k) {
            if ((string) $this->input($k) !== '') {
                $o[$k] = (string) $this->input($k);
            }
        }

        return $o;
    }
}
