import { Fragment, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Pencil, Plus, Settings2, Trash2, VolumeX } from 'lucide-react';
import { ChannelBadge, type Channel } from '@/components/messaging/parts';
import { StudentPicker, type StudentRef } from '@/components/billing/parts';
import { Badge, Button, Card, Checkbox, EmptyState, IconButton, Input, Modal, SegmentedControl, Select, Switch, useDialog } from '@/components/ui';
import { DateInput, TimeInput } from '@/components/form';
import { FilterBar, type FilterDef } from '@/components/datalist';
import { Kpis } from '@/components/reporting/parts';
import { PagePrint, section, type PrintSection } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Event = 'fee_due' | 'fee_overdue' | 'class_start';
type Tab = 'plan' | 'sent' | 'rules' | 'students';
interface Rule { id: string; event: Event; offset_days: number; send_time: string; is_active: boolean; branch_id: string | null; program_id: string | null; channels: Channel[] }
interface Planned {
    send_on: string; time: string; event: Event; offset_days: number; student_id: string; admission_no: string | null; student: string; what: string | null;
    balance: string | null; due_date: string; program: string | null; channels: Channel[]; reachable: Channel[];
}
interface Sent { id: string; channel: Channel; to_address: string | null; status: string; template_key: string; scheduled_at: string | null; sent_at: string | null; created_at: string; student: string | null; admission_no: string | null }
interface StudentSetting { student_id: string; admission_no: string; student: string; muted: boolean; muted_until: string | null; channels: Channel[] | null; note: string | null }
interface Opt { id: string; name: string; code: string }
interface Props {
    tab: Tab; days: number; applied: Record<string, string>; rules: Rule[]; planned: Planned[]; sent: Sent[]; students: StudentSetting[];
    branches: Opt[]; programs: Opt[]; templates: { key: string; event: Event; label: { en: string; ur: string } }[];
    can: { manage: boolean; all_branches: boolean };
}

const EVENTS: Event[] = ['fee_due', 'fee_overdue', 'class_start'];
const TEMPLATE: Record<Event, string> = { fee_due: 'fee_due_soon', fee_overdue: 'fee_overdue', class_start: 'class_start' };
const CHANNELS: Channel[] = ['whatsapp', 'sms', 'email'];
type Timing = 'before' | 'on' | 'after';
interface RuleForm { id: string | null; event: Event; timing: Timing; days: number; send_time: string; branch_id: string; program_id: string; channels: Channel[]; is_active: boolean }

