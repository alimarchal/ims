<?php

namespace App\Http\Controllers\Messaging;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Dispatcher;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ProviderRegistry;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class OutboxController extends Controller
{
    use BranchVisibility;

    public function index(Request $request, ProviderRegistry $providers, Messenger $messenger): Response
    {
        $perPage = max(10, min(100, (int) $request->query('per_page', 25)));
        $linkMode = $providers->whatsapp()->mode() === 'link';
        $user = $request->user();

        $base = $this->visibleOutbox($request)
            ->leftJoin('students as s', fn ($j) => $j->on('s.id', '=', 'message_outbox.related_id')->where('message_outbox.related_type', 'student'))
            ->leftJoin('guardians as g', fn ($j) => $j->on('g.id', '=', 'message_outbox.related_id')->where('message_outbox.related_type', 'guardian'))
            ->select(['message_outbox.*', DB::raw("COALESCE(NULLIF(trim(s.first_name || ' ' || s.last_name), ''), g.name) as recipient_name")]);

        $page = QueryBuilder::for($base)
            ->allowedFilters([
                AllowedFilter::exact('status', 'message_outbox.status'),
                AllowedFilter::exact('channel', 'message_outbox.channel'),
                AllowedFilter::exact('template_key', 'message_outbox.template_key'),
                AllowedFilter::callback('created_from', fn ($q, $v) => strtotime((string) $v) ? $q->where('message_outbox.created_at', '>=', (string) $v) : $q),
                AllowedFilter::callback('created_to', fn ($q, $v) => strtotime((string) $v) ? $q->where('message_outbox.created_at', '<', now()->parse((string) $v)->addDay()->toDateString()) : $q),
                AllowedFilter::callback('q', function ($q, $v) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim((string) $v))).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(message_outbox.to_address) like ?', [$like])
                        ->orWhereRaw("lower(s.first_name || ' ' || s.last_name) like ?", [$like])->orWhereRaw('lower(g.name) like ?', [$like]));
                }),
            ])
            ->allowedSorts(['created_at', 'scheduled_at', AllowedSort::callback('sent_at', fn ($q, bool $desc) => $q->orderByRaw(Sql::order('sent_at', $desc))), 'status'])
            ->defaultSort('-created_at')->orderByDesc('message_outbox.id')
            ->paginate($perPage)->withQueryString();

        $counts = $this->visibleOutbox($request)->where('message_outbox.created_at', '>=', now()->subDays(30))
            ->selectRaw('message_outbox.status, count(*) as n')->groupBy('message_outbox.status')->pluck('n', 'status');

        $rows = collect($page->items())->map(function (MessageOutbox $m) use ($linkMode, $messenger) {
            $wa = $m->channel->value === 'whatsapp' && $linkMode && $m->status->value === 'queued' && $m->to_address !== '-';

            return [
                'id' => $m->id,
                'channel' => $m->channel->value,
                'status' => $m->status->value,
                'to' => $m->to_address === '-' ? null : $m->to_address,
                'name' => $m->getAttribute('recipient_name'),
                'subject' => $m->subject,
                'body' => $m->body,
                'template_key' => $m->template_key,
                'scheduled_at' => $m->scheduled_at?->toIso8601String(),
                'sent_at' => $m->sent_at?->toIso8601String(),
                'delivered_at' => $m->delivered_at ? now()->parse($m->delivered_at)->toIso8601String() : null,
                'read_at' => $m->read_at ? now()->parse($m->read_at)->toIso8601String() : null,
                'created_at' => $m->created_at?->toIso8601String(),
                'attempts' => $m->attempts,
                'error' => $m->error,
                'automated' => (bool) ($m->payload['automated'] ?? false),
                'wa_link' => $wa ? $messenger->whatsappLink($m->to_address, (string) $m->body) : null,
            ];
        })->all();

        return Inertia::render('Messaging/Index', [
            'messages' => ['data' => $rows, 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]],
            'counts' => ['queued' => (int) ($counts['queued'] ?? 0), 'sent' => (int) ($counts['sent'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0), 'skipped' => (int) ($counts['skipped'] ?? 0)],
            'templates' => collect(TemplateDefaults::KEYS)->map(fn ($k) => ['key' => $k['key'], 'label' => $k['label']])->all(),
            'whatsapp_mode' => $providers->whatsapp()->mode(),
            'can' => ['send' => $user->can('messages.send'), 'settings' => $user->can('messages.settings')],
        ]);
    }

    public function resend(Request $request, MessageOutbox $message): RedirectResponse
    {
        $message = $this->findVisible($request, $message);

        if ($message->status->value !== 'failed') {
            throw RuleViolation::because('message_not_failed', __('Only failed messages can be sent again.'));
        }

        $message->forceFill(['status' => 'queued', 'attempts' => 0, 'error' => null, 'scheduled_at' => now()])->save();

        return back(303)->with('success', __('Message queued again.'));
    }

    public function cancel(Request $request, MessageOutbox $message): RedirectResponse
    {
        $message = $this->findVisible($request, $message);

        if ($message->status->value !== 'queued') {
            throw RuleViolation::because('message_not_queued', __('Only waiting messages can be cancelled.'));
        }

        $message->forceFill(['status' => 'skipped', 'error' => 'skipped: cancelled'])->save();

        return back(303)->with('success', __('Message cancelled.'));
    }

    /** Link mode: staff pressed Send in WhatsApp; record it. */
    public function markSent(Request $request, MessageOutbox $message): RedirectResponse
    {
        $message = $this->findVisible($request, $message);

        if ($message->status->value !== 'queued' || $message->channel->value !== 'whatsapp') {
            throw RuleViolation::because('message_not_queued', __('This message is not waiting for WhatsApp.'));
        }

        $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null, 'provider_message_id' => null])->save();

        return back(303)->with('success', __('Marked as sent.'));
    }

    public function sendNow(Request $request, MessageOutbox $message, Dispatcher $dispatcher): RedirectResponse
    {
        $message = $this->findVisible($request, $message);

        if ($message->status->value !== 'queued') {
            throw RuleViolation::because('message_not_queued', __('Only waiting messages can be sent.'));
        }

        $dispatcher->sendNow($message);
        $message->refresh();

        return $message->status->value === 'sent'
            ? back(303)->with('success', __('Message sent.'))
            : back(303)->with('error', $message->error ?: __('The message could not be sent yet; it stays in the queue.'));
    }
}
