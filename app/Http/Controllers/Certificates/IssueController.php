<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\IssueCertificatesRequest;
use App\Http\Requests\Certificates\PreviewCertificateRequest;
use App\Models\Academic\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateSettings;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\EligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Issue wizard (pick students -> design -> language/print options -> preview and confirm) and bulk issue. */
class IssueController extends CertificatesController
{
    public function __construct(
        private readonly CertificateIssuer $issuer,
        private readonly EligibilityService $eligibility,
        private readonly CertificateSettings $settings,
    ) {}

    public function wizard(Request $request): Response
    {
        $ids = collect((array) $request->query('enrollments', []))->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->take(50)->values();
        $enrollments = Enrollment::query()->whereIn('id', $ids)->with(['student', 'program'])->get();
        $eval = $this->eligibility->evaluate($enrollments);
        $first = $enrollments->first();

        $templates = collect(CertificateTemplates::all())->map(fn ($t) => [
            'key' => $t['key'],
            'name' => $t['name'],
            'description' => $t['description'],
            'orientation' => $t['orientation'],
            'thumb' => route('certificates.templates.thumbnail', $t['key']),
        ])->values();

        return Inertia::render('Certificates/Issue/Wizard', [
            'students' => $enrollments->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'student' => $e->student->full_name,
                'admission_no' => $e->student->admission_no,
                'program' => $e->program->name,
                'ready' => $eval[$e->id]['ok'],
                'reasons' => $eval[$e->id]['reasons'],
                'percent' => $eval[$e->id]['result']['percent'],
                'grade' => $eval[$e->id]['result']['grade'],
                'courses' => count(array_filter($eval[$e->id]['result']['courses'], fn ($c) => $c['status'] === 'done')),
            ])->values()->all(),
            'templates' => $templates,
            'defaults' => [
                'template' => $this->settings->defaultTemplate($enrollments->pluck('program_id')->unique()->count() === 1 ? $first?->program_id : null),
                'language' => $this->settings->defaultLanguage(),
                'bw' => $this->settings->defaultBlackAndWhite(),
            ],
            'signers' => collect($this->settings->signers())->map(fn ($s) => ['name' => $s['name'], 'title' => $s['title']])->all(),
            'verify_base' => $this->settings->verificationBaseUrl(),
            'can_settings' => $this->user($request)->can('certificates.settings'),
        ]);
    }

    public function preview(PreviewCertificateRequest $request): HttpResponse
    {
        $enrollment = Enrollment::query()->whereKey($request->validated('enrollment'))->firstOrFail();
        $pdf = $this->issuer->preview($enrollment, $request->validated('template'), $request->validated('language'), $request->boolean('bw'), $request->overrides());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(IssueCertificatesRequest $request): JsonResponse
    {
        $enrollments = Enrollment::query()->whereIn('id', $request->validated('enrollments'))->get();
        if (! app()->runningUnitTests()) {
            set_time_limit(300); // one PDF per student, up to 50
        }

        $results = $this->issuer->issueMany($enrollments, $request->validated('template'), $request->validated('language'), $request->boolean('bw'), $this->user($request), $request->overrides());

        // ids the caller sent that this user cannot see (other branch/company) are reported as not found, never as "exists elsewhere"
        $seen = $enrollments->pluck('id')->all();
        foreach ($request->validated('enrollments') as $id) {
            if (! in_array($id, $seen, true)) {
                $results[] = ['enrollment_id' => $id, 'ok' => false, 'reason' => 'not_found', 'message' => __('Enrolment not found.')];
            }
        }

        return response()->json([
            'results' => $results,
            'issued' => count(array_filter($results, fn ($r) => $r['ok'])),
            'failed' => count(array_filter($results, fn ($r) => ! $r['ok'])),
        ]);
    }
}