export default function RemindersPage({ tab, days, applied, rules, planned, sent, students, branches, programs, templates, can }: Props) {
    const { t } = useT();
    const go = (next: Partial<{ tab: Tab; days: number; filter: Record<string, string> }>) => router.get('/reporting/reminders', { tab, days, filter: applied, ...next }, { preserveScroll: true, preserveState: true });
    // the branch stays when the section changes; the other filters mean something else there
    const openTab = (next: Tab) => go({ tab: next, filter: applied.branch ? { branch: applied.branch } : {} });
    const branchFilter: FilterDef[] = branches.length > 1 ? [{ key: 'branch', label: t('messaging.rules.branch'), type: 'multiselect', options: branches.map((b) => ({ value: b.id, label: b.name })) }] : [];
    const event: FilterDef = { key: 'event', label: t('messaging.rules.event'), type: 'select', options: EVENTS.map((e) => ({ value: e, label: t(`messaging.rules.event.${e}` as MessageKey) })) };
    const channel: FilterDef = { key: 'channel', label: t('reporting.channel'), type: 'multiselect', options: CHANNELS.map((c) => ({ value: c, label: t(`messaging.channel.${c}` as MessageKey) })) };
    const program: FilterDef = { key: 'program', label: t('reporting.rem.programme'), type: 'multiselect', options: programs.map((p) => ({ value: p.id, label: p.name })) };
    const search: FilterDef = { key: 'q', label: t('reporting.student'), type: 'text' };
    const filters: Record<Tab, FilterDef[]> = {
        plan: [search, event, channel, program, ...branchFilter],
        sent: [search, { key: 'status', label: t('reporting.rem.status'), type: 'select', options: ['queued', 'sent', 'failed', 'skipped'].map((s) => ({ value: s, label: t(`reporting.rem.st.${s}` as MessageKey) })) }, event, channel, ...branchFilter],
        rules: [event, channel, program, ...branchFilter],
        students: [search, { key: 'setting', label: t('reporting.rem.setting'), type: 'select', options: [{ value: 'muted', label: t('reporting.rem.muted') }, { value: 'limited', label: t('reporting.rem.onlyChannels') }] }, ...branchFilter],
    };
    const noMatch = Object.keys(applied).length > 0 && { plan: planned, sent, rules, students }[tab].length === 0;
    const [rule, setRule] = useState<RuleForm | null>(null);
    const [stu, setStu] = useState<(StudentSetting & { isNew?: boolean }) | null>(null);

    const event_ = (e: string) => t(`messaging.rules.event.${e}` as MessageKey);
    const via = (c: Channel[]) => c.map((x) => t(`messaging.channel.${x}` as MessageKey)).join(', ');
    const who = (r: { student: string | null; admission_no: string | null }) => `${r.student ?? ''}\n${r.admission_no ?? ''}`;
    const paper = (): PrintSection[] => [
        tab === 'plan' ? section(planned, [
            { header: t('reporting.student'), text: who }, { header: t('reporting.date'), text: (p) => `${formatDate(p.send_on)}\n${p.time}` }, { header: t('reporting.rem.for'), text: (p) => `${event_(p.event)} · ${p.what ?? ''}\n${p.program ?? ''}` },
            { header: t('reporting.rem.due'), text: (p) => formatDate(p.due_date) }, { header: t('reporting.channel'), text: (p) => (p.reachable.length ? via(p.reachable) : t('reporting.rem.noConsent')) }, { header: t('reporting.amount'), end: true, text: (p) => (p.balance ? formatMoney(p.balance) : '') },
        ]) : tab === 'sent' ? section(sent, [
            { header: t('reporting.student'), text: who }, { header: t('reporting.date'), text: (m) => formatDate(m.sent_at ?? m.scheduled_at ?? m.created_at) }, { header: t('reporting.rem.for'), text: (m) => event_(m.template_key === 'fee_due_soon' ? 'fee_due' : m.template_key) },
            { header: t('reporting.channel'), text: (m) => `${via([m.channel])}\n${m.to_address ?? ''}` }, { header: t('reporting.rem.status'), text: (m) => t(`reporting.rem.st.${m.status}` as MessageKey) },
        ]) : tab === 'rules' ? section(rules, [
            { header: t('messaging.rules.event'), text: (r) => `${event_(r.event)}\n${sentence(t, r)}` }, { header: t('reporting.rem.time'), text: (r) => r.send_time.slice(0, 5) }, { header: t('reporting.channel'), text: (r) => via(r.channels) },
            { header: t('messaging.rules.branch'), text: (r) => branches.find((b) => b.id === r.branch_id)?.name }, { header: t('reporting.rem.programme'), text: (r) => programs.find((p) => p.id === r.program_id)?.name },
            { header: t('catalog.status'), text: (r) => t(r.is_active ? 'catalog.active' : 'catalog.inactive') },
        ]) : section(students, [
            { header: t('reporting.student'), text: who }, { header: t('reporting.rem.setting'), text: (s) => (s.muted ? `${t('reporting.rem.muted')}${s.muted_until ? ` · ${formatDate(s.muted_until)}` : ''}` : s.channels ? via(s.channels) : '') }, { header: t('reporting.rem.note'), text: (s) => s.note },
        ]),
    ];

    return (
        <AppLayout title={t('reporting.rem.title')} subtitle={t('reporting.rem.sub')}
            actions={
                <div className="flex flex-wrap gap-2">
                    <PagePrint title={`${t('reporting.rem.title')} · ${t(`reporting.rem.tab.${tab}` as MessageKey)}`} filters={filters[tab]} values={applied} sections={paper} disabled={{ plan: planned, sent, rules, students }[tab].length === 0} />
                    {can.manage && tab === 'rules' ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setRule(blankRule(can.all_branches, branches[0]?.id ?? ''))}>{t('messaging.rules.add')}</Button> : null}
                    {can.manage && tab === 'students' ? <Button variant="primary" icon={<VolumeX className="size-4" aria-hidden />} onClick={() => setStu({ student_id: '', admission_no: '', student: '', muted: true, muted_until: null, channels: null, note: null, isNew: true })}>{t('reporting.rem.addStudent')}</Button> : null}
                </div>
            }>
            <div className="mb-4 max-w-full overflow-x-auto">
                <SegmentedControl<Tab> label={t('reporting.rem.title')} value={tab} onChange={openTab}
                    options={(['plan', 'sent', 'rules', 'students'] as Tab[]).map((v) => ({ value: v, label: t(`reporting.rem.tab.${v}` as MessageKey) }))} />
            </div>
            <Card flush className="no-print mb-5 px-4 py-4 sm:px-6">
                <FilterBar key={tab} id={`reminders-${tab}`} values={applied} filters={filters[tab]} onChange={(filter) => go({ filter })} searchKey={tab === 'rules' ? undefined : 'q'}
                    searchPlaceholder={t('reporting.rem.search')} quickKey={{ plan: 'event', sent: 'status', rules: 'event', students: 'setting' }[tab]} />
                {tab === 'plan' || tab === 'sent' ? (
                    <div className="mt-3"><SegmentedControl<string> size="sm" label={t('reporting.date')} value={String(days)} onChange={(v) => go({ days: Number(v) })}
                        options={[7, 14, 30].map((n) => ({ value: String(n), label: t(tab === 'plan' ? 'reporting.rem.nextDays' : 'reporting.rem.lastDays', { n }) }))} /></div>
                ) : null}
            </Card>

            {noMatch ? <Card><EmptyState title={t('list.emptyFiltered')} description={t('list.emptyFilteredHint')} /></Card> : null}
            {tab === 'plan' && !noMatch ? <PlanTab planned={planned} /> : null}
            {tab === 'sent' && !noMatch ? <SentTab sent={sent} /> : null}
            {tab === 'rules' && !noMatch ? <RulesTab rules={rules} branches={branches} programs={programs} can={can} onEdit={setRule} /> : null}
            {tab === 'students' && !noMatch ? <StudentsTab students={students} can={can.manage} onEdit={setStu} /> : null}

            {rule ? <RuleModal form={rule} setForm={setRule} branches={branches} programs={programs} templates={templates} canAll={can.all_branches} /> : null}
            {stu ? <StudentModal value={stu} onClose={() => setStu(null)} /> : null}
        </AppLayout>
    );
}

