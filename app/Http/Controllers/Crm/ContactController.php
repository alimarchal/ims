<?php

namespace App\Http\Controllers\Crm;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ContactRequest;
use App\Models\Crm\MarketingContact;
use App\Models\Crm\MarketingContactTag;
use App\Services\Crm\DuplicateFinder;
use App\Services\Crm\Phone;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    use CrmSupport;

    public function index(Request $request): Response
    {
        $page = $this->query()->with('tags:contact_id,tag')->paginate($this->perPage($request))->withQueryString();
        $user = $request->user();
        $company = (string) app(CurrentTenant::class)->companyId();

        $totals = MarketingContact::query()->selectRaw('count(*) as total, count(*) filter (where opted_out_at is not null) as opted_out,
            count(*) filter (where opted_out_at is null and (sms_consent or whatsapp_consent or email_consent)) as consenting')->first();

        return Inertia::render('Crm/Contacts/Index', [
            'contacts' => ['data' => collect($page->items())->map(fn (MarketingContact $c) => $this->row($c))->all(), 'meta' => $this->meta($page)],
            'totals' => ['total' => (int) $totals->total, 'consenting' => (int) $totals->consenting, 'opted_out' => (int) $totals->opted_out],
            'options' => [
                'sources' => MarketingContact::SOURCES, 'branches' => $this->branchChoices($request),
                'tags' => DB::table('marketing_contact_tags')->where('company_id', $company)->select('tag')->distinct()->orderBy('tag')->limit(200)->pluck('tag')->all(),
            ],
            'can' => ['manage' => $user->can('crm.manage'), 'import' => $user->can('crm.import'), 'campaigns' => $user->can('crm.campaigns')],
        ]);
    }

    public function store(ContactRequest $request): RedirectResponse
    {
        $d = $request->validated();
        $phone = Phone::normalize($d['phone'] ?? null);
        $email = Phone::email($d['email'] ?? null);
        $this->assertFree($phone, $email, null);

        DB::transaction(function () use ($d, $phone, $email, $request): void {
            $c = new MarketingContact;
            $c->fill(['name' => trim($d['name']), 'phone' => $phone, 'email' => $email, 'source' => $d['source'], 'notes' => $d['notes'] ?? null]);
            $c->forceFill(['id' => (string) Str::uuid7(), 'created_by' => $request->user()->id, 'branch_id' => $this->branchFor($request, $d)]);
            $this->applyConsent($c, $d);
            $c->save();
            $this->syncTags($c, (array) ($d['tags'] ?? []));
        });

        Flash::success(__('Contact added.'));

        return back();
    }

    public function update(ContactRequest $request, MarketingContact $contact): RedirectResponse
    {
        $d = $request->validated();
        $phone = Phone::normalize($d['phone'] ?? null);
        $email = Phone::email($d['email'] ?? null);
        $this->assertFree($phone, $email, $contact->id);

        DB::transaction(function () use ($d, $phone, $email, $contact): void {
            $contact->fill(['name' => trim($d['name']), 'phone' => $phone, 'email' => $email, 'source' => $d['source'], 'notes' => $d['notes'] ?? null]);
            $this->applyConsent($contact, $d);
            $contact->save();
            $this->syncTags($contact, (array) ($d['tags'] ?? []));
        });

        Flash::success(__('Contact saved.'));

        return back();
    }

    public function destroy(MarketingContact $contact): RedirectResponse
    {
        $contact->delete();
        Flash::success(__('Contact deleted.'));

        return back();
    }

    public function optOut(MarketingContact $contact): RedirectResponse
    {
        $contact->forceFill(['opted_out_at' => now()])->save();
        Flash::success(__('Marked as opted out. No campaign message will be sent.'));

        return back();
    }

    /** The person asked to hear from us again: records a new consent. */
    public function optIn(Request $request, MarketingContact $contact): RedirectResponse
    {
        $d = $request->validate(['confirm' => ['accepted']]);
        $contact->forceFill(['opted_out_at' => null, 'whatsapp_consent' => $contact->phone !== null, 'sms_consent' => $contact->phone !== null, 'email_consent' => $contact->email !== null,
            'consent_at' => now(), 'consent_source' => 'manual re-subscribe by '.$request->user()->name])->save();
        Flash::success(__('Subscribed again.'));

        return back();
    }

    public function check(Request $request): JsonResponse
    {
        $d = $request->validate(['phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'string', 'max:190'], 'except' => ['nullable', 'uuid']]);

        return response()->json(['matches' => app(DuplicateFinder::class)->find(array_filter([Phone::normalize($d['phone'] ?? null)]), array_filter([Phone::email($d['email'] ?? null)]), null, $d['except'] ?? null)]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query()->with('tags:contact_id,tag');
        $name = 'contacts-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Mobile', 'Email', 'Source', 'Tags', 'SMS consent', 'WhatsApp consent', 'E-mail consent', 'Consent date', 'Consent source', 'Opted out', 'Notes', 'Added'], ',', '"', '\\');
            $query->reorder()->orderBy('marketing_contacts.created_at')->chunk(500, function ($rows) use ($out): void {
                foreach ($rows as $c) {
                    fputcsv($out, [$c->name, Phone::display($c->phone), $c->email, $c->source, $c->tags->pluck('tag')->implode(', '), $c->sms_consent ? 'yes' : 'no', $c->whatsapp_consent ? 'yes' : 'no',
                        $c->email_consent ? 'yes' : 'no', $c->consent_at?->toDateString(), $c->consent_source, $c->opted_out_at?->toDateString(), $c->notes, $c->created_at?->toDateString()], ',', '"', '\\');
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return QueryBuilder<MarketingContact> */
    private function query(): QueryBuilder
    {
        return QueryBuilder::for(MarketingContact::query())
            ->allowedFilters([
                AllowedFilter::exact('source', 'marketing_contacts.source'),
                AllowedFilter::exact('import_id', 'marketing_contacts.import_id'),
                AllowedFilter::callback('tag', fn (Builder $q, $v) => $q->whereExists(fn ($w) => $w->select(DB::raw(1))->from('marketing_contact_tags as t')->whereColumn('t.contact_id', 'marketing_contacts.id')->whereIn('t.tag', array_map('mb_strtolower', (array) $v)))),
                AllowedFilter::callback('consent', fn (Builder $q, $v) => match ((string) (is_array($v) ? $v[0] : $v)) {
                    'sms', 'whatsapp', 'email' => $q->consenting((string) (is_array($v) ? $v[0] : $v)),
                    'none' => $q->whereNull('opted_out_at')->where('sms_consent', false)->where('whatsapp_consent', false)->where('email_consent', false),
                    'opted_out' => $q->whereNotNull('opted_out_at'),
                    default => $q,
                }),
                AllowedFilter::callback('q', function (Builder $q, $v) {
                    $text = mb_strtolower(trim((string) $v));
                    $phone = Phone::normalize($text);
                    $digits = preg_replace('/\D+/', '', $text);
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $text).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(marketing_contacts.name) like ?', [$like])->orWhereRaw("lower(coalesce(marketing_contacts.email, '')) like ?", [$like])
                        ->when($phone, fn ($x) => $x->orWhere('marketing_contacts.phone', $phone))->when(strlen($digits) >= 4, fn ($x) => $x->orWhereRaw("coalesce(marketing_contacts.phone, '') like ?", ['%'.$digits.'%'])));
                }),
            ])
            ->allowedSorts(['created_at', 'name', 'source'])->defaultSort('-created_at');
    }

    /** @return array<string, mixed> */
    private function row(MarketingContact $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'source' => $c->source, 'notes' => $c->notes, 'tags' => $c->tags->pluck('tag')->all(),
            'sms_consent' => $c->sms_consent, 'whatsapp_consent' => $c->whatsapp_consent, 'email_consent' => $c->email_consent, 'consent_at' => $c->consent_at?->toIso8601String(),
            'consent_source' => $c->consent_source, 'opted_out_at' => $c->opted_out_at?->toIso8601String(), 'branch_id' => $c->branch_id, 'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /** A phone / e-mail may belong to one contact only (wherever it was added). */
    private function assertFree(?string $phone, ?string $email, ?string $exceptId): void
    {
        $hit = collect(app(DuplicateFinder::class)->find(array_filter([$phone]), array_filter([$email]), null, $exceptId))->firstWhere('type', 'contact');

        if ($hit !== null) {
            throw RuleViolation::because('duplicate_contact', __(':name already has this number or e-mail.', ['name' => $hit['name']]));
        }
    }

    /** @param  array<string, mixed>  $d */
    private function applyConsent(MarketingContact $c, array $d): void
    {
        $new = ['sms_consent' => (bool) ($d['sms_consent'] ?? false), 'whatsapp_consent' => (bool) ($d['whatsapp_consent'] ?? false), 'email_consent' => (bool) ($d['email_consent'] ?? false)];
        $gained = collect($new)->contains(fn ($v, $k) => $v && ! $c->{$k});
        $c->forceFill($new);

        if ($gained) {
            $c->forceFill(['consent_at' => now(), 'consent_source' => mb_substr((string) ($d['consent_source'] ?? 'manual'), 0, 80) ?: 'manual']);
        }
    }

    /** @param  list<string>  $tags */
    private function syncTags(MarketingContact $c, array $tags): void
    {
        $clean = collect($tags)->map(fn ($t) => \App\Services\Crm\Import\RowParser::tag((string) $t))->filter()->unique()->values();
        MarketingContactTag::query()->where('contact_id', $c->id)->delete();

        foreach ($clean as $t) {
            DB::table('marketing_contact_tags')->insertOrIgnore(['company_id' => $c->company_id, 'contact_id' => $c->id, 'tag' => $t]);
        }
    }

    /** @param  array<string, mixed>  $d */
    private function branchFor(Request $request, array $d): ?string
    {
        $current = app(CurrentTenant::class)->branchId();

        if ($current !== null) {
            return $current;
        }

        $b = (string) ($d['branch_id'] ?? '');

        return $b !== '' && in_array($b, $this->accessibleBranches($request), true) ? $b : null; // null = the whole institute
    }
}
