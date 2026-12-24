<?php

namespace App\Http\Requests\Certificates;

use App\Rules\Cnic;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\Special\RecipientList;
use App\Services\Certificates\Special\SpecialTypes;
use App\Support\Validation\Normalize;
use App\Support\Validation\Pk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SpecialCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.issue`
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(SpecialTypes::keys())],
            'template' => ['required', Rule::in(CertificateTemplates::keys())],
            'language' => ['required', Rule::in(CertificateData::LOCALES)],
            'bw' => ['sometimes', 'boolean'],
            'photo' => ['sometimes', 'boolean'],
            'title' => ['required', 'string', 'max:140'],
            'title_ur' => ['nullable', 'string', 'max:140'],
            'start' => ['nullable', 'date'],
            'end' => ['nullable', 'date', 'after_or_equal:start'],
            'venue' => ['nullable', 'string', 'max:100'],
            'hours' => ['nullable', 'string', 'max:10'],
            'position' => ['nullable', 'string', 'max:80'],
            'remarks' => ['nullable', 'string', 'max:160'],
            'signers' => ['nullable', 'array', 'max:3'],
            'signers.*.name' => ['nullable', 'string', 'max:60'],
            'signers.*.title' => ['nullable', 'string', 'max:60'],
            'mode' => ['required', Rule::in(['student', 'manual', 'bulk'])],
            'student_ids' => ['required_if:mode,student', 'array', 'max:100'],
            'student_ids.*' => ['uuid', 'distinct'],
            'name' => ['required_if:mode,manual', 'nullable', 'string', 'max:80'],
            'name_ur' => ['nullable', 'string', 'max:80'],
            'father' => ['nullable', 'string', 'max:80'],
            'organisation' => ['nullable', 'string', 'max:100'],
            'cnic' => ['nullable', 'string', 'max:15', new Cnic],
            'photo_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'list' => ['required_if:mode,bulk', 'nullable', 'string', 'max:40000', function (string $attribute, mixed $value, \Closure $fail): void {
                if (count(RecipientList::parse((string) $value)) > RecipientList::MAX) {
                    $fail(__('At most :n people at a time.', ['n' => RecipientList::MAX]));
                }
            }],
            'fields' => ['nullable', 'array'],
            'fields.*' => [Rule::in(array_keys(SpecialTypes::FIELDS))],
        ];
    }

    /** The certificate prints the CNIC as typed, so a valid one is stored in its printed form 12345-1234567-1. */
    protected function prepareForValidation(): void
    {
        $cnic = Normalize::value('cnic', $this->input('cnic'));
        $this->merge(['cnic' => is_string($cnic) && preg_match('/^\d{13}$/', $cnic) === 1 ? Pk::displayCnic($cnic) : $cnic]);
    }

    /** Event lines shared by every recipient. @return array<string, mixed> */
    public function event(): array
    {
        $v = $this->validated();
        $e = array_intersect_key($v, array_flip(['type', 'template', 'language', 'title', 'title_ur', 'start', 'end', 'venue', 'hours', 'position', 'remarks', 'signers', 'fields']));
        $e['bw'] = $this->boolean('bw');
        $e['photo'] = $this->boolean('photo');

        return $e;
    }
}
