import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Clock, Info, Users } from 'lucide-react';
import { Badge, Card, CardHeader, Checkbox, Input, SegmentedControl, Select, Textarea, Wizard, useDialog, type WizardStep } from '@/components/ui';
import { DateInput, MultiSelect, TimeInput } from '@/components/form';
import { ChannelPicker, type Channel } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { HttpError, http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    programs: { id: string; name: string; name_ur: string | null }[];
    branches: { id: string; name: string }[];
    statuses: { code: string; label_en: string; label_ur: string | null }[];
    lead_statuses: string[];
    tags: string[];
    sources: string[];
    templates: { key: string; label: { en: string; ur: string }; texts: Record<string, string> }[];
    placeholders: string[];
    defaults: { channels: string[]; locale: 'en' | 'ur'; quiet: { start: string; end: string }; cap: number };
    whatsapp_mode: string;
    footer: { en: string; ur: string };
    timezone: string;
    max: number;
}

interface Audience {
    students: { enabled: boolean; branch_id: string; program_id: string; statuses: string[]; fee: string };
    leads: { enabled: boolean; branch_id: string; program_id: string; statuses: string[] };
    contacts: { enabled: boolean; branch_id: string; tags: string[]; source: string };
}

interface Preview { sources: Record<string, { total: number; reachable: number; excluded: number; by_channel: Record<string, number> }>; total: number; reachable: number; excluded: number }

const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

