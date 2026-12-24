import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { ChannelBadge, type Channel } from '@/components/messaging/parts';
import { Badge, Button, Card, Checkbox, EmptyState, IconButton, Input, Modal, Select, Switch, useDialog } from '@/components/ui';
import { TimeInput } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

type Event = 'fee_due' | 'fee_overdue' | 'payment_received' | 'class_start' | 'birthday';
interface Rule {
    id: string;
    editable: boolean;
    event: Event;
    offset_days: number;
    template_key: string;
    send_time: string;
    is_active: boolean;
    branch: { id: string; name: string; code: string } | null;
    channels: Channel[];
}
interface Props {
    rules: Rule[];
    branches: { id: string; name: string; code: string }[];
    templates: { key: string; label: { en: string; ur: string }; event: string | null }[];
    can_all_branches: boolean;
}

const EVENTS: Event[] = ['fee_due', 'fee_overdue', 'payment_received', 'class_start', 'birthday'];
const DEFAULT_TEMPLATE: Record<Event, string> = { fee_due: 'fee_due_soon', fee_overdue: 'fee_overdue', payment_received: 'payment_received', class_start: 'class_start', birthday: 'birthday' };

type Timing = 'before' | 'on' | 'after';
interface Form {
    id: string | null;
    event: Event;
    timing: Timing;
    days: number;
    template_key: string;
    send_time: string;
    branch_id: string;
    channels: Channel[];
    is_active: boolean;
}

const blank = (canAll: boolean, firstBranch: string): Form => ({ id: null, event: 'fee_due', timing: 'before', days: 3, template_key: 'fee_due_soon', send_time: '10:00', branch_id: canAll ? '' : firstBranch, channels: ['whatsapp'], is_active: true });

function toOffset(f: Form): number {
    if (f.event === 'fee_overdue') return Math.max(1, f.days);
    if (f.event === 'payment_received' || f.event === 'birthday') return 0;
    if (f.timing === 'on') return 0;
    return f.timing === 'before' ? -Math.abs(f.days) : Math.abs(f.days);
}

