<?php

namespace App\Http\Controllers\Online;

use App\Http\Controllers\Controller;
use App\Models\Online\OnlineLink;
use App\Services\Audit\AuditLogger;
use App\Services\Online\PosterRenderer;
use App\Services\Pdf\PdfFactory;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Campaign links: short URL per campaign and branch, QR (PNG), A4 poster (PDF / PNG), WhatsApp text, visits and submissions. */
class LinkController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = app(CurrentTenant::class);
        $ids = $tenant->accessibleBranchIds($request->user());
        $links = OnlineLink::query()->where(fn ($q) => $q->whereNull('online_links.branch_id')->orWhereIn('online_links.branch_id', $ids))
            ->orderByDesc('is_active')->orderByDesc('created_at')->limit(300)->get();
        $branchNames = DB::table('branches')->whereIn('id', $ids)->pluck('name', 'id');

        return Inertia::render('Online/Links', [
            'links' => $links->map(fn (OnlineLink $l) => [
                'id' => $l->id, 'name' => $l->name, 'code' => $l->code, 'url' => $l->url(), 'page' => $l->page, 'channel' => $l->channel,
                'branch' => $l->branch_id ? ($branchNames[$l->branch_id] ?? '-') : null, 'coupon_code' => $l->coupon_code, 'is_default' => $l->is_default,
                'is_active' => $l->is_active, 'live' => $l->isLive(), 'expires_on' => $l->expires_on?->toDateString(), 'visits' => $l->visits, 'submissions' => $l->submissions,
                'utm_campaign' => $l->utm_campaign, 'whatsapp' => PosterRenderer::whatsappText($l),
            ])->all(),
            'branches' => DB::table('branches')->whereIn('id', $tenant->branchId() ? [$tenant->branchId()] : $ids)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($b) => ['value' => (string) $b->id, 'label' => (string) $b->name])->all(),
            'all_branches_allowed' => $tenant->branchId() === null && $request->user()->can('branches.view_all'),
            'png' => PosterRenderer::pngAvailable(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $d = $this->validated($request);
        $link = new OnlineLink;
        $link->fill($d);
        $link->forceFill(['id' => (string) Str::uuid7(), 'branch_id' => $d['branch_id'] ?? null, 'code' => SettingsController::code(), 'is_active' => true, 'created_by' => $request->user()->id])->save();
        $audit->log('online.link_created', $link, ['code' => $link->code, 'page' => $link->page]);
        Flash::success(__('Link created: :url', ['url' => $link->url()]));

        return back(303);
    }

    public function update(Request $request, string $link, AuditLogger $audit): RedirectResponse
    {
        $row = $this->find($request, $link);
        if ($request->has('is_active') && count($request->all()) === 1) {
            $row->forceFill(['is_active' => $request->boolean('is_active')])->save();
        } else {
            $d = $this->validated($request);
            unset($d['branch_id']);
            $row->fill($d)->save();
        }
        $audit->log('online.link_updated', $row, ['active' => $row->is_active]);
        Flash::success(__('Link saved.'));

        return back(303);
    }

    public function qr(Request $request, string $link): \Symfony\Component\HttpFoundation\Response
    {
        $row = $this->find($request, $link);
        $png = PosterRenderer::qrPng($row->url(), 1024);

        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="qr-'.$row->code.'.png"', 'Cache-Control' => 'private, no-store']);
    }

    public function poster(Request $request, string $link, PosterRenderer $renderer): \Symfony\Component\HttpFoundation\Response
    {
        $row = $this->find($request, $link);
        $d = $request->validate(['format' => ['nullable', Rule::in(['pdf', 'png'])], 'lang' => ['nullable', Rule::in(['en', 'ur', 'both'])], 'headline' => ['nullable', 'string', 'max:80']]);
        $pdf = $renderer->pdf($row, $d['lang'] ?? 'both', $d['headline'] ?? null);

        if (($d['format'] ?? 'pdf') === 'png') {
            $png = $renderer->png($pdf);
            abort_if($png === null, 404);

            return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="poster-'.$row->code.'.png"', 'Cache-Control' => 'private, no-store']);
        }

        return PdfFactory::inline($pdf, 'poster-'.$row->code.'.pdf');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $ids = app(CurrentTenant::class)->accessibleBranchIds($request->user());
        $tag = ['nullable', 'string', 'max:60', 'regex:/^[\pL\pN _.\-]+$/u'];

        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'page' => ['required', Rule::in(OnlineLink::PAGES)],
            'channel' => ['required', Rule::in(OnlineLink::CHANNELS)],
            'branch_id' => ['nullable', 'uuid', Rule::in($ids)],
            'utm_source' => $tag, 'utm_medium' => $tag, 'utm_campaign' => [...$tag, 'max:80'],
            'coupon_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/', Rule::requiredIf(fn () => $request->input('page') === 'offer')],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $current = app(CurrentTenant::class)->branchId();
        if ($current !== null) {
            $d['branch_id'] = $current; // inside one branch, links belong to that branch
        } elseif (empty($d['branch_id']) && ! $request->user()->can('branches.view_all')) {
            abort(422, __('Choose a branch.'));
        }
        if (! empty($d['coupon_code'])) {
            $d['coupon_code'] = strtoupper($d['coupon_code']);
        }

        return $d;
    }

    private function find(Request $request, string $id): OnlineLink
    {
        $ids = app(CurrentTenant::class)->accessibleBranchIds($request->user());

        return OnlineLink::query()->where(fn ($q) => $q->whereNull('online_links.branch_id')->orWhereIn('online_links.branch_id', $ids))->findOrFail($id);
    }
}