function PlanTab({ planned }: { planned: Planned[] }) {
    const { t } = useT();
    const groups = useMemo(() => {
        const m = new Map<string, Planned[]>();
        planned.forEach((p) => m.set(p.send_on, [...(m.get(p.send_on) ?? []), p]));
        return [...m.entries()];
    }, [planned]);
    const unreachable = planned.filter((p) => p.reachable.length === 0).length;
    const balance = planned.reduce((s, p) => s + Number(p.balance ?? 0), 0);

    return (
        <>
            <Kpis items={[
                { label: t('reporting.rem.k.planned'), value: planned.reduce((s, p) => s + p.reachable.length, 0) },
                { label: t('reporting.rem.k.students'), value: new Set(planned.map((p) => p.student_id)).size },
                { label: t('reporting.rem.k.balance'), value: formatMoney(balance) },
                { label: t('reporting.rem.k.unreachable'), value: unreachable, tone: unreachable ? 'warning' : undefined },
            ]} />
            {planned.length === 0 ? <Card><EmptyState title={t('reporting.rem.planEmpty')} description={t('reporting.rem.planEmptyHint')} /></Card> : (
                <Card flush className="mt-4 overflow-x-auto">
                    <table className="w-full text-[13px]" data-testid="reminder-plan">
                        <thead className="sticky top-0 bg-surface text-start text-[12px] text-ink-3">
                            <tr className="border-b border-line">
                                <th className="px-4 py-2 text-start font-medium">{t('reporting.rem.time')}</th>
                                <th className="px-3 py-2 text-start font-medium">{t('reporting.student')}</th>
                                <th className="px-3 py-2 text-start font-medium">{t('reporting.rem.for')}</th>
                                <th className="hidden px-3 py-2 text-start font-medium md:table-cell">{t('reporting.rem.due')}</th>
                                <th className="px-3 py-2 text-end font-medium">{t('reporting.amount')}</th>
                                <th className="px-4 py-2 text-start font-medium">{t('reporting.channel')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {groups.map(([day, rows]) => (
                                <Fragment key={day}>
                                    <tr className="bg-active/60"><th colSpan={6} className="px-4 py-1.5 text-start text-[12px] font-semibold text-ink-2">{formatDate(day)} <span className="font-normal text-ink-3">· {rows.length}</span></th></tr>
                                    {rows.map((p, i) => (
                                        <tr key={`${p.student_id}-${p.what}-${i}`} className="border-b border-line/70 last:border-0">
                                            <td className="px-4 py-2 tabular-nums text-ink-2">{p.time}</td>
                                            <td className="px-3 py-2"><Link href={`/students/${p.student_id}`} className="font-medium hover:underline">{p.student}</Link><bdi className="ms-1.5 text-[12px] text-ink-3">{p.admission_no}</bdi></td>
                                            <td className="px-3 py-2"><span className="block">{t(`messaging.rules.event.${p.event}` as MessageKey)} · {p.what}</span>{p.program ? <span className="block text-[12px] text-ink-3">{p.program}</span> : null}</td>
                                            <td className="hidden px-3 py-2 tabular-nums md:table-cell">{formatDate(p.due_date)}</td>
                                            <td className="px-3 py-2 text-end tabular-nums">{p.balance ? formatMoney(p.balance) : '—'}</td>
                                            <td className="px-4 py-2">
                                                <span className="flex flex-wrap gap-1">
                                                    {p.channels.map((c) => <span key={c} className={cn(!p.reachable.includes(c) && 'opacity-40 line-through')} title={p.reachable.includes(c) ? undefined : t('reporting.rem.noConsent')}><ChannelBadge channel={c} /></span>)}
                                                    {p.reachable.length === 0 ? <Badge tone="warning">{t('reporting.rem.noConsent')}</Badge> : null}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </Fragment>
                            ))}
                        </tbody>
                    </table>
                </Card>
            )}
        </>
    );
}

function SentTab({ sent }: { sent: Sent[] }) {
    const { t } = useT();
    const tone = (s: string) => (s === 'sent' ? 'success' : s === 'failed' ? 'danger' : s === 'queued' ? 'info' : 'neutral') as 'success' | 'danger' | 'info' | 'neutral';
    if (sent.length === 0) return <Card><EmptyState title={t('reporting.rem.sentEmpty')} /></Card>;
    return (
        <Card flush className="overflow-x-auto">
            <table className="w-full text-[13px]" data-testid="reminder-sent">
                <thead className="text-[12px] text-ink-3">
                    <tr className="border-b border-line">
                        <th className="px-4 py-2 text-start font-medium">{t('reporting.date')}</th>
                        <th className="px-3 py-2 text-start font-medium">{t('reporting.student')}</th>
                        <th className="px-3 py-2 text-start font-medium">{t('reporting.rem.for')}</th>
                        <th className="px-3 py-2 text-start font-medium">{t('reporting.channel')}</th>
                        <th className="px-4 py-2 text-start font-medium">{t('reporting.rem.status')}</th>
                    </tr>
                </thead>
                <tbody>
                    {sent.map((m) => (
                        <tr key={m.id} className="border-b border-line/70 last:border-0">
                            <td className="px-4 py-2 tabular-nums text-ink-2">{formatDate(m.sent_at ?? m.scheduled_at ?? m.created_at)}</td>
                            <td className="px-3 py-2">{m.student ?? '—'}<bdi className="ms-1.5 text-[12px] text-ink-3">{m.admission_no}</bdi></td>
                            <td className="px-3 py-2">{t(`messaging.rules.event.${m.template_key === 'fee_due_soon' ? 'fee_due' : m.template_key}` as MessageKey)}</td>
                            <td className="px-3 py-2"><ChannelBadge channel={m.channel} /> <span className="text-[12px] text-ink-3">{m.to_address}</span></td>
                            <td className="px-4 py-2"><Badge tone={tone(m.status)}>{t(`reporting.rem.st.${m.status}` as MessageKey)}</Badge></td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Card>
    );
}

function sentence(t: ReturnType<typeof useT>['t'], r: Pick<Rule, 'event' | 'offset_days'>): string {
    const n = Math.abs(r.offset_days);
    const one = n === 1 ? '1' : '';
    if (r.event === 'fee_due') return r.offset_days < 0 ? t(`messaging.rules.s.fee_due_before${one}` as MessageKey, { n }) : r.offset_days === 0 ? t('messaging.rules.s.fee_due_on') : t(`messaging.rules.s.fee_due_after${one}` as MessageKey, { n });
    if (r.event === 'fee_overdue') return t(`messaging.rules.s.fee_overdue${one}` as MessageKey, { n });
    return r.offset_days < 0 ? t(`messaging.rules.s.class_start_before${one}` as MessageKey, { n }) : t('messaging.rules.s.class_start_on');
}

function RulesTab({ rules, branches, programs, can, onEdit }: { rules: Rule[]; branches: Opt[]; programs: Opt[]; can: Props['can']; onEdit: (f: RuleForm) => void }) {
    const { t } = useT();
    const dialog = useDialog();
    const scopes = useMemo(() => {
        const key = (r: Rule) => (r.program_id ? `p:${r.program_id}` : r.branch_id ? `b:${r.branch_id}` : 'c');
        const m = new Map<string, Rule[]>();
        rules.forEach((r) => m.set(key(r), [...(m.get(key(r)) ?? []), r]));
        return [...m.entries()];
    }, [rules]);
    const label = (k: string) => {
        if (k === 'c') return t('reporting.rem.scope.company');
        const [kind, id] = k.split(':');
        return kind === 'p' ? t('reporting.rem.scope.program', { name: programs.find((p) => p.id === id)?.name ?? '?' }) : t('reporting.rem.scope.branch', { name: branches.find((b) => b.id === id)?.name ?? '?' });
    };
    const editable = (r: Rule) => can.manage && (r.branch_id ? branches.some((b) => b.id === r.branch_id) : can.all_branches);
    const payload = (r: Rule, on: boolean) => ({ event: r.event, offset_days: r.offset_days, template_key: TEMPLATE[r.event], send_time: r.send_time, branch_id: r.branch_id, program_id: r.program_id, channels: r.channels, is_active: on });
    const toggle = (r: Rule, on: boolean) => router.put(`/reporting/reminders/rules/${r.id}`, payload(r, on), { preserveScroll: true });
    const remove = async (r: Rule) => {
        const c = await dialog.confirm({ title: t('messaging.rules.deleteTitle'), description: t('messaging.rules.deleteBody'), danger: true, confirmLabel: t('common.delete') });
        if (c.confirmed) router.delete(`/reporting/reminders/rules/${r.id}`, { preserveScroll: true });
    };
    const edit = (r: Rule) => onEdit({ id: r.id, event: r.event, timing: r.offset_days < 0 ? 'before' : r.offset_days === 0 ? 'on' : 'after', days: Math.abs(r.offset_days) || 1, send_time: r.send_time, branch_id: r.branch_id ?? '', program_id: r.program_id ?? '', channels: r.channels, is_active: r.is_active });

    return (
        <>
            <div className="grid gap-4 lg:grid-cols-2">
                {scopes.map(([k, list]) => (
                    <section key={k} aria-label={label(k)}>
                        <h2 className="mb-2 px-1 text-[13px] font-semibold text-ink-2">{label(k)}</h2>
                        <Card flush>
                            <ul className="divide-y divide-line">
                                {list.map((r) => (
                                    <li key={r.id} className={cn('flex items-center gap-3 px-4 py-2.5', !r.is_active && 'opacity-60')}>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-[13px] font-medium">{sentence(t, r)}</p>
                                            <p className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[12px] text-ink-3">{t('messaging.rules.at', { time: r.send_time })}{r.channels.map((c) => <ChannelBadge key={c} channel={c} />)}</p>
                                        </div>
                                        <Switch hideLabel label={t('messaging.rules.active')} checked={r.is_active} disabled={!editable(r)} onChange={(v) => toggle(r, v)} />
                                        {editable(r) ? (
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
            <p className="mt-4 flex flex-wrap items-center gap-2 px-1 text-[12px] text-ink-3">
                {t('reporting.rem.rulesHint')}
                <Link href="/messages/rules" className="inline-flex items-center gap-1 text-accent hover:underline"><Settings2 className="size-3.5" aria-hidden />{t('reporting.rem.allMessages')}</Link>
            </p>
        </>
    );
}

function blankRule(canAll: boolean, firstBranch: string): RuleForm {
    return { id: null, event: 'fee_due', timing: 'before', days: 3, send_time: '10:00', branch_id: canAll ? '' : firstBranch, program_id: '', channels: ['whatsapp'], is_active: true };
}

function RuleModal({ form, setForm, branches, programs, templates, canAll }: { form: RuleForm; setForm: (f: RuleForm | null) => void; branches: Opt[]; programs: Opt[]; templates: Props['templates']; canAll: boolean }) {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = <K extends keyof RuleForm>(k: K, v: RuleForm[K]) => setForm({ ...form, [k]: v });
    const offset = form.event === 'fee_overdue' ? Math.max(1, form.days) : form.timing === 'on' ? 0 : form.timing === 'before' ? -Math.abs(form.days) : Math.abs(form.days);
    const needsDays = form.event === 'fee_overdue' || form.timing !== 'on';
    const timings: Timing[] = form.event === 'class_start' ? ['before', 'on'] : ['before', 'on', 'after'];
    const save = () => {
        if (form.channels.length === 0) { setErrors({ channels: t('messaging.rules.noChannel') }); return; }
        setBusy(true);
        const key = templates.find((x) => x.event === form.event)?.key ?? TEMPLATE[form.event];
        const data = { event: form.event, offset_days: offset, template_key: key, send_time: form.send_time, branch_id: form.branch_id || null, program_id: form.program_id || null, channels: form.channels, is_active: form.is_active };
        const opts = { preserveScroll: true, onSuccess: () => setForm(null), onError: (e: Record<string, string>) => setErrors(e), onFinish: () => setBusy(false) };
        if (form.id) router.put(`/reporting/reminders/rules/${form.id}`, data, opts);
        else router.post('/reporting/reminders/rules', data, opts);
    };

    return (
        <Modal open onClose={() => setForm(null)} title={form.id ? t('messaging.rules.edit') : t('messaging.rules.add')} size="md"
            footer={<div className="flex justify-end gap-2"><Button variant="ghost" onClick={() => setForm(null)}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save}>{t('messaging.rules.save')}</Button></div>}>
            <div className="flex flex-col gap-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Select label={t('messaging.rules.event')} value={form.event} error={errors.event}
                        onChange={(e) => { const ev = e.target.value as Event; setForm({ ...form, event: ev, timing: ev === 'class_start' && form.timing === 'after' ? 'before' : form.timing }); }}
                        options={EVENTS.map((e) => ({ value: e, label: t(`messaging.rules.event.${e}` as MessageKey) }))} />
                    {form.event !== 'fee_overdue' ? (
                        <Select label={t('messaging.rules.timing')} value={form.timing} onChange={(e) => set('timing', e.target.value as Timing)}
                            options={timings.map((x) => ({ value: x, label: t(`messaging.rules.${x}` as MessageKey) }))} />
                    ) : null}
                    {needsDays ? <Input label={t('messaging.rules.days')} type="number" min={1} max={365} value={form.days} error={errors.offset_days} onChange={(e) => set('days', Math.max(1, Number(e.target.value) || 1))} /> : null}
                    <TimeInput label={t('messaging.rules.sendTime')} value={form.send_time} onChange={(v: string) => set('send_time', v)} />
                </div>
                <p className="rounded-lg bg-active px-3 py-2 text-[13px] text-ink-2">{sentence(t, { event: form.event, offset_days: offset })} · {t('messaging.rules.at', { time: form.send_time })}</p>
                <fieldset>
                    <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('messaging.rules.channels')}</legend>
                    <div className="flex flex-wrap gap-x-5">
                        {CHANNELS.map((c) => (
                            <Checkbox key={c} label={t(`messaging.channel.${c}` as MessageKey)} checked={form.channels.includes(c)}
                                onChange={(e) => set('channels', e.target.checked ? [...new Set([...form.channels, c])] : form.channels.filter((x) => x !== c))} />
                        ))}
                    </div>
                    {errors.channels ? <p className="mt-1 text-[12px] text-danger" role="alert">{errors.channels}</p> : null}
                </fieldset>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Select label={t('messaging.rules.branch')} value={form.branch_id} error={errors.branch_id} onChange={(e) => set('branch_id', e.target.value)}
                        options={[...(canAll ? [{ value: '', label: t('messaging.rules.allBranches') }] : []), ...branches.map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))]} />
                    <Select label={t('reporting.rem.programme')} value={form.program_id} error={errors.program_id} onChange={(e) => set('program_id', e.target.value)}
                        options={[{ value: '', label: t('reporting.rem.allProgrammes') }, ...programs.map((p) => ({ value: p.id, label: p.name }))]} />
                </div>
                <Switch label={t('messaging.rules.active')} checked={form.is_active} onChange={(v) => set('is_active', v)} />
                {errors.rule_duplicate || errors.message ? <p className="text-[13px] text-danger" role="alert">{errors.rule_duplicate ?? errors.message}</p> : null}
            </div>
        </Modal>
    );
}

function StudentsTab({ students, can, onEdit }: { students: StudentSetting[]; can: boolean; onEdit: (s: StudentSetting) => void }) {
    const { t } = useT();
    return (
        <>
            <p className="mb-3 px-1 text-[13px] text-ink-3">{t('reporting.rem.studentsHint')}</p>
            {students.length === 0 ? <Card><EmptyState title={t('reporting.rem.studentsEmpty')} /></Card> : (
                <Card flush>
                    <ul className="divide-y divide-line">
                        {students.map((s) => (
                            <li key={s.student_id} className="flex flex-wrap items-center gap-3 px-4 py-2.5">
                                <div className="min-w-0 flex-1 basis-52">
                                    <Link href={`/students/${s.student_id}`} className="font-medium hover:underline">{s.student}</Link><bdi className="ms-1.5 whitespace-nowrap text-[12px] text-ink-3">{s.admission_no}</bdi>
                                    {s.note ? <p className="text-[12px] text-ink-3">{s.note}</p> : null}
                                </div>
                                <div className="ms-auto flex items-center gap-2">
                                {s.muted ? <Badge tone="warning" icon={<VolumeX className="size-3.5" aria-hidden />}>{s.muted_until ? t('reporting.rem.mutedUntil', { date: formatDate(s.muted_until) }) : t('reporting.rem.muted')}</Badge> : null}
                                {s.channels ? <span className="flex gap-1">{s.channels.map((c) => <ChannelBadge key={c} channel={c} />)}</span> : null}
                                {can ? <IconButton label={t('reporting.rem.edit')} onClick={() => onEdit(s)} icon={<Pencil className="size-4" />} /> : null}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </>
    );
}

function StudentModal({ value, onClose }: { value: StudentSetting & { isNew?: boolean }; onClose: () => void }) {
    const { t } = useT();
    const [s, setS] = useState(value);
    const [ref, setRef] = useState<StudentRef | null>(value.student_id ? { id: value.student_id, name: value.student, admission_no: value.admission_no } : null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const submit = (clear = false) => {
        if (!ref) return;
        setBusy(true);
        const data = clear ? { muted: false, channels: null } : { muted: s.muted, muted_until: s.muted ? s.muted_until || null : null, channels: s.channels, note: s.note };
        router.put(`/reporting/reminders/students/${ref.id}`, data, { preserveScroll: true, onSuccess: onClose, onError: setErrors, onFinish: () => setBusy(false) });
    };
    const limited = s.channels !== null;

    return (
        <Modal open onClose={onClose} title={t('reporting.rem.studentTitle')} size="md"
            footer={
                <div className="flex justify-between gap-2">
                    {!value.isNew ? <Button variant="ghost" onClick={() => submit(true)} disabled={busy}>{t('reporting.rem.clear')}</Button> : <span />}
                    <div className="flex gap-2"><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!ref} onClick={() => submit()}>{t('reporting.save')}</Button></div>
                </div>
            }>
            <div className="flex flex-col gap-4">
                {value.isNew ? <StudentPicker value={ref} onChange={setRef} autoFocus /> : <p className="font-medium">{s.student} <span className="text-[12px] text-ink-3">{s.admission_no}</span></p>}
                <Switch label={t('reporting.rem.muted')} checked={s.muted} onChange={(v) => setS({ ...s, muted: v })} />
                {s.muted ? <DateInput label={t('reporting.rem.muteUntil')} value={s.muted_until ?? ''} error={errors.muted_until} onChange={(v) => setS({ ...s, muted_until: v || null })} /> : null}
                <fieldset>
                    <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('reporting.rem.onlyChannels')}</legend>
                    <div className="flex flex-wrap gap-x-5">
                        <Checkbox label={t('reporting.rem.allChannels')} checked={!limited} onChange={(e) => setS({ ...s, channels: e.target.checked ? null : ['whatsapp'] })} />
                        {limited ? CHANNELS.map((c) => (
                            <Checkbox key={c} label={t(`messaging.channel.${c}` as MessageKey)} checked={s.channels!.includes(c)}
                                onChange={(e) => setS({ ...s, channels: e.target.checked ? [...new Set([...s.channels!, c])] : s.channels!.filter((x) => x !== c) })} />
                        )) : null}
                    </div>
                </fieldset>
                <Input label={t('reporting.rem.note')} value={s.note ?? ''} maxLength={255} onChange={(e) => setS({ ...s, note: e.target.value })} />
            </div>
        </Modal>
    );
}
