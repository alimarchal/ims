<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\DefaultTemplateRequest;
use App\Models\Academic\Program;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateSettings;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Template gallery; the owner picks the default design for the institute and per programme. */
class TemplateController extends CertificatesController
{
    public function index(Request $request): Response
    {
        $settings = new CertificateSettings;
        $programs = Program::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Certificates/Templates/Index', [
            'templates' => collect(CertificateTemplates::all())->map(fn ($t) => [
                'key' => $t['key'],
                'name' => $t['name'],
                'description' => $t['description'],
                'orientation' => $t['orientation'],
                'thumb' => route('certificates.templates.thumbnail', $t['key']),
            ])->values()->all(),
            'default' => $settings->defaultTemplate(),
            'programs' => $programs->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'template' => Setting::lookup('certificates.program_template.'.$p->id),
            ])->all(),
            'can' => ['settings' => $this->user($request)->can('certificates.settings')],
        ]);
    }

    public function setDefault(DefaultTemplateRequest $request): RedirectResponse
    {
        $program = $request->validated('program');
        $template = $request->validated('template');

        if ($program !== null) {
            Program::query()->whereKey($program)->firstOrFail();
            $template === null
                ? Setting::forget('certificates.program_template.'.$program)
                : Setting::put('certificates.program_template.'.$program, $template, 'certificates');
        } else {
            abort_if($template === null, 422);
            Setting::put('certificates.default_template', $template, 'certificates');
        }

        app(AuditLogger::class)->log('certificate.default_template_changed', null, ['program' => $program, 'template' => $template]);

        return back(303)->with('success', __('Default design saved.'));
    }

    /** Gallery thumbnail (PNG, or an SVG sketch when pdftoppm is missing). Cached on disk; same for every institute. */
    public function thumbnail(string $key): HttpResponse
    {
        abort_unless(CertificateTemplates::exists($key), 404);
        $path = (new CertificatePreview)->thumbnail($key);
        $mime = str_ends_with($path, '.svg') ? 'image/svg+xml' : 'image/png';

        return response((string) file_get_contents($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }
}
