import { useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { Bubble, Chip, insertAtCursor, renderSample } from '@/components/messaging/parts';
import { Button, Card, Input, SegmentedControl, Switch, Tabs, Textarea, useDialog } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Tpl {
    id: string;
    channel: 'sms' | 'whatsapp' | 'email';
    locale: 'en' | 'ur';
    subject: string | null;
    body: string;
    is_active: boolean;
    default: { subject: string | null; body: string } | null;
}

interface Props {
    label: { en: string; ur: string };
    templates: Tpl[];
    placeholders: { key: string; label: { en: string; ur: string }; sample: string }[];
}

type Draft = { subject: string; body: string; is_active: boolean };

export default function TemplateEdit(props: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const { templates, placeholders, label } = props;
    const [lang, setLang] = useState<'en' | 'ur'>('en');
    const [channel, setChannel] = useState<'sms' | 'whatsapp' | 'email'>('whatsapp');
    const [drafts, setDrafts] = useState<Record<string, Draft>>({});
    const [saving, setSaving] = useState(false);
    const ref = useRef<HTMLTextAreaElement>(null);

    const current = templates.find((x) => x.locale === lang && x.channel === channel);
    const draft: Draft | null = current ? (drafts[current.id] ?? { subject: current.subject ?? '', body: current.body, is_active: current.is_active }) : null;
    const dirty = current && draft ? draft.body !== current.body || draft.subject !== (current.subject ?? '') || draft.is_active !== current.is_active : false;
    const samples = useMemo(() => Object.fromEntries(placeholders.map((p) => [p.key, p.sample])), [placeholders]);
    const rtl = lang === 'ur';

    const patch = (v: Partial<Draft>) => current && draft && setDrafts((d) => ({ ...d, [current.id]: { ...draft, ...v } }));
    const insert = (key: string) => {
        if (!draft) return;
        const r = insertAtCursor(ref.current, draft.body, `{${key}}`);
        patch({ body: r.value });
        window.requestAnimationFrame(() => { ref.current?.focus(); ref.current?.setSelectionRange(r.caret, r.caret); });
    };
    const save = () => {
        if (!current || !draft) return;
        setSaving(true);
        router.put(`/messages/templates/${current.id}`, { subject: channel === 'email' ? draft.subject || null : null, body: draft.body, is_active: draft.is_active }, {
            preserveScroll: true, onSuccess: () => setDrafts((d) => { const n = { ...d }; delete n[current.id]; return n; }), onFinish: () => setSaving(false),
        });
    };
    const reset = async () => {
        if (!current) return;
        const r = await dialog.confirm({ title: t('messaging.templates.resetTitle'), description: t('messaging.templates.resetBody'), danger: true });
        if (r.confirmed) router.post(`/messages/templates/${current.id}/reset`, {}, { preserveScroll: true, onSuccess: () => setDrafts((d) => { const n = { ...d }; delete n[current.id]; return n; }) });
    };

    const text = draft ? renderSample(draft.body, samples) : '';
    const sms = draft?.body ?? '';
    const unicode = /[^\x00-\x7F]/.test(renderSample(sms, samples));
    const perPart = unicode ? 70 : 160;
    const len = renderSample(sms, samples).length;

    return (
        <AppLayout title={pick(label)} subtitle={t('messaging.templates.subtitle')} backHref="/messages/templates" wide
            actions={<Button variant="primary" loading={saving} disabled={!dirty} onClick={save}>{t('messaging.templates.save')}</Button>}>
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <SegmentedControl label={t('messaging.templates.language')} value={lang} onChange={setLang} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                <Tabs label={t('messaging.templates.channel')} variant="pill" value={channel} onChange={setChannel}
                    tabs={(['whatsapp', 'email', 'sms'] as const).map((c) => ({ key: c, label: t(`messaging.channel.${c}` as MessageKey) }))} />
                {dirty ? <span className="text-[12px] text-warning">{t('messaging.templates.unsaved')}</span> : null}
            </div>

            {current && draft ? (
                <div className="grid gap-4 lg:grid-cols-[1fr_24rem]">
                    <Card className="flex flex-col gap-4">
                        {channel === 'email' ? <Input label={t('messaging.templates.subject')} dir={rtl ? 'rtl' : 'ltr'} maxLength={200} value={draft.subject} onChange={(e) => patch({ subject: e.target.value })} /> : null}
                        <Textarea ref={ref} label={t('messaging.templates.body')} rows={8} dir={rtl ? 'rtl' : 'ltr'} className={rtl ? 'font-urdu' : undefined} maxLength={1000} value={draft.body} onChange={(e) => patch({ body: e.target.value })} />
                        <div>
                            <p className="mb-1.5 text-[12px] text-ink-3">{t('messaging.templates.placeholders')}</p>
                            <div className="flex flex-wrap gap-1.5">
                                {placeholders.map((p) => <Chip key={p.key} onClick={() => insert(p.key)} title={p.sample}>{pick(p.label)}</Chip>)}
                            </div>
                        </div>
                        <Switch label={t('messaging.templates.active')} checked={draft.is_active} onChange={(v) => patch({ is_active: v })} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            {channel === 'sms' ? <span className="text-[12px] text-ink-3">{t('messaging.templates.smsParts', { n: len, p: Math.max(1, Math.ceil(len / perPart)) })}</span> : <span />}
                            <Button variant="ghost" size="sm" icon={<RotateCcw className="size-4" />} onClick={() => void reset()} disabled={!current.default}>{t('messaging.templates.reset')}</Button>
                        </div>
                    </Card>
                    <Card className="h-fit lg:sticky lg:top-20">
                        <p className="text-[13px] font-medium text-ink-2">{t('messaging.templates.preview')}</p>
                        <p className="mb-2 text-[12px] text-ink-3">{t('messaging.templates.previewNote')}</p>
                        <div className="rounded-[16px] bg-surface-2 p-3">
                            <Bubble text={text} subject={channel === 'email' ? renderSample(draft.subject, samples) : null} tone={channel === 'whatsapp' ? 'wa' : channel === 'email' ? 'email' : 'sms'} />
                        </div>
                    </Card>
                </div>
            ) : null}
        </AppLayout>
    );
}
