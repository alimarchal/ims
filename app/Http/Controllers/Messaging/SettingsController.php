<?php

namespace App\Http\Controllers\Messaging;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\SettingsRequest;
use App\Models\Platform\Setting;
use App\Models\Student\ContactPoint;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\Ai\AiAssistant;
use App\Services\Messaging\Dispatcher;
use App\Services\Messaging\MessagingSettings;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ProviderRegistry;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(ProviderRegistry $providers, AiAssistant $ai): Response
    {
        $c = app(CurrentTenant::class)->companyId();
        $weekly = (array) MessagingSettings::get('weekly_summary', [], $c);

        return Inertia::render('Messaging/Settings', [
            'providers' => $providers->status(),
            'values' => [
                'default_channels' => MessagingSettings::defaultChannels($c),
                'default_locale' => MessagingSettings::defaultLocale($c),
                'quiet_hours' => MessagingSettings::quietHours($c),
                'daily_cap' => MessagingSettings::dailyCap($c),
                'weekly_summary' => ['enabled' => (bool) ($weekly['enabled'] ?? false), 'recipients' => (array) ($weekly['recipients'] ?? []), 'weekday' => (int) ($weekly['weekday'] ?? 1), 'hour' => (int) ($weekly['hour'] ?? 8)],
                'ai_enabled' => (bool) MessagingSettings::get('ai_enabled', false, $c),
                'ai_daily_calls' => (int) MessagingSettings::get('ai_daily_calls', config('messaging.ai.daily_calls'), $c),
                'wa_templates' => (array) MessagingSettings::get('wa_templates', [], $c),
            ],
            'template_keys' => collect(TemplateDefaults::KEYS)->map(fn ($k) => ['key' => $k['key'], 'label' => $k['label']])->all(),
            'ai_usage' => $ai->keyPresent() ? $ai->usage($c) : null,
            'webhook_url' => url('/api/v1/webhooks/whatsapp'),
        ]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $d = $request->validated();
        $quiet = (array) ($d['quiet_hours'] ?? []);

        DB::transaction(function () use ($d, $quiet) {
            Setting::put('messaging.default_channels', array_values(array_unique($d['default_channels'])), 'messaging');
            Setting::put('messaging.default_locale', $d['default_locale'], 'messaging');
            Setting::put('messaging.quiet_hours', ['start' => $quiet['start'] ?? '', 'end' => $quiet['end'] ?? ''], 'messaging');
            Setting::put('messaging.daily_cap', (int) $d['daily_cap'], 'messaging');
            Setting::put('messaging.weekly_summary', ['enabled' => (bool) $d['weekly_summary']['enabled'], 'recipients' => array_values(array_unique($d['weekly_summary']['recipients'] ?? [])),
                'weekday' => (int) $d['weekly_summary']['weekday'], 'hour' => (int) $d['weekly_summary']['hour']], 'messaging');
            Setting::put('messaging.ai_enabled', (bool) $d['ai_enabled'], 'messaging');
            Setting::put('messaging.ai_daily_calls', (int) ($d['ai_daily_calls'] ?? config('messaging.ai.daily_calls')), 'messaging');
            Setting::put('messaging.wa_templates', array_filter((array) ($d['wa_templates'] ?? []), fn ($v) => $v !== null && $v !== ''), 'messaging');
        });

        app(AuditLogger::class)->log('messaging.settings_updated', null, ['ai_enabled' => (bool) $d['ai_enabled'], 'weekly_summary' => (bool) $d['weekly_summary']['enabled']]);

        return back(303)->with('success', __('Messaging settings saved.'));
    }

    /** Send one test message through the real driver of the channel. JSON {status, mode, error, wa_link}. */
    public function test(Request $request, Messenger $messenger, Dispatcher $dispatcher, ProviderRegistry $providers): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['sms', 'whatsapp', 'email'])],
            'address' => ['required', 'string', 'max:150'],
        ]);

        $channel = $data['channel'];
        $address = $channel === 'email' ? mb_strtolower(trim($data['address'])) : ContactPoint::normalizePhone($data['address']);

        if ($channel === 'email' ? ! filter_var($address, FILTER_VALIDATE_EMAIL) : ! preg_match('/^\+\d{10,15}$/', $address)) {
            throw RuleViolation::because('bad_address', __('That address does not look right.'));
        }

        $company = app(CurrentTenant::class)->companyId();
        $text = __('This is a test message from :institute.', ['institute' => (string) ($request->attributes->get('company_name') ?? config('app.name'))]);
        $row = $messenger->queueRaw($company, app(CurrentTenant::class)->branchId(), $channel, $address, $channel === 'email' ? __('Test message') : null, $text,
            ['locale' => 'en', 'automated' => false, 'vars' => []], null, (string) $request->user()->id, 'test');
        $mode = $providers->driver($channel)->mode();

        if ($channel === 'whatsapp' && $providers->whatsapp()->mode() === 'link') {
            return response()->json(['status' => 'manual', 'mode' => 'link', 'error' => null, 'wa_link' => $messenger->whatsappLink($address, $text)]);
        }

        $status = $dispatcher->sendNow($row);
        $row->refresh();

        return response()->json(['status' => $row->status->value, 'mode' => $mode, 'error' => $row->error, 'wa_link' => null]);
    }
}
