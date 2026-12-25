<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\PreviewCertificatePrintRequest;
use App\Http\Requests\Certificates\SaveCertificateSettingsRequest;
use App\Models\Academic\Program;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\AssetPrep;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateSettings;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\ExtraFields;
use App\Support\Validation\Pk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Branding (logo, signers, registration line), grading + eligibility rules, verification and digest settings. */
class SettingsController extends CertificatesController
{
    public function edit(Request $request): Response
    {
        $s = new CertificateSettings;
        $signers = $s->signers();

        return Inertia::render('Certificates/Settings/Edit', [
            'settings' => [
                'require_fee_clearance' => $s->requireFeeClearance(),
                'require_pass' => $s->requirePass(),
                'require_marks' => $s->requireMarks(),
                'pass_percent' => $s->passPercent(),
                'grade_bands' => $s->gradeBands(),
                'verify_name_display' => $s->nameDisplay(),
                'verification_base_url' => (string) Setting::lookup('certificates.verification_base_url', ''),
                'effective_base_url' => $s->verificationBaseUrl(),
                'default_template' => $s->defaultTemplate(),
                'default_language' => $s->defaultLanguage(),
                'default_bw' => $s->defaultBlackAndWhite(),
                'registration_text' => (string) ($s->registrationText() ?? ''),
                'digest_recipients' => implode("\n", $s->digestRecipients()),
                'logo_url' => $this->brandingUrl((string) Setting::lookup('certificates.logo', '')),
                'company_logo' => $s->logoRef() !== null && ! Setting::lookup('certificates.logo'),
                'document_footer' => (string) Setting::lookup('billing.document_footer', ''),
                'document_accent' => (string) Setting::lookup('billing.document_accent', ''),
                'seal_url' => $this->brandingUrl($s->sealRef()),
                'serial_format' => $s->serialFormat(),
                'serial_padding' => $s->serialPadding(),
                'verify_fields' => $s->publicFields(),
                'verified_copy' => $s->verifiedCopyEnabled(),
                'extra_fields' => collect($s->extraFieldDefinitions())->map(fn ($f) => [
                    'source' => (string) ($f['source'] ?? 'custom'), 'label_en' => (string) ($f['label_en'] ?? ''), 'label_ur' => (string) ($f['label_ur'] ?? ''),
                    'text' => (string) ($f['text'] ?? ''), 'show' => (bool) ($f['show'] ?? true), 'templates' => array_values((array) ($f['templates'] ?? [])),
                ])->all(),
                'photo_default' => $s->photoDefault(),
                'photo_shape' => $s->photoStyle('x')['shape'],
                'photo_scale' => $s->photoStyle('x')['scale'],
                'qr_on' => $s->qrOn(),
                'verify_line' => $s->verifyLineOn(),
                'security_border' => $s->securityBorder(),
                'watermark' => $s->watermark(),
                'result_mode' => $s->resultMode(),
                'programs' => Program::query()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => [
                    'id' => $p->id, 'name' => $p->name,
                    'photo' => (string) (Setting::lookup('certificates.program_photo.'.$p->id) ?? 'inherit'),
                    'result_mode' => (string) (Setting::lookup('certificates.program_result_mode.'.$p->id) ?? 'inherit'),
                ])->all(),
                'signers' => array_map(fn ($i) => [
                    'name' => $signers[$i]['name'] ?? '',
                    'title' => $signers[$i]['title'] ?? '',
                    'image_url' => $this->brandingUrl($signers[$i]['image'] ?? null),
                ], [0, 1, 2]),
            ],
            'templates' => collect(CertificateTemplates::all())->map(fn ($t) => ['value' => $t['key'], 'label' => $t['name']])->values()->all(),
            'extra_catalog' => collect(ExtraFields::CATALOG)->map(fn ($l, $k) => ['source' => $k, 'label_en' => $l[0], 'label_ur' => $l[1]])->values()->all(),
            'languages' => CertificateData::LOCALES,
        ]);
    }

    public function update(SaveCertificateSettingsRequest $request): RedirectResponse
    {
        $d = $request->validated();
        $companyId = $this->tenant()->companyId();
        $dir = 'certificates/'.$companyId.'/branding';

        $bands = collect($d['grade_bands'])->map(fn ($b) => ['min' => (float) $b['min'], 'grade' => trim($b['grade'])])->sortByDesc('min')->values()->all();

        $logo = Setting::lookup('certificates.logo');
        if ($request->boolean('remove_logo')) {
            $logo = null;
        }
        if ($request->file('logo') instanceof UploadedFile) {
            $logo = $this->store($request->file('logo'), $dir);
        }

        $existing = (new CertificateSettings)->signers();
        $signers = [];
        foreach ([0, 1, 2] as $i) {
            $row = $d['signers'][$i] ?? [];
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $image = $existing[$i]['image'] ?? null;
            if (! empty($row['remove_image'])) {
                $image = null;
            }
            if (($row['image'] ?? null) instanceof UploadedFile) {
                $image = $this->store($row['image'], $dir);
            }
            $signers[] = ['name' => $name, 'title' => trim((string) ($row['title'] ?? '')), 'image' => $image];
        }

        $seal = (new CertificateSettings)->sealRef();
        if ($request->boolean('remove_seal')) {
            $seal = null;
        }
        if ($request->file('seal') instanceof UploadedFile) {
            $seal = $this->store($request->file('seal'), $dir);
        }

        $extraFields = collect($d['extra_fields'] ?? [])->values()->map(fn ($f, $i) => [
            'key' => $f['source'].'_'.($i + 1), 'source' => $f['source'], 'label_en' => trim((string) ($f['label_en'] ?? '')), 'label_ur' => trim((string) ($f['label_ur'] ?? '')),
            'text' => trim((string) ($f['text'] ?? '')), 'show' => (bool) $f['show'], 'templates' => array_values($f['templates'] ?? []),
        ])->all();

        $emails = collect(preg_split('/[\s,;]+/', (string) ($d['digest_recipients'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))->map(fn ($e) => strtolower(trim($e)))->unique()->values();
        if ($emails->contains(fn ($e) => ! filter_var($e, FILTER_VALIDATE_EMAIL))) {
            return back(303)->withErrors(['digest_recipients' => __('One of the e-mail addresses is not valid.')]);
        }

        $values = [
            'certificates.require_fee_clearance' => (bool) $d['require_fee_clearance'],
            'certificates.require_pass' => (bool) $d['require_pass'],
            'certificates.require_marks' => (bool) $d['require_marks'],
            'assessment.pass_percent' => (float) $d['pass_percent'],
            'assessment.grade_bands' => $bands,
            'certificates.verify_name_display' => $d['verify_name_display'],
            'certificates.verification_base_url' => rtrim((string) ($d['verification_base_url'] ?? ''), '/'),
            'certificates.default_template' => $d['default_template'],
            'certificates.default_language' => $d['default_language'],
            'certificates.default_bw' => (bool) $d['default_bw'],
            'certificates.registration_text' => trim((string) ($d['registration_text'] ?? '')),
            'certificates.digest_recipients' => $emails->all(),
            'certificates.signers' => $signers,
            'certificates.logo' => $logo,
            'certificates.seal' => $seal,
        ];

        // the "Fields and print" tab is optional in the payload: only what was sent is written
        $print = [
            'extra_fields' => ['certificates.extra_fields', fn () => $extraFields],
            'photo_default' => ['certificates.photo_default', fn () => (bool) $d['photo_default']],
            'photo_shape' => ['certificates.photo_shape', fn () => $d['photo_shape']],
            'photo_scale' => ['certificates.photo_scale', fn () => (float) $d['photo_scale']],
            'qr_on' => ['certificates.qr_on', fn () => (bool) $d['qr_on']],
            'verify_line' => ['certificates.verify_line', fn () => (bool) $d['verify_line']],
            'security_border' => ['certificates.security_border', fn () => (bool) $d['security_border']],
            'watermark' => ['certificates.watermark', fn () => trim((string) ($d['watermark'] ?? ''))],
            'result_mode' => ['certificates.result_mode', fn () => $d['result_mode']],
            'serial_format' => ['certificates.serial_format', fn () => trim((string) ($d['serial_format'] ?? '')) ?: '{prefix}{n}'],
            'serial_padding' => ['certificates.serial_padding', fn () => (int) $d['serial_padding']],
            'verify_fields' => ['certificates.verify_fields', fn () => array_values($d['verify_fields'] ?? [])],
            'verified_copy' => ['certificates.verified_copy', fn () => (bool) $d['verified_copy']],
        ];
        foreach ($print as $field => [$key, $make]) {
            if ($request->has($field) || ($field === 'extra_fields' && $request->has('photo_default'))) {
                $values[$key] = $make();
            }
        }

        if ($request->has('document_footer')) {
            $values['billing.document_footer'] = trim((string) ($d['document_footer'] ?? ''));
            $values['billing.document_accent'] = (string) ($d['document_accent'] ?? '');
        }

        $programIds = Program::query()->pluck('id')->all();
        foreach ((array) ($d['program_photo'] ?? []) as $pid => $v) {
            if (in_array($pid, $programIds, true)) {
                $values['certificates.program_photo.'.$pid] = $v === 'inherit' ? null : $v;
            }
        }
        foreach ((array) ($d['program_result_mode'] ?? []) as $pid => $v) {
            if (in_array($pid, $programIds, true)) {
                $values['certificates.program_result_mode.'.$pid] = $v === 'inherit' ? null : $v;
            }
        }

        foreach ($values as $key => $value) {
            Setting::put($key, $value, Str::before($key, '.'));
        }

        app(AuditLogger::class)->log('certificate.settings_changed', null, ['keys' => array_keys($values)]);

        return back(303)->with('success', __('Certificate settings saved.'));
    }

    /** Live preview of the unsaved print options: sample certificate -> PNG (pdftoppm). */
    public function preview(PreviewCertificatePrintRequest $request): \Symfony\Component\HttpFoundation\Response
    {
        $d = $request->validated();
        $key = $d['template'];
        $defs = collect($d['extra_fields'] ?? [])->filter(fn ($f) => $f['show'] && (empty($f['templates']) || in_array($key, $f['templates'], true)))->take(8)->map(function ($f) {
            $src = $f['source'];

            return ['label' => trim((string) ($f['label_en'] ?? '')) ?: ExtraFields::CATALOG[$src][0], 'label_ur' => trim((string) ($f['label_ur'] ?? '')) ?: ExtraFields::CATALOG[$src][1], 'value' => ExtraFields::sampleValue($src, (string) ($f['text'] ?? ''))];
        })->values()->all();

        $data = CertificateData::sample($d['language'])->with('extras', $defs)->with('photoPath', AssetPrep::samplePhoto())->with('opts', [
            'photo' => (bool) $d['photo_default'], 'photo_shape' => $d['photo_shape'], 'photo_scale' => (float) $d['photo_scale'], 'qr' => (bool) $d['qr_on'],
            'verify_line' => (bool) $d['verify_line'], 'security' => (bool) $d['security_border'], 'watermark' => trim((string) ($d['watermark'] ?? '')),
            'result_mode' => $d['result_mode'], 'hmac' => '7F3A-92BC-10DE',
        ])->with('results', [
            ['name' => 'Computer Fundamentals', 'hours' => '26', 'obtained' => '88', 'max' => '100', 'percent' => '88.0', 'grade' => 'A', 'result' => 'Pass'],
            ['name' => 'MS Office Professional', 'hours' => '52', 'obtained' => '91', 'max' => '100', 'percent' => '91.0', 'grade' => 'A+', 'result' => 'Pass'],
            ['name' => 'Graphic Designing', 'hours' => '52', 'obtained' => '76', 'max' => '100', 'percent' => '76.0', 'grade' => 'B', 'result' => 'Pass'],
        ]);

        foreach ($this->ownInstitute($d) as $property => $value) {
            $data = $data->with($property, $value);
        }

        $pdf = (new CertificateRenderer)->pdf($data, $key, (bool) $request->boolean('bw'));
        $png = CertificatePreview::pdfToPng($pdf, 110);

        abort_if($png === null, 501, __('PNG preview needs pdftoppm on the server.'));

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The institute, logo, seal and signers of the preview: unsaved names and texts, saved images. @param array<string, mixed> $d @return array<string, mixed> */
    private function ownInstitute(array $d): array
    {
        $s = new CertificateSettings;
        $company = Company::query()->findOrFail($this->tenant()->companyId());
        $saved = $s->signers();
        $signers = isset($d['signers'])
            ? collect($d['signers'])->map(fn ($x, $i) => ['name' => trim((string) ($x['name'] ?? '')), 'title' => trim((string) ($x['title'] ?? '')), 'image' => $saved[$i]['image'] ?? null])->where('name', '!=', '')->values()->all()
            : $saved;

        return [
            'instituteName' => $company->legal_name ?: $company->name, 'instituteNameUr' => null, 'branchName' => null,
            'address' => trim(implode(', ', array_filter([$company->address, $company->city]))) ?: null, 'phones' => array_values(array_filter([Pk::displayPhone($company->phone)])),
            'logoPath' => CertificateSettings::resolve($s->logoRef()), 'sealPath' => CertificateSettings::resolve($s->sealRef()),
            'registrationText' => trim((string) (array_key_exists('registration_text', $d) ? $d['registration_text'] : $s->registrationText())) ?: null,
            'signers' => array_map(fn ($x) => ['image' => CertificateSettings::resolve($x['image'])] + $x, $signers),
        ];
    }

    /** Branding images are served through this authenticated route (private disk). The file name is a generated uuid: no path input. */
    public function branding(Request $request, string $file): BinaryFileResponse
    {
        abort_unless(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(png|jpg|webp)$/', $file) === 1, 404);
        $path = 'certificates/'.$this->tenant()->companyId().'/branding/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function brandingUrl(?string $ref): ?string
    {
        if ($ref === null || ! str_starts_with($ref, 'local:certificates/')) {
            return null;
        }

        return route('certificates.branding', basename($ref));
    }

    /** Re-encode-free safe store: validated image type, random file name, private disk, never overwrites an older file. */
    private function store(UploadedFile $file, string $dir): string
    {
        $ext = match (strtolower((string) $file->guessExtension())) {
            'jpeg', 'jpg' => 'jpg',
            'png' => 'png',
            'webp' => 'webp',
            default => abort(422, __('Unsupported image type.')),
        };
        $name = (string) Str::uuid().'.'.$ext;
        Storage::disk('local')->putFileAs($dir, $file, $name);

        return 'local:'.$dir.'/'.$name;
    }
}
