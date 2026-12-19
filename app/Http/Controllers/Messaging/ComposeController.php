<?php

namespace App\Http\Controllers\Messaging;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\ComposeRequest;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Messaging\MessageTemplate;
use App\Services\Messaging\Ai\AiAssistant;
use App\Services\Messaging\AudienceQuery;
use App\Services\Messaging\Dispatcher;
use App\Services\Messaging\MessagingSettings;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ProviderRegistry;
use App\Services\Messaging\RuleDefaults;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Announcement / bulk message to a filtered selection of students (consent is applied per channel). */
class ComposeController extends Controller
{
    private const MAX_RECIPIENTS = 1500;

    use BranchVisibility;

    public function create(Request $request, AiAssistant $ai, ProviderRegistry $providers): Response
    {
        $tenant = app(CurrentTenant::class);
        $company = $tenant->companyId();
        RuleDefaults::ensure($company);
        $user = $request->user();

        $templates = MessageTemplate::query()->whereIn('channel', ['whatsapp', 'email'])->where('is_active', true)->get(['key', 'channel', 'locale', 'subject', 'body']);
        $byKey = [];
        foreach ($templates as $t) {
            $slot = &$byKey[$t->key][$t->locale];
            $slot ??= ['subject' => null, 'body' => null];
            $t->channel->value === 'email' ? $slot['subject'] = $t->subject : $slot['body'] = $t->body;
            unset($slot);
        }

        return Inertia::render('Messaging/Compose', [
            'branches' => Branch::query()->whereIn('id', $this->accessibleBranches($request))->orderBy('name')->get(['id', 'name', 'code']),
            'current_branch' => $tenant->branchId(),
            'programs' => Program::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_ur']),
            'statuses' => DB::table('student_statuses')->where('company_id', $company)->where('is_active', true)->orderBy('sort')->get(['code', 'label_en', 'label_ur']),
            'templates' => collect(TemplateDefaults::KEYS)->map(fn ($k) => ['key' => $k['key'], 'label' => $k['label'], 'texts' => $byKey[$k['key']] ?? []])->all(),
            'placeholders' => collect(TemplateDefaults::PLACEHOLDERS)->map(fn ($p, $k) => ['key' => $k, 'label' => ['en' => $p['en'], 'ur' => $p['ur']], 'sample' => $p['sample']])->values()->all(),
            'defaults' => ['channels' => MessagingSettings::defaultChannels($company), 'locale' => MessagingSettings::defaultLocale($company)],
            'whatsapp_mode' => $providers->whatsapp()->mode(),
            'ai' => $user->can('ai.use') && $ai->available($company),
            'max_recipients' => self::MAX_RECIPIENTS,
        ]);
    }

    public function preview(ComposeRequest $request): JsonResponse
    {
        $q = AudienceQuery::students($this->filters($request), $this->accessibleBranches($request));

        return response()->json(AudienceQuery::counts($q));
    }

    public function store(ComposeRequest $request, Messenger $messenger, Dispatcher $dispatcher): RedirectResponse
    {
        $audience = AudienceQuery::students($this->filters($request), $this->accessibleBranches($request));
        $total = (clone $audience)->count();

        if ($total === 0) {
            throw RuleViolation::because('no_recipients', __('No students match this selection.'));
        }

        if ($total > self::MAX_RECIPIENTS) {
            throw RuleViolation::because('too_many_recipients', __('Too many recipients (:n). Narrow the selection to at most :max students.', ['n' => $total, 'max' => self::MAX_RECIPIENTS]));
        }

        $token = (string) ($request->validated('token') ?: Str::uuid());
        $channels = array_values(array_unique($request->validated('channels')));
        $queued = 0;
        $skipped = 0;
        if (! app()->runningUnitTests()) {
            @set_time_limit(120); // a big announcement; never in tests (it would arm a timer for the whole test run)
        }

        $audience->orderBy('students.id')->chunkById(100, function ($students) use (&$queued, &$skipped, $request, $messenger, $channels, $token) {
            foreach ($students as $student) {
                $rows = $messenger->queue('announcement', $student, [
                    'locale' => $request->validated('locale'), '_body' => $request->validated('body'), '_subject' => $request->validated('subject') ?: null,
                    '_dedupe' => 'ann:'.$token.':'.$student->id, '_created_by' => $request->user()->id, 'message' => $request->validated('body'),
                ], $channels);

                foreach ($rows as $r) {
                    $r->status->value === 'queued' ? $queued++ : $skipped++;
                }
            }
        }, 'students.id', 'id');

        $dispatcher->run(100, app(CurrentTenant::class)->companyId());

        return redirect()->route('messages.index')->with('success', __(':q messages queued, :s skipped (no consent).', ['q' => $queued, 's' => $skipped]));
    }

    /** @return array<string, mixed> */
    private function filters(ComposeRequest $request): array
    {
        $v = $request->validated();

        return ['branch_id' => $v['branch_id'] ?? null, 'program_id' => $v['program_id'] ?? null, 'statuses' => $v['statuses'] ?? ['active'], 'fee' => $v['fee'] ?? 'any',
            'due_days' => $v['due_days'] ?? 7, 'student_ids' => $v['student_ids'] ?? []];
    }
}
