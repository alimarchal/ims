<?php

namespace App\Http\Controllers\Crm;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CampaignRequest;
use App\Jobs\Crm\SendCampaign;
use App\Models\Crm\Campaign;
use App\Models\Crm\Lead;
use App\Models\Crm\MarketingContact;
use App\Models\Messaging\MessageTemplate;
use App\Services\Crm\Campaigns\AudienceBuilder;
use App\Services\Crm\Campaigns\CampaignRunner;
use App\Services\Messaging\MessagingSettings;
use App\Services\Messaging\ProviderRegistry;
use App\Services\Messaging\RuleDefaults;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Database\Sql;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    use CrmSupport;

    private const MAX_RECIPIENTS = 5000;

    public function __construct(private readonly AudienceBuilder $audience) {}

    public function index(Request $request): Response
    {
        $page = $this->filtered($request)->with('creator:id,name')->orderByDesc('created_at')->paginate($this->perPage($request))->withQueryString();
        $ids = collect($page->items())->pluck('id')->all();
        $stats = DB::table('campaign_recipients as r')->leftJoin('message_outbox as o', 'o.id', '=', 'r.outbox_id')
            ->where('r.company_id', app(CurrentTenant::class)->companyId())->whereIn('r.campaign_id', $ids)
            ->selectRaw('r.campaign_id, COALESCE(o.status, r.status) as st, count(*) as n')->groupBy('r.campaign_id', 'st')->get()->groupBy('campaign_id');

        return Inertia::render('Crm/Campaigns/Index', [
            'campaigns' => ['data' => collect($page->items())->map(fn (Campaign $c) => $this->row($c) + ['stats' => $this->fold($stats[$c->id] ?? collect())])->all(), 'meta' => $this->meta($page)],
            'whatsapp_mode' => app(ProviderRegistry::class)->whatsapp()->mode(),
        ]);
    }

    /** `filter[q|status|channel|from|to]` of the list; anything malformed is ignored. */
    private function filtered(Request $request): Builder
    {
        $filter = $request->query('filter');
        $value = fn (string $key): string => is_array($filter) && is_string($filter[$key] ?? null) ? trim($filter[$key]) : '';
        $isDate = fn (string $v): bool => Carbon::hasFormat($v, 'Y-m-d');

        return Campaign::query()
            ->when($value('q') !== '', fn (Builder $q) => $q->where('name', Sql::ilike(), '%'.addcslashes($value('q'), '%_\\').'%'))
            ->when($value('status') !== '', fn (Builder $q) => $q->whereIn('status', explode(',', $value('status'))))
            ->when($value('channel') !== '', fn (Builder $q) => $q->whereJsonContains('channels', $value('channel')))
            ->when($isDate($value('from')), fn (Builder $q) => $q->whereDate('created_at', '>=', $value('from')))
            ->when($isDate($value('to')), fn (Builder $q) => $q->whereDate('created_at', '<=', $value('to')));
    }

    public function create(Request $request): Response
    {
        $company = (string) app(CurrentTenant::class)->companyId();
        RuleDefaults::ensure($company);
        $texts = [];

        foreach (MessageTemplate::query()->whereIn('channel', ['whatsapp', 'sms'])->where('is_active', true)->orderBy('channel')->get(['key', 'channel', 'locale', 'body']) as $t) {
            $texts[$t->key][$t->locale] ??= $t->body;
        }

        return Inertia::render('Crm/Campaigns/Create', [
            'programs' => $this->programs(),
            'branches' => $this->branchChoices($request),
            'statuses' => DB::table('student_statuses')->where('company_id', $company)->where('is_active', true)->orderBy('sort')->get(['code', 'label_en', 'label_ur']),
            'lead_statuses' => Lead::STATUSES,
            'tags' => DB::table('marketing_contact_tags')->where('company_id', $company)->select('tag')->distinct()->orderBy('tag')->limit(200)->pluck('tag')->all(),
            'sources' => MarketingContact::SOURCES,
            'templates' => collect(TemplateDefaults::KEYS)->filter(fn ($k) => isset($texts[$k['key']]))->map(fn ($k) => ['key' => $k['key'], 'label' => $k['label'], 'texts' => $texts[$k['key']]])->values()->all(),
            'placeholders' => ['student_name', 'institute', 'branch'],
            'defaults' => ['channels' => MessagingSettings::defaultChannels($company), 'locale' => MessagingSettings::defaultLocale($company), 'quiet' => MessagingSettings::quietHours($company), 'cap' => MessagingSettings::dailyCap($company)],
            'whatsapp_mode' => app(ProviderRegistry::class)->whatsapp()->mode(),
            'footer' => CampaignRunner::FOOTER,
            'timezone' => MessagingSettings::timezone($company),
            'max' => self::MAX_RECIPIENTS,
        ]);
    }

    /** How many people match, and how many can really be reached (consent). */
    public function preview(Request $request): JsonResponse
    {
        $d = $request->validate(['audience' => ['required', 'array'], 'channels' => ['required', 'array'], 'channels.*' => ['in:sms,whatsapp,email']]);

        return response()->json($this->audience->preview($this->audienceFrom($request, $d['audience']), $d['channels'], $this->accessibleBranches($request)));
    }

    public function store(CampaignRequest $request): JsonResponse
    {
        $d = $request->validated();
        $aud = $this->audienceFrom($request, $d['audience']);

        if (! collect(AudienceBuilder::SOURCES)->contains(fn ($s) => $aud[$s]['enabled'])) {
            throw RuleViolation::because('campaign_no_audience', __('Choose at least one group of people to write to.'));
        }

        $preview = $this->audience->preview($aud, $d['channels'], $this->accessibleBranches($request));

        if ($preview['reachable'] === 0) {
            throw RuleViolation::because('campaign_nobody', __('Nobody in this audience has agreed to receive messages on the chosen channels.'));
        }

        if ($preview['total'] > self::MAX_RECIPIENTS) {
            throw RuleViolation::because('campaign_too_big', __('Too many people (:n). Narrow the audience to at most :max.', ['n' => $preview['total'], 'max' => self::MAX_RECIPIENTS]));
        }

        $tenant = app(CurrentTenant::class);
        $later = $d['when'] === 'later';
        $at = $later ? CarbonImmutable::parse($d['scheduled_at'], MessagingSettings::timezone())->setTimezone(config('app.timezone')) : null;
        $c = new Campaign;
        $c->forceFill([
            'id' => (string) Str::uuid7(), 'branch_id' => $tenant->branchId(), 'name' => trim($d['name']), 'status' => $later ? 'scheduled' : 'running', 'audience' => $aud, 'channels' => array_values(array_unique($d['channels'])),
            'locale' => $d['locale'], 'template_key' => $d['template_key'] ?? null, 'subject' => $d['subject'] ?? null, 'body' => trim($d['body']), 'scheduled_at' => $at,
            'started_at' => $later ? null : now(), 'created_by' => $request->user()->id,
        ])->save();

        if (! $later) {
            SendCampaign::dispatch((string) $c->company_id, (string) $c->id, $c->branch_id ? (string) $c->branch_id : null);
        }

        Flash::success($later ? __('Campaign scheduled.') : __('Campaign started. Messages are being queued.'));

        return response()->json(['id' => $c->id], 201);
    }

    public function show(Request $request, Campaign $campaign): Response
    {
        $campaign->load('creator:id,name');
        $problems = DB::table('campaign_recipients as r')->leftJoin('message_outbox as o', 'o.id', '=', 'r.outbox_id')
            ->where('r.company_id', $campaign->company_id)->where('r.campaign_id', $campaign->id)
            ->where(fn ($q) => $q->where('r.status', 'skipped')->orWhere('o.status', 'failed'))
            ->orderBy('r.created_at')->limit(60)->get(['r.source_type', 'r.source_id', 'r.channel', 'r.status', 'r.skip_reason', 'o.status as outbox_status', 'o.error']);
        $names = $this->names($campaign->company_id, $problems);

        return Inertia::render('Crm/Campaigns/Show', [
            'campaign' => $this->row($campaign) + ['body' => $campaign->body, 'subject' => $campaign->subject, 'audience' => $campaign->audience, 'locale' => $campaign->locale],
            'report' => CampaignRunner::report($campaign),
            'problems' => $problems->map(fn ($p) => ['name' => $names[$p->source_type][$p->source_id] ?? '-', 'type' => $p->source_type, 'channel' => $p->channel,
                'reason' => $p->outbox_status === 'failed' ? ($p->error ?: 'failed') : $p->skip_reason])->all(),
            'can' => ['cancel' => in_array($campaign->status, ['scheduled', 'draft'], true)],
            'whatsapp_mode' => app(ProviderRegistry::class)->whatsapp()->mode(),
        ]);
    }

    public function cancel(Campaign $campaign): RedirectResponse
    {
        if (! in_array($campaign->status, ['scheduled', 'draft'], true)) {
            throw RuleViolation::because('campaign_started', __('This campaign has already started and cannot be cancelled.'));
        }

        $campaign->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();
        Flash::success(__('Campaign cancelled.'));

        return back();
    }

    /** @param  array<string, mixed>  $raw @return array<string, mixed> */
    private function audienceFrom(Request $request, array $raw): array
    {
        $aud = AudienceBuilder::normalize($raw);
        $accessible = $this->accessibleBranches($request);

        foreach (AudienceBuilder::SOURCES as $s) {
            if (! empty($aud[$s]['branch_id']) && ! in_array($aud[$s]['branch_id'], $accessible, true)) {
                $aud[$s]['branch_id'] = null;
            }
        }

        $aud['leads']['statuses'] = array_values(array_intersect($aud['leads']['statuses'], Lead::STATUSES)) ?: Lead::OPEN;
        $aud['contacts']['tags'] = array_values(array_unique(array_map(fn ($t) => mb_strtolower(trim((string) $t)), $aud['contacts']['tags'])));
        $aud['students']['statuses'] = array_values(array_filter(array_map('strval', $aud['students']['statuses'])));

        return $aud;
    }

    /** @return array<string, mixed> */
    private function row(Campaign $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'channels' => $c->channels, 'scheduled_at' => $c->scheduled_at?->toIso8601String(), 'started_at' => $c->started_at?->toIso8601String(),
            'finished_at' => $c->finished_at?->toIso8601String(), 'created_at' => $c->created_at?->toIso8601String(), 'by' => $c->creator?->name,
        ];
    }

    /** @param  Collection<int, object>  $rows @return array{queued: int, sent: int, failed: int, skipped: int} */
    private function fold($rows): array
    {
        $o = ['queued' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($rows as $r) {
            $o[$r->st] = ($o[$r->st] ?? 0) + (int) $r->n;
        }

        return $o;
    }

    /** @return array<string, array<string, string>> */
    private function names(string $company, $problems): array
    {
        $out = ['student' => [], 'lead' => [], 'contact' => []];

        foreach ($problems->groupBy('source_type') as $type => $rows) {
            $ids = $rows->pluck('source_id')->unique()->all();
            $out[$type] = match ($type) {
                'student' => DB::table('students')->where('company_id', $company)->whereIn('id', $ids)->selectRaw("id, trim(first_name || ' ' || coalesce(last_name, '')) as n")->pluck('n', 'id')->all(),
                'lead' => DB::table('leads')->where('company_id', $company)->whereIn('id', $ids)->pluck('name', 'id')->all(),
                default => DB::table('marketing_contacts')->where('company_id', $company)->whereIn('id', $ids)->pluck('name', 'id')->all(),
            };
        }

        return $out;
    }
}
