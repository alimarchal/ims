<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\ReissueCertificateRequest;
use App\Http\Requests\Certificates\RevokeCertificateRequest;
use App\Models\Certificate\CertificateIssue;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\Special\SpecialTypes;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Register of issued certificates: search, print again, revoke (with reason), reissue. */
class IssuedController extends CertificatesController
{
    public function __construct(private readonly CertificateIssuer $issuer) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $issues = QueryBuilder::for(CertificateIssue::query()->select('certificate_issues.*'))
            ->allowedFilters([
                AllowedFilter::callback('q', function ($q, $v) {
                    $term = trim((string) $v);
                    $q->where(fn ($w) => $w->where('certificate_issues.serial', Sql::ilike(), '%'.addcslashes($term, '%_\\').'%')
                        ->orWhere('certificate_issues.verify_code', strtoupper(preg_replace('/\s+/', '', $term)))
                        ->orWhereRaw('lower('.Sql::json('certificate_issues.snapshot', 'holder_name').') like ?', ['%'.mb_strtolower(addcslashes($term, '%_\\')).'%']));
                }),
                AllowedFilter::callback('status', fn ($q, $v) => match ($v) {
                    'valid' => $q->whereNull('certificate_issues.revoked_at'),
                    'revoked' => $q->whereNotNull('certificate_issues.revoked_at'),
                    default => $q,
                }),
                AllowedFilter::callback('template', fn ($q, $v) => $q->whereRaw(Sql::json('certificate_issues.snapshot', 'template_key').' = ?', [(string) $v])),
                self::dateFilter('from', 'certificate_issues.issued_on', '>='),
                self::dateFilter('to', 'certificate_issues.issued_on', '<='),
            ])
            ->allowedSorts(['issued_on', 'serial'])
            ->defaultSort('-issued_on', '-id')
            ->with(['issuer:id,name', 'revoker:id,name', 'branch:id,name,code'])
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Certificates/Issued/Index', [
            'issues' => [
                'data' => collect($issues->items())->map(fn (CertificateIssue $i) => [
                    'id' => $i->id,
                    'kind' => $i->kind ?? 'completion',
                    'kind_label' => SpecialTypes::exists((string) $i->kind) ? SpecialTypes::title($i->kind, app()->getLocale()) : null,
                    'serial' => $i->serial,
                    'code' => $i->verify_code,
                    'holder' => $i->snapshot['holder_name'] ?? '',
                    'admission_no' => $i->snapshot['admission_no'] ?? null,
                    'program' => $i->snapshot['program_name'] ?? '',
                    'issued_on' => $i->issued_on->toDateString(),
                    'grade' => $i->grade,
                    'template' => $i->snapshot['template_key'] ?? null,
                    'language' => $i->language,
                    'bw' => (bool) $i->print_bw,
                    'branch' => $i->branch?->code,
                    'issued_by' => $i->issuer?->name,
                    'revoked_at' => $i->revoked_at?->toIso8601String(),
                    'revoke_reason' => $i->revoke_reason,
                    'revoked_by' => $i->revoker?->name,
                    'verify_url' => $i->snapshot['verify_url'] ?? null,
                ])->all(),
                'meta' => $this->meta($issues),
            ],
            'filters' => (object) (array) $request->query('filter', []),
            'templates' => collect(CertificateTemplates::all())->map(fn ($t) => ['value' => $t['key'], 'label' => $t['name']])->values()->all(),
            'can' => ['issue' => $user->can('certificates.issue'), 'revoke' => $user->can('certificates.revoke')],
        ]);
    }

    public function pdf(Request $request, string $issue): HttpResponse
    {
        $row = CertificateIssue::query()->whereKey($issue)->firstOrFail();

        if ($row->revoked_at !== null) {
            abort(410, __('This certificate has been revoked and cannot be printed.'));
        }

        $bw = $request->has('bw') ? $request->boolean('bw') : null;
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', $row->serial).'.pdf';

        return response($this->issuer->pdf($row, $bw), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function revoke(RevokeCertificateRequest $request, string $issue): RedirectResponse
    {
        $row = CertificateIssue::query()->whereKey($issue)->firstOrFail();
        $this->issuer->revoke($row, $request->validated('reason'), $this->user($request));

        return back(303)->with('success', __('Certificate :serial revoked.', ['serial' => $row->serial]));
    }

    public function reissue(ReissueCertificateRequest $request, string $issue): RedirectResponse
    {
        $row = CertificateIssue::query()->whereKey($issue)->firstOrFail();

        // the replaced certificate is revoked with the stated reason, then a new one is issued (one transaction)
        $new = $this->issuer->reissue($row, $request->validated('template'), $request->validated('language'), $request->boolean('bw'), $this->user($request), $request->validated('reason'));

        return back(303)->with('success', __('Reissued as :serial.', ['serial' => $new->serial]));
    }
}
