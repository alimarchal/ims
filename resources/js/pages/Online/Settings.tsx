import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Copy, ExternalLink, Save } from 'lucide-react';
import { Button, Card, CardHeader, Checkbox, Input, Select, Switch, Tabs, Textarea, useToast } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

type Tpl = { en: string; ur: string };
interface Config {
    register: boolean; book: boolean; courses: boolean; show_fees: boolean;
    fields: Record<string, boolean>; purposes: string[]; hours: Record<string, [string, string]>;
    slot_minutes: number; slot_capacity: number; days_ahead: number; min_notice_hours: number;
    daily_registrations: number; daily_bookings: number; remind_before_minutes: number | null;
    auto_reply: boolean; notify_staff: boolean; templates: Record<string, Tpl>;
}
interface Props { branches: { id: string; name: string }[]; branch_id: string | null; config: Config | null; defaults: Config; links: Record<string, string> }

const FIELDS = ['father_name', 'cnic', 'email', 'city', 'program', 'slot', 'coupon', 'photo'] as const;
const PURPOSES = ['counselling', 'demo_class', 'admission', 'test'] as const;
const DAYS = ['1', '2', '3', '4', '5', '6', '0'] as const;
const TEMPLATES = ['registered', 'approved', 'rejected', 'booked', 'rescheduled', 'cancelled'] as const;

