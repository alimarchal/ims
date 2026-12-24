import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Mail, MessageCircle, MessageSquare, Send, Sparkles, X, type LucideIcon } from 'lucide-react';
import { TimeInput } from '@/components/form';
import { Badge, Button, Card, Checkbox, Input, Modal, Select, Switch, Textarea, useDialog, useToast } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Provider { mode: string; real: boolean; wanted?: string; from?: string; model?: string; keys?: Record<string, boolean> }
interface Props {
    providers: { email: Provider; whatsapp: Provider; sms: Provider; ai: Provider };
    values: {
        default_channels: string[];
        default_locale: 'en' | 'ur';
        quiet_hours: { start: string; end: string };
        daily_cap: number;
        weekly_summary: { enabled: boolean; recipients: string[]; weekday: number; hour: number };
        ai_enabled: boolean;
        ai_daily_calls: number;
        wa_templates: Record<string, string>;
    };
    template_keys: { key: string; label: { en: string; ur: string } }[];
    ai_usage: { calls: number; limit: number } | null;
    webhook_url: string;
}

interface TestResult { status: string; mode: string; error: string | null; wa_link: string | null }

export default function MessagingSettings({ providers, values, template_keys, ai_usage, webhook_url }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const [v, setV] = useState({ ...values, weekly_summary: { ...values.weekly_summary, recipients: values.weekly_summary.recipients.join(', ') as unknown as string[] } });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [test, setTest] = useState<{ channel: 'email' | 'whatsapp' | 'sms'; address: string; busy: boolean; result: TestResult | null } | null>(null);

    const set = <K extends keyof typeof v>(k: K, val: (typeof v)[K]) => setV((cur) => ({ ...cur, [k]: val }));
    const toggleChannel = (c: string, on: boolean) => set('default_channels', on ? [...new Set([...v.default_channels, c])] : v.default_channels.filter((x) => x !== c));

    const save = () => {
        setSaving(true);
        router.put('/messages/settings', { ...v, weekly_summary: { ...v.weekly_summary, recipients: String(v.weekly_summary.recipients) } } as never, {
            preserveScroll: true, onError: (e) => setErrors(e), onSuccess: () => setErrors({}), onFinish: () => setSaving(false),
        });
    };

    const runTest = async () => {
        if (!test) return;
        setTest({ ...test, busy: true, result: null });
        try {
            const result = await api.post<TestResult>('/messages/settings/test', { channel: test.channel, address: test.address });
            setTest({ ...test, busy: false, result });
        } catch (e) {
            setTest({ ...test, busy: false });
            await dialog.error(e);
        }
    };

    const copy = async () => {
        try { await navigator.clipboard.writeText(webhook_url); toast.success(t('messaging.settings.copied')); } catch { /* clipboard blocked: the address is selectable */ }
    };

    const modeLabel = (kind: 'email' | 'whatsapp' | 'sms' | 'ai', p: Provider): string => {
        if (kind === 'email') return p.real ? t('messaging.settings.mode.mailer', { name: p.mode }) : t('messaging.settings.mode.logmail');
        if (kind === 'ai') return p.real ? t('messaging.settings.mode.deepseek') : t('messaging.settings.mode.off');
        return t(`messaging.settings.mode.${p.mode}` as MessageKey);
    };

    const rows: { kind: 'email' | 'whatsapp' | 'sms' | 'ai'; icon: LucideIcon; label: string; p: Provider }[] = [
        { kind: 'whatsapp', icon: MessageCircle, label: t('messaging.channel.whatsapp'), p: providers.whatsapp },
        { kind: 'email', icon: Mail, label: t('messaging.channel.email'), p: providers.email },
        { kind: 'sms', icon: MessageSquare, label: t('messaging.channel.sms'), p: providers.sms },
        { kind: 'ai', icon: Sparkles, label: t('messaging.settings.ai'), p: providers.ai },
    ];
    const cloud = providers.whatsapp.mode === 'cloud';

    return (
        <AppLayout title={t('messaging.settings.title')} subtitle={t('messaging.settings.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}
            actions={<Button variant="primary" loading={saving} onClick={save}>{t('messaging.settings.save')}</Button>}>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
            <div className="flex min-w-0 flex-col gap-5">
            <Card>
                <h2 className="mb-3 text-[17px] font-semibold">{t('messaging.settings.providers')}</h2>
                <ul className="divide-y divide-line">
                    {rows.map(({ kind, icon: Icon, label, p }) => (
                        <li key={kind} className="py-3">
                            <div className="flex flex-wrap items-center gap-3">
                                <span className="grid size-9 place-items-center rounded-full bg-accent-soft text-accent"><Icon className="size-4" aria-hidden /></span>
                                <div className="min-w-0 flex-1 basis-48">
                                    <p className="font-medium">{label}</p>
                                    <p className="text-[13px] text-ink-3">{modeLabel(kind, p)}</p>
                                </div>
                                <Badge tone={p.real || (kind === 'whatsapp' && p.mode === 'link') ? 'success' : 'neutral'}>{p.real ? t('messaging.settings.real') : kind === 'whatsapp' && p.mode === 'link' ? t('messaging.settings.ready') : t('messaging.settings.offline')}</Badge>
                                {kind !== 'ai' ? <Button size="sm" variant="tinted" icon={<Send className="size-4" />} onClick={() => setTest({ channel: kind, address: '', busy: false, result: null })}>{t('messaging.settings.test')}</Button> : null}
                            </div>
                            {p.keys && Object.keys(p.keys).length ? (
                                <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1 ps-12" aria-label={t('messaging.settings.keys')}>
                                    {Object.entries(p.keys).map(([k, ok]) => (
                                        <li key={k} className="flex items-center gap-1 text-[12px] text-ink-3">
                                            {ok ? <Check className="size-3.5 text-success" aria-hidden /> : <X className="size-3.5 text-danger" aria-hidden />}
                                            <span className="ltr-iso" dir="ltr">{k}</span>
                                            <span className="sr-only">{ok ? t('messaging.settings.keyPresent') : t('messaging.settings.keyMissing')}</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </li>
                    ))}
                </ul>
                <p className="mt-3 text-[12px] text-ink-3">{t('messaging.settings.secretNote')}</p>
                {providers.whatsapp.wanted === 'cloud' || cloud ? (
                    <div className="mt-4 rounded-[14px] bg-surface-2 p-3.5">
                        <p className="text-[13px] font-medium">{t('messaging.settings.webhook')}</p>
                        <div className="mt-1.5 flex items-center gap-2">
                            <code className="ltr-iso min-w-0 flex-1 truncate rounded-[8px] bg-surface px-2.5 py-1.5 text-[12px]" dir="ltr">{webhook_url}</code>
                            <Button size="sm" variant="secondary" icon={<Copy className="size-4" />} onClick={() => void copy()}>{t('messaging.settings.copy')}</Button>
                        </div>
                        <p className="mt-1.5 text-[12px] text-ink-3">{t('messaging.settings.webhookHint')}</p>
                    </div>
                ) : null}
            </Card>

            <Card className="flex flex-col gap-4">
                <div>
                    <h2 className="text-[17px] font-semibold">{t('messaging.settings.weekly')}</h2>
                    <p className="text-[13px] text-ink-3">{t('messaging.settings.weeklyHint')}</p>
                </div>
                <Switch label={t('messaging.settings.weeklyOn')} checked={v.weekly_summary.enabled} onChange={(x) => set('weekly_summary', { ...v.weekly_summary, enabled: x })} />
                {v.weekly_summary.enabled ? (
                    <>
                        <Textarea label={t('messaging.settings.recipients')} rows={2} dir="ltr" value={String(v.weekly_summary.recipients)} error={errors['weekly_summary.recipients'] ?? errors['weekly_summary.recipients.0']}
                            onChange={(e) => set('weekly_summary', { ...v.weekly_summary, recipients: e.target.value as unknown as string[] })} />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Select label={t('messaging.settings.weekday')} value={String(v.weekly_summary.weekday)} onChange={(e) => set('weekly_summary', { ...v.weekly_summary, weekday: Number(e.target.value) })}
                                options={[0, 1, 2, 3, 4, 5, 6].map((d) => ({ value: String(d), label: t(`messaging.settings.day.${d}` as MessageKey) }))} />
                            <Select label={t('messaging.settings.hour')} value={String(v.weekly_summary.hour)} onChange={(e) => set('weekly_summary', { ...v.weekly_summary, hour: Number(e.target.value) })}
                                options={Array.from({ length: 24 }, (_, h) => ({ value: String(h), label: `${String(h).padStart(2, '0')}:00` }))} />
                        </div>
                    </>
                ) : null}
            </Card>

            {cloud ? (
                <Card className="flex flex-col gap-3">
                    <div>
                        <h2 className="text-[17px] font-semibold">{t('messaging.settings.waNames')}</h2>
                        <p className="text-[13px] text-ink-3">{t('messaging.settings.waNamesHint')}</p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {template_keys.map((k) => (
                            <Input key={k.key} label={pick(k.label)} dir="ltr" placeholder={`ims_${k.key}`} value={v.wa_templates[k.key] ?? ''} error={errors[`wa_templates.${k.key}`]}
                                onChange={(e) => set('wa_templates', { ...v.wa_templates, [k.key]: e.target.value.toLowerCase() })} />
                        ))}
                    </div>
                </Card>
            ) : null}
            </div>
            <div className="flex min-w-0 flex-col gap-5">
            <Card className="flex flex-col gap-5">
                <h2 className="text-[17px] font-semibold">{t('messaging.settings.policy')}</h2>
                <fieldset>
                    <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('messaging.settings.defaultChannels')}</legend>
                    <div className="flex flex-wrap gap-x-5">
                        {(['whatsapp', 'email', 'sms'] as const).map((c) => <Checkbox key={c} label={t(`messaging.channel.${c}` as MessageKey)} checked={v.default_channels.includes(c)} onChange={(e) => toggleChannel(c, e.target.checked)} />)}
                    </div>
                    {errors.default_channels ? <p className="mt-1 text-[12px] text-danger" role="alert">{errors.default_channels}</p> : null}
                </fieldset>
                <Select label={t('messaging.settings.defaultLocale')} value={v.default_locale} onChange={(e) => set('default_locale', e.target.value as 'en' | 'ur')} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                <div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TimeInput label={t('messaging.settings.quietStart')} value={v.quiet_hours.start} error={errors['quiet_hours.start']} onChange={(x: string) => set('quiet_hours', { ...v.quiet_hours, start: x })} />
                        <TimeInput label={t('messaging.settings.quietEnd')} value={v.quiet_hours.end} error={errors['quiet_hours.end']} onChange={(x: string) => set('quiet_hours', { ...v.quiet_hours, end: x })} />
                    </div>
                    <p className="mt-1.5 text-[12px] text-ink-3">{t('messaging.settings.quietHint')}</p>
                </div>
                <Input label={t('messaging.settings.dailyCap')} hint={t('messaging.settings.dailyCapHint')} type="number" min={0} max={100000} value={v.daily_cap} error={errors.daily_cap} onChange={(e) => set('daily_cap', Math.max(0, Number(e.target.value) || 0))} />
            </Card>

            <Card className="flex flex-col gap-4">
                <h2 className="text-[17px] font-semibold">{t('messaging.settings.ai')}</h2>
                {providers.ai.real ? (
                    <>
                        <Switch label={t('messaging.settings.aiConsent')} description={t('messaging.settings.aiConsentHint')} checked={v.ai_enabled} onChange={(x) => set('ai_enabled', x)} />
                        <Input label={t('messaging.settings.aiLimit')} type="number" min={1} max={1000} value={v.ai_daily_calls} error={errors.ai_daily_calls} onChange={(e) => set('ai_daily_calls', Math.max(1, Number(e.target.value) || 1))} />
                        {ai_usage ? <p className="text-[12px] text-ink-3">{t('messaging.settings.aiUsage', { n: ai_usage.calls, max: ai_usage.limit })}</p> : null}
                    </>
                ) : (
                    <p className="text-[13px] text-ink-3">{t('messaging.settings.aiNoKey')}</p>
                )}
            </Card>

            </div>
            </div>

            <Modal open={test !== null} onClose={() => setTest(null)} title={t('messaging.settings.testTitle')} size="sm"
                footer={<div className="flex justify-end gap-2"><Button variant="ghost" onClick={() => setTest(null)}>{t('common.close')}</Button><Button variant="primary" loading={test?.busy} disabled={!test?.address.trim()} onClick={() => void runTest()}>{t('messaging.settings.testSend')}</Button></div>}>
                {test ? (
                    <div className="flex flex-col gap-3">
                        <Input label={t('messaging.settings.testTo')} dir="ltr" autoFocus value={test.address} onChange={(e) => setTest({ ...test, address: e.target.value, result: null })} placeholder={test.channel === 'email' ? 'name@example.com' : '0300-1234567'} />
                        {test.result ? (
                            <div className={test.result.status === 'failed' ? 'rounded-[12px] bg-danger-soft p-3 text-[13px] text-danger' : 'rounded-[12px] bg-success-soft p-3 text-[13px]'} role="status">
                                {test.result.status === 'sent' ? t('messaging.settings.testOk') : test.result.status === 'manual' ? t('messaging.settings.testManual') : test.result.status === 'queued' ? t('messaging.settings.testQueued') : `${t('messaging.settings.testFailed')}: ${test.result.error ?? ''}`}
                                {test.result.wa_link ? <Button className="mt-2" size="sm" variant="primary" icon={<ExternalLink className="size-4" />} onClick={() => window.open(test.result?.wa_link ?? '', '_blank', 'noopener,noreferrer')}>{t('messaging.action.openWhatsapp')}</Button> : null}
                            </div>
                        ) : null}
                    </div>
                ) : null}
            </Modal>
        </AppLayout>
    );
}