export default function RulesIndex({ rules, branches, templates, can_all_branches }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const [form, setForm] = useState<Form | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const sentence = (r: Pick<Rule, 'event' | 'offset_days'>): string => {
        const n = Math.abs(r.offset_days);
        const one = n === 1 ? '1' : '';
        switch (r.event) {
            case 'fee_due': return r.offset_days < 0 ? t(`messaging.rules.s.fee_due_before${one}` as MessageKey, { n }) : r.offset_days === 0 ? t('messaging.rules.s.fee_due_on') : t(`messaging.rules.s.fee_due_after${one}` as MessageKey, { n });
            case 'fee_overdue': return t(`messaging.rules.s.fee_overdue${one}` as MessageKey, { n });
            case 'class_start': return r.offset_days < 0 ? t(`messaging.rules.s.class_start_before${one}` as MessageKey, { n }) : t('messaging.rules.s.class_start_on');
            case 'payment_received': return t('messaging.rules.s.payment_received');
            default: return t('messaging.rules.s.birthday');
        }
    };

    const grouped = useMemo(() => EVENTS.map((e) => ({ event: e, rules: rules.filter((r) => r.event === e) })).filter((g) => g.rules.length), [rules]);
    const choices = (e: Event) => templates.filter((x) => x.event === e || x.key === DEFAULT_TEMPLATE[e]);

    const edit = (r: Rule) => setForm({
        id: r.id, event: r.event, timing: r.offset_days < 0 ? 'before' : r.offset_days === 0 ? 'on' : 'after', days: Math.abs(r.offset_days) || 1,
        template_key: r.template_key, send_time: r.send_time, branch_id: r.branch?.id ?? '', channels: r.channels, is_active: r.is_active,
    });

    const save = () => {
        if (!form) return;
        if (form.channels.length === 0) { setErrors({ channels: t('messaging.rules.noChannel') }); return; }
        setBusy(true);
        setErrors({});
        const data = { event: form.event, offset_days: toOffset(form), template_key: form.template_key, send_time: form.send_time, branch_id: form.branch_id || null, channels: form.channels, is_active: form.is_active };
        const opts = { preserveScroll: true, onSuccess: () => setForm(null), onError: (e: Record<string, string>) => setErrors(e), onFinish: () => setBusy(false) };
        if (form.id) router.put(`/messages/rules/${form.id}`, data, opts);
        else router.post('/messages/rules', data, opts);
    };

    const toggle = (r: Rule, on: boolean) =>
        router.put(`/messages/rules/${r.id}`, { event: r.event, offset_days: r.offset_days, template_key: r.template_key, send_time: r.send_time, branch_id: r.branch?.id ?? null, channels: r.channels, is_active: on }, { preserveScroll: true });

    const remove = async (r: Rule) => {
        const c = await dialog.confirm({ title: t('messaging.rules.deleteTitle'), description: t('messaging.rules.deleteBody'), danger: true, confirmLabel: t('common.delete') });
        if (c.confirmed) router.delete(`/messages/rules/${r.id}`, { preserveScroll: true });
    };

    const set = <K extends keyof Form>(k: K, v: Form[K]) => form && setForm({ ...form, [k]: v });
    const needsDays = form && (form.event === 'fee_overdue' || ((form.event === 'fee_due' || form.event === 'class_start') && form.timing !== 'on'));
    const timingOptions: Timing[] = form?.event === 'class_start' ? ['before', 'on'] : ['before', 'on', 'after'];

    return (
        <AppLayout title={t('messaging.rules.title')} subtitle={t('messaging.rules.subtitle')}
            actions={<Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setForm(blank(can_all_branches, branches[0]?.id ?? ''))}>{t('messaging.rules.add')}</Button>}>
            {grouped.length === 0 ? (
                <Card><EmptyState title={t('messaging.rules.empty')} /></Card>
            ) : (
                <div className="grid gap-5 xl:grid-cols-2 xl:items-start [&>*]:min-w-0">
                    {grouped.map((g) => (
                        <section key={g.event} aria-label={t(`messaging.rules.event.${g.event}` as MessageKey)}>
                            <h2 className="mb-2 px-1 text-[13px] font-semibold tracking-wide text-ink-3 uppercase">{t(`messaging.rules.event.${g.event}` as MessageKey)}</h2>
                            <Card flush>
                                <ul className="divide-y divide-line">
                                    {g.rules.map((r) => (
                                        <li key={r.id} className="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                                            <div className="min-w-0 flex-1 basis-60">
                                                <p className="font-medium">{sentence(r)}</p>
                                                <p className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[12px] text-ink-3">
                                                    {t('messaging.rules.at', { time: r.send_time })}
                                                    {r.channels.map((c) => <ChannelBadge key={c} channel={c} />)}
                                                    <Badge tone={r.branch ? 'accent' : 'neutral'}>{r.branch ? r.branch.name : t('messaging.rules.allBranches')}</Badge>
                                                </p>
                                            </div>
                                            <Switch hideLabel label={t('messaging.rules.active')} checked={r.is_active} disabled={!r.editable} onChange={(v) => toggle(r, v)} />
                                            {r.editable ? (
                                                <>
                                                    <IconButton label={t('messaging.rules.edit')} onClick={() => edit(r)} icon={<Pencil className="size-4" />} />
                                                    <IconButton label={t('common.delete')} variant="danger-ghost" onClick={() => void remove(r)} icon={<Trash2 className="size-4" />} />
                                                </>
                                            ) : null}
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        </section>
                    ))}
                </div>
            )}
            <p className="mt-4 px-1 text-[12px] text-ink-3">{t('messaging.rules.perBranch')}</p>

            <Modal open={form !== null} onClose={() => setForm(null)} title={form?.id ? t('messaging.rules.edit') : t('messaging.rules.add')} size="md"
                footer={<div className="flex justify-end gap-2"><Button variant="ghost" onClick={() => setForm(null)}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save}>{t('messaging.rules.save')}</Button></div>}>
                {form ? (
                    <div className="flex flex-col gap-4">
                        <Select label={t('messaging.rules.event')} value={form.event} error={errors.event}
                            onChange={(e) => { const ev = e.target.value as Event; setForm({ ...form, event: ev, template_key: DEFAULT_TEMPLATE[ev], timing: ev === 'class_start' ? 'before' : form.timing, days: ev === 'fee_overdue' ? Math.max(1, form.days) : form.days }); }}
                            options={EVENTS.map((e) => ({ value: e, label: t(`messaging.rules.event.${e}` as MessageKey) }))} />
                        {form.event === 'fee_due' || form.event === 'class_start' ? (
                            <Select label={t('messaging.rules.timing')} value={form.timing} onChange={(e) => set('timing', e.target.value as Timing)}
                                options={timingOptions.map((x) => ({ value: x, label: t(`messaging.rules.${x}` as MessageKey) }))} />
                        ) : null}
                        {needsDays ? <Input label={t('messaging.rules.days')} type="number" min={1} max={365} value={form.days} error={errors.offset_days} onChange={(e) => set('days', Math.max(1, Number(e.target.value) || 1))} /> : null}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TimeInput label={t('messaging.rules.sendTime')} value={form.send_time} onChange={(v: string) => set('send_time', v)} />
                            <Select label={t('messaging.rules.template')} value={form.template_key} onChange={(e) => set('template_key', e.target.value)} options={choices(form.event).map((x) => ({ value: x.key, label: pick(x.label) }))} />
                        </div>
                        <fieldset>
                            <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('messaging.rules.channels')}</legend>
                            <div className="flex flex-wrap gap-x-5">
                                {(['whatsapp', 'email', 'sms'] as const).map((c) => (
                                    <Checkbox key={c} label={t(`messaging.channel.${c}` as MessageKey)} checked={form.channels.includes(c)}
                                        onChange={(e) => set('channels', e.target.checked ? [...new Set([...form.channels, c])] : form.channels.filter((x) => x !== c))} />
                                ))}
                            </div>
                            {errors.channels ? <p className="mt-1 text-[12px] text-danger" role="alert">{errors.channels}</p> : null}
                        </fieldset>
                        <Select label={t('messaging.rules.branch')} value={form.branch_id} onChange={(e) => set('branch_id', e.target.value)}
                            options={[...(can_all_branches ? [{ value: '', label: t('messaging.rules.allBranches') }] : []), ...branches.map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))]} />
                        <Switch label={t('messaging.rules.active')} checked={form.is_active} onChange={(v) => set('is_active', v)} />
                    </div>
                ) : null}
            </Modal>
        </AppLayout>
    );
}
