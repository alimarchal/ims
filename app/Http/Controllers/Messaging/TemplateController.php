<?php

namespace App\Http\Controllers\Messaging;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\TemplateRequest;
use App\Models\Messaging\MessageTemplate;
use App\Services\Messaging\RuleDefaults;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function index(): Response
    {
        RuleDefaults::ensure(app(CurrentTenant::class)->companyId());
        $defaults = collect(TemplateDefaults::all())->mapWithKeys(fn ($d) => [$d['key'].'|'.$d['channel'].'|'.$d['locale'] => $d['body']]);
        $all = MessageTemplate::query()->get(['id', 'key', 'channel', 'locale', 'body', 'is_active']);

        return Inertia::render('Messaging/Templates/Index', [
            'templates' => collect(TemplateDefaults::KEYS)->map(fn ($k) => [
                'key' => $k['key'], 'label' => $k['label'], 'event' => $k['event'],
                'edited' => $all->where('key', $k['key'])->contains(fn ($t) => ($defaults[$t->key.'|'.$t->channel->value.'|'.$t->locale] ?? null) !== $t->body),
                'inactive' => $all->where('key', $k['key'])->where('is_active', false)->count(),
                'sample' => optional($all->where('key', $k['key'])->where('channel.value', 'whatsapp')->firstWhere('locale', 'en'))->body,
            ])->all(),
        ]);
    }

    public function edit(string $key): Response
    {
        $meta = collect(TemplateDefaults::KEYS)->firstWhere('key', $key) ?? abort(404);
        RuleDefaults::ensure(app(CurrentTenant::class)->companyId());
        $defaults = collect(TemplateDefaults::all())->where('key', $key)->mapWithKeys(fn ($d) => [$d['channel'].'|'.$d['locale'] => ['subject' => $d['subject'], 'body' => $d['body']]]);

        return Inertia::render('Messaging/Templates/Edit', [
            'key' => $key,
            'label' => $meta['label'],
            'templates' => MessageTemplate::query()->where('key', $key)->orderBy('locale')->orderBy('channel')->get()->map(fn (MessageTemplate $t) => [
                'id' => $t->id, 'channel' => $t->channel->value, 'locale' => $t->locale, 'subject' => $t->subject, 'body' => $t->body, 'is_active' => $t->is_active,
                'default' => $defaults[$t->channel->value.'|'.$t->locale] ?? null,
            ])->values()->all(),
            'placeholders' => collect(TemplateDefaults::PLACEHOLDERS)->map(fn ($p, $k) => ['key' => $k, 'label' => ['en' => $p['en'], 'ur' => $p['ur']], 'sample' => $p['sample']])->values()->all(),
        ]);
    }

    public function update(TemplateRequest $request, MessageTemplate $template): RedirectResponse
    {
        $data = $request->validated();
        $template->forceFill([
            'subject' => $template->channel->value === 'email' ? ($data['subject'] ?: null) : null,
            'body' => $data['body'], 'is_active' => $data['is_active'],
        ])->save();

        return back(303)->with('success', __('Template saved.'));
    }

    public function reset(MessageTemplate $template): RedirectResponse
    {
        $d = collect(TemplateDefaults::all())->first(fn ($r) => $r['key'] === $template->key && $r['channel'] === $template->channel->value && $r['locale'] === $template->locale)
            ?? throw RuleViolation::because('no_default', __('This template has no built-in default.'));
        $template->forceFill(['subject' => $d['subject'], 'body' => $d['body']])->save();

        return back(303)->with('success', __('Template restored to the default text.'));
    }
}
