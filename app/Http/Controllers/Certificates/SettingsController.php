<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\SaveCertificateSettingsRequest;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateSettings;
use App\Services\Certificates\CertificateTemplates;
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
                'signers' => array_map(fn ($i) => [
                    'name' => $signers[$i]['name'] ?? '',
                    'title' => $signers[$i]['title'] ?? '',
                    'image_url' => $this->brandingUrl($signers[$i]['image'] ?? null),
                ], [0, 1, 2]),
            ],
            'templates' => collect(CertificateTemplates::all())->map(fn ($t) => ['value' => $t['key'], 'label' => $t['name']])->values()->all(),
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
        ];

        foreach ($values as $key => $value) {
            Setting::put($key, $value, Str::before($key, '.'));
        }

        app(AuditLogger::class)->log('certificate.settings_changed', null, ['keys' => array_keys($values)]);

        return back(303)->with('success', __('Certificate settings saved.'));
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