export default function CampaignCreate(p: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const [step, setStep] = useState(0);
    const [busy, setBusy] = useState(false);
    const [aud, setAud] = useState<Audience>({
        students: { enabled: true, branch_id: '', program_id: '', statuses: ['active'], fee: 'any' },
        leads: { enabled: false, branch_id: '', program_id: '', statuses: ['new', 'contacted', 'appointment', 'visited'] },
        contacts: { enabled: false, branch_id: '', tags: [], source: '' },
    });
    const [channels, setChannels] = useState<Channel[]>((p.defaults.channels.length ? p.defaults.channels : ['whatsapp']) as Channel[]);
    const [lang, setLang] = useState<'en' | 'ur'>(p.defaults.locale);
    const [template, setTemplate] = useState('');
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const [name, setName] = useState('');
    const [when, setWhen] = useState<'now' | 'later'>('now');
    const [day, setDay] = useState(today());
    const [time, setTime] = useState('10:00');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [loading, setLoading] = useState(false);
    const seq = useRef(0);

    const payloadAud = useMemo(() => ({
        students: { ...aud.students, branch_id: aud.students.branch_id || null, program_id: aud.students.program_id || null },
        leads: { ...aud.leads, branch_id: aud.leads.branch_id || null, program_id: aud.leads.program_id || null },
        contacts: { ...aud.contacts, branch_id: aud.contacts.branch_id || null, source: aud.contacts.source || null },
    }), [aud]);

    const refresh = async () => {
        const my = ++seq.current;
        setLoading(true);
        try {
            const r = await http<Preview>('POST', '/crm/campaigns/preview', { body: { audience: payloadAud, channels } });
            if (my === seq.current) setPreview(r);
        } catch {
            if (my === seq.current) setPreview(null);
        } finally {
            if (my === seq.current) setLoading(false);
        }
    };

    useEffect(() => {
        if (step >= 2) void refresh();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [step]);

    const pickTemplate = (key: string, l = lang) => {
        setTemplate(key);
        const tpl = p.templates.find((x) => x.key === key);
        if (tpl) setBody(tpl.texts[l] ?? tpl.texts.en ?? Object.values(tpl.texts)[0] ?? '');
    };

    const anySource = aud.students.enabled || aud.leads.enabled || aud.contacts.enabled;
    const footer = p.footer[lang];
    const sample = body.replace(/\{student_name\}/g, lang === 'ur' ? 'عائشہ' : 'Ayesha').replace(/\{institute\}/g, 'Moon Creations').replace(/\{branch\}/g, 'Main');

    const finish = async () => {
        setBusy(true);
        try {
            const res = await http<{ id: string }>('POST', '/crm/campaigns', { body: { name: name.trim(), audience: payloadAud, channels, locale: lang, template_key: template || null, subject: subject || null, body, when, scheduled_at: when === 'later' ? `${day} ${time}` : null } });
            router.visit(`/crm/campaigns/${res.id}`);
        } catch (e) {
            if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) void dialog.alert({ title: t('crm.campaign.fix'), message: Object.values(e.firstErrors).slice(0, 3).join(' '), tone: 'warning' });
            else if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else void dialog.error(e);
        } finally {
            setBusy(false);
        }
    };

    const steps: WizardStep[] = [
        {
            key: 'audience', title: t('crm.campaign.step.audience'),
            render: () => (
                <div className="grid gap-4 xl:grid-cols-3 xl:items-start [&>*]:min-w-0">
                    <SourceCard icon={<Users className="size-4" />} title={t('crm.campaign.src.students')} on={aud.students.enabled} onToggle={(v) => setAud({ ...aud, students: { ...aud.students, enabled: v } })}>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                            <Select label={t('crm.campaign.program')} value={aud.students.program_id} placeholder={t('crm.campaign.any')} onChange={(e) => setAud({ ...aud, students: { ...aud.students, program_id: e.target.value } })} options={p.programs.map((x) => ({ value: x.id, label: pick({ en: x.name, ur: x.name_ur ?? x.name }) }))} />
                            <Select label={t('crm.campaign.fees')} value={aud.students.fee} onChange={(e) => setAud({ ...aud, students: { ...aud.students, fee: e.target.value } })} options={(['any', 'any_due', 'overdue', 'due_soon'] as const).map((v) => ({ value: v, label: t(`crm.campaign.fee.${v}` as MessageKey) }))} />
                            <MultiSelect label={t('crm.campaign.studentStatus')} value={aud.students.statuses} onChange={(v) => setAud({ ...aud, students: { ...aud.students, statuses: v } })} options={p.statuses.map((s) => ({ value: s.code, label: pick({ en: s.label_en, ur: s.label_ur ?? s.label_en }) }))} />
                            {p.branches.length ? <Select label={t('crm.lead.branch')} value={aud.students.branch_id} placeholder={t('crm.campaign.allBranches')} onChange={(e) => setAud({ ...aud, students: { ...aud.students, branch_id: e.target.value } })} options={p.branches.map((b) => ({ value: b.id, label: b.name }))} /> : null}
                        </div>
                    </SourceCard>
                    <SourceCard icon={<Users className="size-4" />} title={t('crm.campaign.src.leads')} on={aud.leads.enabled} onToggle={(v) => setAud({ ...aud, leads: { ...aud.leads, enabled: v } })}>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                            <MultiSelect label={t('crm.col.status')} value={aud.leads.statuses} onChange={(v) => setAud({ ...aud, leads: { ...aud.leads, statuses: v } })} options={p.lead_statuses.map((s) => ({ value: s, label: t(`crm.status.${s}` as MessageKey) }))} />
                            <Select label={t('crm.campaign.program')} value={aud.leads.program_id} placeholder={t('crm.campaign.any')} onChange={(e) => setAud({ ...aud, leads: { ...aud.leads, program_id: e.target.value } })} options={p.programs.map((x) => ({ value: x.id, label: pick({ en: x.name, ur: x.name_ur ?? x.name }) }))} />
                        </div>
                    </SourceCard>
                    <SourceCard icon={<Users className="size-4" />} title={t('crm.campaign.src.contacts')} on={aud.contacts.enabled} onToggle={(v) => setAud({ ...aud, contacts: { ...aud.contacts, enabled: v } })}>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                            <MultiSelect label={t('crm.contact.tags')} value={aud.contacts.tags} onChange={(v) => setAud({ ...aud, contacts: { ...aud.contacts, tags: v } })} options={p.tags.map((x) => ({ value: x, label: x }))} placeholder={t('crm.campaign.allTags')} />
                            <Select label={t('crm.lead.source')} value={aud.contacts.source} placeholder={t('crm.campaign.any')} onChange={(e) => setAud({ ...aud, contacts: { ...aud.contacts, source: e.target.value } })} options={p.sources.map((s) => ({ value: s, label: t(`crm.csource.${s}` as MessageKey) }))} />
                        </div>
                    </SourceCard>
                </div>
            ),
            validate: () => {
                if (!anySource) void dialog.alert({ title: t('crm.campaign.noSource'), message: t('crm.campaign.noSourceBody'), tone: 'warning' });
                return anySource;
            },
        },
        {
            key: 'message', title: t('crm.campaign.step.message'),
            render: () => (
                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem] xl:items-start">
                <Card>
                    <div className="flex flex-col gap-4">
                        <ChannelPicker label={t('crm.campaign.channels')} value={channels} onChange={setChannels} />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Select label={t('crm.campaign.template')} value={template} placeholder={t('crm.campaign.ownText')} onChange={(e) => pickTemplate(e.target.value)} options={p.templates.map((x) => ({ value: x.key, label: pick(x.label) }))} />
                            <div className="flex flex-col gap-1.5">
                                <span className="text-[13px] font-medium text-ink-2">{t('crm.campaign.language')}</span>
                                <SegmentedControl<'en' | 'ur'> label={t('crm.campaign.language')} value={lang} onChange={(l) => { setLang(l); if (template) pickTemplate(template, l); }} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} className="self-start" />
                            </div>
                        </div>
                        {channels.includes('email') ? <Input label={t('crm.campaign.subject')} value={subject} maxLength={200} onChange={(e) => setSubject(e.target.value)} /> : null}
                        <Textarea label={t('crm.campaign.text')} rows={5} required value={body} maxLength={1500} dir={lang === 'ur' ? 'rtl' : 'ltr'} onChange={(e) => { setBody(e.target.value); setTemplate(''); }}
                            hint={t('crm.campaign.placeholders', { list: p.placeholders.map((x) => `{${x}}`).join(' ') })} />
                    </div>
                </Card>
                <Card className="xl:sticky xl:top-24">
                    <p className="mb-2 text-[13px] font-medium text-ink-2">{t('crm.campaign.preview')}</p>
                    <div className="rounded-[14px] bg-surface-2 p-3.5">
                        <p className="text-[14px] whitespace-pre-wrap" dir={lang === 'ur' ? 'rtl' : 'ltr'}>{sample || '...'}</p>
                        <p className="mt-2 text-[12px] text-ink-3" dir={lang === 'ur' ? 'rtl' : 'ltr'}>{footer}</p>
                    </div>
                </Card>
                </div>
            ),
            validate: () => {
                if (channels.length === 0 || body.trim().length < 3) {
                    void dialog.alert({ title: t('crm.campaign.incomplete'), message: channels.length === 0 ? t('crm.campaign.pickChannel') : t('crm.campaign.writeText'), tone: 'warning' });
                    return false;
                }
                return true;
            },
        },
        {
            key: 'review', title: t('crm.campaign.step.review'),
            render: () => (
                <Card>
                    <CardHeader title={t('crm.campaign.reviewTitle')} description={t('crm.campaign.reviewHint')} />
                    {loading && !preview ? <p className="text-ink-3">...</p> : preview ? (
                        <div className="grid gap-4 xl:grid-cols-2 xl:items-start [&>*]:min-w-0">
                            <div className="grid grid-cols-3 gap-3 xl:col-span-2">
                                <Num label={t('crm.campaign.matching')} value={preview.total} />
                                <Num label={t('crm.campaign.willGet')} value={preview.reachable} tone="text-success" />
                                <Num label={t('crm.campaign.excluded')} value={preview.excluded} tone={preview.excluded ? 'text-warning' : undefined} />
                            </div>
                            <ul className="divide-y divide-line rounded-[12px] ring-1 ring-line">
                                {Object.entries(preview.sources).map(([k, v]) => (
                                    <li key={k} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-3.5 py-2.5 text-[13px]">
                                        <span className="min-w-28 font-medium">{t(`crm.campaign.src.${k}` as MessageKey)}</span>
                                        <span className="text-ink-2">{t('crm.campaign.of', { n: v.reachable, total: v.total })}</span>
                                        <span className="flex flex-wrap gap-1.5">{Object.entries(v.by_channel).map(([c, n]) => <Badge key={c} tone="neutral">{t(`crm.channel.${c}` as MessageKey)}: {n}</Badge>)}</span>
                                    </li>
                                ))}
                            </ul>
                            <p className="flex items-start gap-2 text-[13px] text-ink-2"><Info className="mt-0.5 size-4 shrink-0 text-info" aria-hidden />{t('crm.campaign.excludedExplain')}</p>
                            {preview.total > p.max ? <p className="rounded-[12px] bg-danger-soft p-3 text-[13px] text-danger">{t('crm.campaign.tooMany', { max: p.max })}</p> : null}
                            {preview.reachable === 0 ? <p className="rounded-[12px] bg-danger-soft p-3 text-[13px] text-danger">{t('crm.campaign.nobody')}</p> : null}
                        </div>
                    ) : <p className="text-danger">{t('crm.campaign.previewFailed')}</p>}
                </Card>
            ),
            validate: () => {
                if (!preview || preview.reachable === 0 || preview.total > p.max) {
                    void dialog.alert({ title: t('crm.campaign.cannotSend'), message: preview && preview.total > p.max ? t('crm.campaign.tooMany', { max: p.max }) : t('crm.campaign.nobody'), tone: 'warning' });
                    return false;
                }
                return true;
            },
        },
        {
            key: 'schedule', title: t('crm.campaign.step.schedule'),
            render: () => (
                <Card>
                    <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem] xl:items-start">
                    <div className="flex flex-col gap-4">
                        <Input label={t('crm.campaign.name')} value={name} required maxLength={120} onChange={(e) => setName(e.target.value)} placeholder={t('crm.campaign.nameHint')} data-autofocus />
                        <SegmentedControl<'now' | 'later'> label={t('crm.campaign.when')} value={when} onChange={setWhen} options={[{ value: 'now', label: t('crm.campaign.now') }, { value: 'later', label: t('crm.campaign.later') }]} className="self-start" />
                        {when === 'later' ? (
                            <div className="grid max-w-md grid-cols-2 gap-4">
                                <DateInput label={t('crm.appt.date')} value={day} min={today()} onChange={setDay} />
                                <TimeInput label={t('crm.appt.time')} value={time} onChange={setTime} />
                                <p className="col-span-2 text-[12px] text-ink-3">{t('crm.campaign.tz', { tz: p.timezone })}</p>
                            </div>
                        ) : null}
                    </div>
                        <div className="flex items-start gap-2 rounded-[14px] bg-info-soft p-3.5 text-[13px] text-ink-2">
                            <Clock className="mt-0.5 size-4 shrink-0 text-info" aria-hidden />
                            <p>{t('crm.campaign.rules', { start: p.defaults.quiet.start || '-', end: p.defaults.quiet.end || '-', cap: p.defaults.cap || t('crm.campaign.noCap') })} {p.whatsapp_mode === 'link' ? t('crm.campaign.linkMode') : ''}</p>
                        </div>
                    </div>
                </Card>
            ),
            validate: () => {
                if (name.trim() === '') {
                    void dialog.alert({ title: t('crm.campaign.nameNeeded'), message: t('crm.campaign.nameNeededBody'), tone: 'warning' });
                    return false;
                }
                return true;
            },
        },
    ];

    return (
        <AppLayout title={t('crm.campaign.new')} backHref="/crm/campaigns" crumbs={[{ label: t('crm.campaigns.title'), href: '/crm/campaigns' }, { label: t('crm.campaign.new') }]}>
            <Wizard steps={steps} step={step} onStepChange={setStep} onFinish={finish} busy={busy} finishLabel={when === 'now' ? t('crm.campaign.send') : t('crm.campaign.schedule')} onCancel={() => router.visit('/crm/campaigns')} />
        </AppLayout>
    );
}

function SourceCard({ icon, title, on, onToggle, children }: { icon: React.ReactNode; title: string; on: boolean; onToggle: (v: boolean) => void; children: React.ReactNode }) {
    return (
        <Card className={cn(on && 'ring-2 ring-accent')}>
            <div className="flex items-center gap-3">
                <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent">{icon}</span>
                <div className="min-w-0 flex-1"><Checkbox label={<span className="text-[16px] font-semibold">{title}</span>} checked={on} onChange={(e) => onToggle(e.target.checked)} /></div>
            </div>
            {on ? <div className="mt-4">{children}</div> : null}
        </Card>
    );
}

function Num({ label, value, tone }: { label: string; value: number; tone?: string }) {
    return <div className="rounded-[14px] bg-surface-2 p-3.5"><p className="text-[12px] text-ink-3">{label}</p><p className={cn('text-[26px] leading-tight font-bold tabular-nums', tone)}>{value}</p></div>;
}
