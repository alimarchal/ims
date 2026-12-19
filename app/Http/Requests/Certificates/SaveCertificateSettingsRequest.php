<?php

namespace App\Http\Requests\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\ExtraFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCertificateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:certificates.settings`
    }

    /** Rules for the "fields and print options" tab, shared with the live-preview request. @return array<string, mixed> */
    public static function printRules(): array
    {
        return [
            'extra_fields' => ['nullable', 'array', 'max:8'],
            'extra_fields.*.source' => ['sometimes', Rule::in(array_keys(ExtraFields::CATALOG))],
            'extra_fields.*.label_en' => ['nullable', 'string', 'max:40'],
            'extra_fields.*.label_ur' => ['nullable', 'string', 'max:40'],
            'extra_fields.*.text' => ['nullable', 'string', 'max:120'],
            'extra_fields.*.show' => ['sometimes', 'boolean'],
            'extra_fields.*.templates' => ['nullable', 'array', 'max:12'],
            'extra_fields.*.templates.*' => ['string', Rule::in(CertificateTemplates::keys())],
            'photo_default' => ['sometimes', 'boolean'],
            'photo_shape' => ['sometimes', Rule::in(['rect', 'circle'])],
            'photo_scale' => ['sometimes', 'numeric', 'between:0.7,1.35'],
            'qr_on' => ['sometimes', 'boolean'],
            'verify_line' => ['sometimes', 'boolean'],
            'security_border' => ['sometimes', 'boolean'],
            'watermark' => ['nullable', 'string', 'max:40'],
            'result_mode' => ['sometimes', Rule::in(['none', 'grade', 'table'])],
        ];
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
            'document_footer' => ['nullable', 'string', 'max:160'],
            'document_accent' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'seal' => $image,
            'remove_seal' => ['sometimes', 'boolean'],
            'serial_format' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9{}\-_\/. ]*$/'],
            'serial_padding' => ['sometimes', 'integer', 'between:3,9'],
            'verify_fields' => ['nullable', 'array'],
            'verify_fields.*' => [Rule::in(['program', 'issue_date', 'branch', 'serial', 'grade', 'institute'])],
            'verified_copy' => ['sometimes', 'boolean'],
            'program_photo' => ['nullable', 'array'],
            'program_photo.*' => [Rule::in(['inherit', 'on', 'off'])],
            'program_result_mode' => ['nullable', 'array'],
            'program_result_mode.*' => [Rule::in(['inherit', 'none', 'grade', 'table'])],
        ] + self::printRules();
    }
}
