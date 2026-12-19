import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { Chip, ChannelBadge, Bubble, insertAtCursor, renderSample, type Channel } from '@/components/messaging/parts';
import { Badge, Button, Card, Checkbox, Input, SegmentedControl, Select, Textarea, Wizard, useDialog, useToast } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    branches: { id: string; name: string; code: string }[];
    current_branch: string | null;
    programs: { id: string; name: string; name_ur: string | null }[];
    statuses: { code: string; label_en: string; label_ur: string | null }[];
    templates: { key: string; label: { en: string; ur: string }; texts: Record<string, { subject: string | null; body: string | null }> }[];
    placeholders: { key: string; label: { en: string; ur: string }; sample: string }[];
    defaults: { channels: Channel[]; locale: 'en' | 'ur' };
    whatsapp_mode: string;
    ai: boolean;
    max_recipients: number;
}

interface Counts { total: number; sms: number; whatsapp: number; email: number }
type Fee = 'any' | 'overdue' | 'due_soon' | 'any_due';

const uuid = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random()}`.replace(/[^0-9a-f-]/g, '0').padEnd(36, '0').slice(0, 36));

export default function Compose({ branches, current_branch, programs, statuses, templates, placeholders, defaults, whatsapp_mode, ai, max_recipients }: Props) {
    const { t, pick, locale } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const bodyRef = useRef<HTMLTextAreaElement>(null);
    const token = useRef(uuid());
    const [aud, setAud] = useState({ branch_id: current_branch ?? '', program_id: '', statuses: ['active'] as string[], fee: 'any' as Fee, due_days: 7 });
    const [counts, setCounts] = useState<Counts | null>(null);
    const [counting, setCounting] = useState(false);
    const [channels, setChannels] = useState<Channel[]>(defaults.channels as Channel[]);
    const [lang, setLang] = useState<'en' | 'ur'>(defaults.locale);
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const [instruction, setInstruction] = useState('');
    const [aiBusy, setAiBusy] = useState(false);
    const [sending, setSending] = useState(false);

    const audienceKey = JSON.stringify(aud);
    useEffect(() => {
        const ac = new AbortController();
        setCounting(true);
        const id = window.setTimeout(() => {
            api.post<Counts>('/messages/compose/preview', { ...aud, branch_id: aud.branch_id || null, program_id: aud.program_id || null, channels, locale: lang }, ac.signal)
                .then((c) => { setCounts(c); setCounting(false); })
                .catch(() => setCounting(false));
        }, 350);
        return () => { window.clearTimeout(id); ac.abort(); };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [audienceKey]);

    const samples = useMemo(() => Object.fromEntries(placeholders.map((p) => [p.key, p.sample])), [placeholders]);
    const preview = renderSample(body, { ...samples, message: body });
    const insert = (key: string) => {
        const r = insertAtCursor(bodyRef.current, body, `{${key}}`);
        setBody(r.value);
        window.requestAnimationFrame(() => { bodyRef.current?.focus(); bodyRef.current?.setSelectionRange(r.caret, r.caret); });
    };
    const startFrom = (key: string) => {
        const txt = templates.find((x) => x.key === key)?.texts[lang];
        if (txt?.body) setBody(txt.body);
        if (txt?.subject) setSubject(txt.subject);
    };
    const toggleChannel = (c: Channel, on: boolean) => setChannels((cur) => (on ? [...new Set([...cur, c])] : cur.filter((x) => x !== c)));
    const toggleStatus = (code: string, on: boolean) => setAud((a) => ({ ...a, statuses: on ? [...new Set([...a.statuses, code])] : a.statuses.filter((x) => x !== code) }));

    const runAi = async (kind: 'draft' | 'translate', to?: 'en' | 'ur') => {
        setAiBusy(true);
        try {
            const r = kind === 'draft'
                ? await api.post<{ text: string }>('/messages/ai/draft', { kind: 'announcement', instruction, locale: lang })
                : await api.post<{ text: string }>('/messages/ai/translate', { text: body, to });
            setBody(r.text);
            if (to) setLang(to);
            toast.success(t('messaging.ai.applied'));
        } catch (e) {
            await dialog.error(e);
        } finally {
            setAiBusy(false);
        }
    };

    const send = () => {
        setSending(true);
        router.post('/messages/compose', { ...aud, branch_id: aud.branch_id || null, program_id: aud.program_id || null, channels, locale: lang, subject: subject || null, body, token: token.current },
            { onFinish: () => setSending(false) });
    };

    const reach = (c: Channel) => (counts ? counts[c] : 0);
    const total = counts?.total ?? 0;
    const bubbleTone = channels.includes('whatsapp') ? 'wa' : channels.includes('email') ? 'email' : 'sms';
    const rtl = lang === 'ur';

    const steps = [
        {
            key: 'audience', title: t('messaging.compose.step.audience'),
            validate: async () => { if (total === 0 && !counting) { await dialog.alert({ title: t('messaging.compose.needAudience') }); return false; } return true; },
            render: () => (
                <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
                    <Card className="flex flex-col gap-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {branches.length > 1 ? (
                                <Select label={t('messaging.compose.branch')} value={aud.branch_id} onChange={(e) => setAud({ ...aud, branch_id: e.target.value })}
                                    options={[{ value: '', label: t('messaging.compose.allBranches') }, ...branches.map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))]} />
                            ) : null}
                            <Select label={t('messaging.compose.program')} value={aud.program_id} onChange={(e) => setAud({ ...aud, program_id: e.target.value })}
                                options={[{ value: '', label: t('messaging.compose.anyProgram') }, ...programs.map((p) => ({ value: p.id, label: locale === 'ur' && p.name_ur ? p.name_ur : p.name }))]} />
                            <Select label={t('messaging.compose.fee')} value={aud.fee} onChange={(e) => setAud({ ...aud, fee: e.target.value as Fee })}
                                options={(['any', 'overdue', 'due_soon', 'any_due'] as const).map((f) => ({ value: f, label: t(`messaging.compose.fee.${f}` as MessageKey) }))} />
                            {aud.fee === 'due_soon' ? <Input label={t('messaging.compose.dueDays')} type="number" min={1} max={60} value={aud.due_days} onChange={(e) => setAud({ ...aud, due_days: Math.max(1, Math.min(60, Number(e.target.value) || 7)) })} /> : null}
                        </div>
                        <fieldset>
                            <legend className="mb-1.5 text-[13px] font-medium text-ink-2">{t('messaging.compose.statuses')}</legend>
                            <div className="flex flex-wrap gap-x-5 gap-y-1">
                                {statuses.map((s) => (
                                    <Checkbox key={s.code} label={locale === 'ur' && s.label_ur ? s.label_ur : s.label_en} checked={aud.statuses.includes(s.code)} onChange={(e) => toggleStatus(s.code, e.target.checked)} />
                                ))}
                            </div>
                        </fieldset>
                    </Card>
                    <Card className="h-fit">
                        <p className="text-[13px] text-ink-3">{counting ? t('messaging.compose.counting') : ''}</p>
                        <p className="text-[34px] leading-tight font-bold tabular-nums">{counts?.total ?? '…'}</p>
                        <p className="mb-3 text-[13px] text-ink-2">{t('messaging.compose.count', { n: counts?.total ?? 0 })}</p>
                        <p className="mb-1.5 text-[12px] font-medium text-ink-3">{t('messaging.compose.reach')}</p>
                        <div className="flex flex-col gap-1.5">
                            {(['whatsapp', 'email', 'sms'] as const).map((c) => (
                                <div key={c} className="flex items-center justify-between">
                                    <ChannelBadge channel={c} />
                                    <span className="font-semibold tabular-nums">{counts ? counts[c] : '…'}</span>
                                </div>
                            ))}
                        </div>
                    </Card>
                </div>
            ),
        },
        {
            key: 'message', title: t('messaging.compose.step.message'),
            validate: async () => {
                if (channels.length === 0) { await dialog.alert({ title: t('messaging.compose.needChannel') }); return false; }
                if (body.trim().length < 3) { await dialog.alert({ title: t('messaging.compose.needBody') }); return false; }
                return true;
            },
            render: () => (
                <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
                    <Card className="flex flex-col gap-4">
                        <div className="flex flex-wrap items-end gap-4">
                            <fieldset>
                                <legend className="mb-1.5 text-[13px] font-medium text-ink-2">{t('messaging.compose.channels')}</legend>
                                <div className="flex flex-wrap gap-x-5">
                                    {(['whatsapp', 'email', 'sms'] as const).map((c) => (
                                        <Checkbox key={c} label={`${t(`messaging.channel.${c}` as MessageKey)} (${reach(c)})`} checked={channels.includes(c)} onChange={(e) => toggleChannel(c, e.target.checked)} />
                                    ))}
                                </div>
                            </fieldset>
                            <SegmentedControl label={t('messaging.compose.language')} value={lang} onChange={setLang} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                        </div>
                        <Select label={t('messaging.compose.start')} value="" onChange={(e) => e.target.value && startFrom(e.target.value)}
                            options={[{ value: '', label: t('messaging.compose.none') }, ...templates.map((x) => ({ value: x.key, label: pick(x.label) }))]} />
                        {channels.includes('email') ? <Input label={t('messaging.compose.subject')} dir={rtl ? 'rtl' : 'ltr'} value={subject} maxLength={150} onChange={(e) => setSubject(e.target.value)} /> : null}
                        <Textarea ref={bodyRef} label={t('messaging.compose.body')} hint={t('messaging.compose.bodyHint')} rows={6} dir={rtl ? 'rtl' : 'ltr'} className={rtl ? 'font-urdu' : undefined} maxLength={900} value={body} onChange={(e) => setBody(e.target.value)} />
                        <div className="-mt-2 flex flex-wrap items-center gap-1.5">
                            <span className="text-[12px] text-ink-3">{t('messaging.compose.insert')}:</span>
                            {placeholders.filter((p) => p.key !== 'message').map((p) => <Chip key={p.key} onClick={() => insert(p.key)} title={p.sample}>{pick(p.label)}</Chip>)}
                            <span className="ms-auto text-[12px] text-ink-3">{t('messaging.compose.chars', { n: body.length })}</span>
                        </div>
                        {ai ? (
                            <div className="rounded-[14px] border border-line bg-surface-2 p-3.5">
                                <p className="mb-1 flex items-center gap-1.5 text-[13px] font-semibold"><Sparkles className="size-4 text-accent" aria-hidden />{t('messaging.ai.title')}</p>
                                <p className="mb-2 text-[12px] text-ink-3">{t('messaging.ai.hint')}</p>
                                <Input label={t('messaging.ai.instruction')} hideLabel placeholder={t('messaging.ai.instruction')} value={instruction} maxLength={600} onChange={(e) => setInstruction(e.target.value)} />
                                <div className="mt-2 flex flex-wrap gap-2">
                                    <Button size="sm" variant="tinted" loading={aiBusy} disabled={instruction.trim().length < 5} onClick={() => void runAi('draft')}>{t('messaging.ai.draft')}</Button>
                                    <Button size="sm" variant="ghost" loading={aiBusy} disabled={body.trim().length < 2} onClick={() => void runAi('translate', lang === 'en' ? 'ur' : 'en')}>{lang === 'en' ? t('messaging.ai.translateUr') : t('messaging.ai.translateEn')}</Button>
                                </div>
                            </div>
                        ) : null}
                    </Card>
                    <PreviewCard title={t('messaging.compose.preview')} text={preview} subject={channels.includes('email') ? renderSample(subject, samples) : null} tone={bubbleTone} />
                </div>
            ),
        },
        {
            key: 'review', title: t('messaging.compose.step.review'),
            render: () => (
                <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
                    <Card className="flex flex-col gap-4">
                        <div>
                            <p className="text-[12px] text-ink-3">{t('messaging.compose.reviewAudience')}</p>
                            <p className="text-[28px] leading-tight font-bold tabular-nums">{total}</p>
                            {total > max_recipients ? <p className="text-[13px] text-danger">{t('messaging.compose.tooMany', { max: max_recipients })}</p> : null}
                        </div>
                        <div>
                            <p className="mb-1.5 text-[12px] text-ink-3">{t('messaging.compose.reviewChannels')}</p>
                            <div className="flex flex-col gap-1.5">
                                {channels.map((c) => (
                                    <div key={c} className="flex items-center justify-between rounded-[12px] bg-surface-2 px-3 py-2">
                                        <ChannelBadge channel={c} />
                                        <span className="text-[13px] tabular-nums">{reach(c)} / {total}{reach(c) === 0 ? <Badge tone="warning" className="ms-2">{t('messaging.compose.noReach')}</Badge> : null}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                        <p className="text-[13px] text-ink-2">{t('messaging.compose.reviewNote')}</p>
                        {whatsapp_mode === 'link' && channels.includes('whatsapp') ? <Badge tone="info">{t('messaging.settings.mode.link')}</Badge> : null}
                    </Card>
                    <PreviewCard title={t('messaging.compose.previewFor', { name: samples.student_name ?? '' })} text={preview} subject={channels.includes('email') ? renderSample(subject, samples) : null} tone={bubbleTone} />
                </div>
            ),
        },
    ];

    return (
        <AppLayout title={t('messaging.compose.title')} subtitle={t('messaging.compose.subtitle')} backHref="/messages" wide>
            <Wizard steps={steps} busy={sending} finishLabel={t('messaging.compose.send', { n: total })} onFinish={send} onCancel={() => router.visit('/messages')} />
        </AppLayout>
    );
}

function PreviewCard({ title, text, subject, tone }: { title: string; text: string; subject: string | null; tone: 'wa' | 'sms' | 'email' }) {
    return (
        <Card className="h-fit lg:sticky lg:top-20">
            <p className="mb-2 text-[13px] font-medium text-ink-2">{title}</p>
            <div className="rounded-[16px] bg-surface-2 p-3"><Bubble text={text} subject={subject} tone={tone} /></div>
        </Card>
    );
}