export default function Settings({ branches, branch_id, config, defaults, links }: Props) {
    const { t } = useT();
    const toast = useToast();
    const form = useForm({ branch_id: branch_id ?? '', ...(config ?? defaults) });
    const [tplLang, setTplLang] = useState<'en' | 'ur'>('en');
    const d = form.data;
    const err = form.errors as Record<string, string | undefined>;

    const submit = (e?: FormEvent) => {
        e?.preventDefault();
        form.put('/online/settings', { preserveScroll: true });
    };
    const setHours = (day: string, value: [string, string] | null) => {
        const next = { ...d.hours };
        if (value) next[day] = value; else delete next[day];
        form.setData('hours', next);
    };
    const copy = (url: string) => void navigator.clipboard?.writeText(url).then(() => toast.success(t('online.links.copied')));

    const pageRow = (key: 'register' | 'book' | 'courses', label: MessageKey, hint: MessageKey) => (
        <div className="space-y-2 py-3 first:pt-0 last:pb-0">
            <Switch label={t(label)} description={t(hint)} checked={d[key]} onChange={(v) => form.setData(key, v)} />
            {d[key] ? (
                links[key] ? (
                    <div className="flex flex-wrap items-center gap-2 rounded-[10px] bg-surface-2 px-3 py-2">
                        <span dir="ltr" className="min-w-0 flex-1 truncate font-mono text-[13px] text-ink-2">{links[key]}</span>
                        <Button size="sm" variant="ghost" icon={<Copy className="size-4" />} onClick={() => copy(links[key] ?? '')}>{t('online.links.copy')}</Button>
                        <a href={links[key]} target="_blank" rel="noreferrer" className="inline-flex h-8 items-center gap-1 rounded-[8px] px-2 text-[13px] text-accent hover:bg-hover"><ExternalLink className="size-4" aria-hidden />{t('online.links.open')}</a>
                    </div>
                ) : <p className="text-[12px] text-ink-3">{t('online.set.linkAfterSave')}</p>
            ) : null}
        </div>
    );

    return (
        <AppLayout
            title={t('online.set.title')}
            crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}
            subtitle={t('online.set.subtitle')}
            actions={<Button variant="primary" icon={<Save className="size-4" />} loading={form.processing} onClick={() => submit()} disabled={!branch_id}>{t('online.set.save')}</Button>}
        >
            {branches.length > 1 ? (
                <Card className="mb-5 grid items-end gap-4 md:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
                    <Select label={t('online.set.branch')} value={branch_id ?? ''} onChange={(e) => router.get('/online/settings', { branch: e.target.value }, { preserveState: false })}
                        options={branches.map((b) => ({ value: b.id, label: b.name }))} />
                    <p className="text-[13px] text-ink-3 md:pb-2.5">{t('admin.online.branchHelp')}</p>
                </Card>
            ) : null}

            <form onSubmit={submit} className="grid items-start gap-5 xl:grid-cols-2" noValidate>
                <div className="flex min-w-0 flex-col gap-5">
                <Card>
                    <CardHeader title={t('online.set.pages')} />
                    <div className="divide-y divide-line">
                        {pageRow('register', 'online.set.register', 'online.set.registerHint')}
                        {pageRow('book', 'online.set.book', 'online.set.bookHint')}
                        {pageRow('courses', 'online.set.courses', 'online.set.coursesHint')}
                        <div className="pt-3"><Switch label={t('online.set.showFees')} checked={d.show_fees} onChange={(v) => form.setData('show_fees', v)} /></div>
                    </div>
                </Card>

                <Card>
                    <CardHeader title={t('online.set.booking')} description={t('online.set.hoursHint')} />
                    <fieldset className="mb-4">
                        <legend className="mb-2 text-[13px] font-medium text-ink-2">{t('online.set.purposes')}</legend>
                        <div className="grid grid-cols-2 gap-2">
                            {PURPOSES.map((p) => <Checkbox key={p} label={t(`online.purpose.${p}` as MessageKey)} checked={d.purposes.includes(p)}
                                onChange={(e) => form.setData('purposes', e.target.checked ? [...d.purposes, p] : d.purposes.filter((x) => x !== p))} />)}
                        </div>
                        {err.purposes ? <p role="alert" className="mt-1 text-[12px] text-danger">{err.purposes}</p> : null}
                    </fieldset>
                    <p className="mb-2 text-[13px] font-medium text-ink-2">{t('online.set.hours')}</p>
                    <div className="divide-y divide-line rounded-[12px] border border-line">
                        {DAYS.map((day) => {
                            const h = d.hours[day];
                            return (
                                <div key={day} className="flex flex-wrap items-center gap-3 px-3 py-2">
                                    <span className="w-24 text-[14px] text-ink">{t(`online.day.${day}` as MessageKey)}</span>
                                    <Switch label={t(`online.day.${day}` as MessageKey)} hideLabel checked={!!h} onChange={(on) => setHours(day, on ? ['09:00', '17:00'] : null)} />
                                    {h ? (
                                        <span className="flex items-center gap-2" dir="ltr">
                                            <Input label="from" hideLabel type="time" className="w-28" value={h[0]} onChange={(e) => setHours(day, [e.target.value, h[1]])} />
                                            <span className="text-ink-3">–</span>
                                            <Input label="to" hideLabel type="time" className="w-28" value={h[1]} onChange={(e) => setHours(day, [h[0], e.target.value])} error={err[`hours.${day}`]} />
                                        </span>
                                    ) : <span className="text-[13px] text-ink-3">{t('online.set.closed')}</span>}
                                </div>
                            );
                        })}
                    </div>
                    <div className="mt-4 grid gap-3 sm:grid-cols-2">
                        <Select label={t('online.set.slotMinutes')} value={String(d.slot_minutes)} onChange={(e) => form.setData('slot_minutes', Number(e.target.value))}
                            options={[15, 20, 30, 45, 60, 90, 120].map((n) => ({ value: String(n), label: t('online.set.minutes', { n }) }))} />
                        <Input label={t('online.set.capacity')} type="number" min={1} max={50} value={d.slot_capacity} onChange={(e) => form.setData('slot_capacity', Number(e.target.value))} error={err.slot_capacity} />
                        <Input label={t('online.set.daysAhead')} type="number" min={1} max={60} value={d.days_ahead} onChange={(e) => form.setData('days_ahead', Number(e.target.value))} error={err.days_ahead} />
                        <Input label={t('online.set.notice')} type="number" min={0} max={72} value={d.min_notice_hours} onChange={(e) => form.setData('min_notice_hours', Number(e.target.value))} error={err.min_notice_hours} />
                        <Select label={t('online.set.reminder')} value={String(d.remind_before_minutes ?? '')} onChange={(e) => form.setData('remind_before_minutes', e.target.value ? Number(e.target.value) : null)}
                            options={[{ value: '', label: t('online.set.reminderOff') }, { value: '60', label: t('online.set.reminder60') }, { value: '180', label: t('online.set.reminder180') }, { value: '1440', label: t('online.set.reminder1440') }]} />
                    </div>
                </Card>

                </div>
                <div className="flex min-w-0 flex-col gap-5">
                <Card>
                    <CardHeader title={t('online.set.fields')} description={t('online.set.fieldsHint')} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        {FIELDS.map((f) => <Switch key={f} label={t(`online.set.field.${f}` as MessageKey)} checked={!!d.fields[f]} onChange={(v) => form.setData('fields', { ...d.fields, [f]: v })} />)}
                    </div>
                </Card>
                    <Card>
                        <CardHeader title={t('online.set.limits')} />
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Input label={t('online.set.dailyRegistrations')} type="number" min={1} max={1000} value={d.daily_registrations} onChange={(e) => form.setData('daily_registrations', Number(e.target.value))} error={err.daily_registrations} />
                            <Input label={t('online.set.dailyBookings')} type="number" min={1} max={500} value={d.daily_bookings} onChange={(e) => form.setData('daily_bookings', Number(e.target.value))} error={err.daily_bookings} />
                        </div>
                    </Card>
                    <Card>
                        <CardHeader title={t('online.set.messages')} />
                        <div className="space-y-3">
                            <Switch label={t('online.set.autoReply')} description={t('online.set.autoReplyHint')} checked={d.auto_reply} onChange={(v) => form.setData('auto_reply', v)} />
                            <Switch label={t('online.set.notifyStaff')} checked={d.notify_staff} onChange={(v) => form.setData('notify_staff', v)} />
                        </div>
                        {d.auto_reply ? (
                            <div className="mt-4 space-y-3">
                                <Tabs label={t('online.set.messages')} variant="pill" value={tplLang} onChange={(v) => setTplLang(v as 'en' | 'ur')} tabs={[{ key: 'en', label: t('online.set.english') }, { key: 'ur', label: t('online.set.urdu') }]} />
                                {TEMPLATES.map((k) => (
                                    <Textarea key={`${k}-${tplLang}`} label={t(`online.set.tpl.${k}` as MessageKey)} rows={2} maxLength={600} dir={tplLang === 'ur' ? 'rtl' : 'ltr'}
                                        className={tplLang === 'ur' ? 'font-urdu leading-loose' : undefined} value={d.templates[k]?.[tplLang] ?? ''}
                                        onChange={(e) => form.setData('templates', { ...d.templates, [k]: { ...(d.templates[k] ?? { en: '', ur: '' }), [tplLang]: e.target.value } })}
                                        error={err[`templates.${k}.${tplLang}`]} />
                                ))}
                            </div>
                        ) : null}
                    </Card>
                </div>
            </form>
        </AppLayout>
    );
}
