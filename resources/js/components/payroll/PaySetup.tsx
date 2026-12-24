import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { Banknote, Clock, GraduationCap, Percent, Plus, Presentation, Settings2, Trash2, X } from 'lucide-react';
import { Combobox, DateInput, FormActions, MoneyInput, PercentInput, TimeInput, type AsyncLoader } from '@/components/form';
import { Money, itemLabel, itemName, monthName, type Option } from '@/components/payroll/parts';
import { ItemTypesModal, typeName, type ItemType } from '@/components/payroll/ItemTypes';
import { Badge, Button, Card, CardHeader, IconButton, Input, SegmentedControl, Select, Switch } from '@/components/ui';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney } from '@/lib/format';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

/** One pay component as the server knows it (PaySetupRequest::components). */
export interface Component {
    kind: string; amount: string | null; percent: string | null; unit: string | null; cap: string | null; label: string | null;
    branch_id: string | null; course_id: string | null; program_id: string | null; student_id: string | null; enrollment_id: string | null; student: string | null;
    time_from: string | null; time_to: string | null;
}
interface Extra { id: string; direction: 'earning' | 'deduction'; label: string; amount: string; month: string; student: string | null; reason: string | null; locked: boolean; due: boolean }
export interface Setup { components: Component[]; extras: Extra[]; effective_from: string; approved_until: string | null; version: string }
interface Row extends Component { uid: number }
interface NewExtra { uid: number; direction: 'earning' | 'deduction'; label: string; amount: string; month: string; student: { value: string; label: string } | null; reason: string }
interface Example { items: { kind: string; label: string; amount: string; how: string | null }[]; earnings: string; cuts: string; net: string; alone: boolean; warnings: string[] }
interface Options { courses: Option[]; programs: Option[]; branches: Option[] }

const TYPES = [
    { kind: 'fee_share', icon: Percent },
    { kind: 'base_salary', icon: Banknote },
    { kind: 'per_class', icon: Presentation },
    { kind: 'per_hour', icon: Clock },
    { kind: 'per_student', icon: GraduationCap },
] as const;
const PERCENT = ['fee_share', 'security_retention'];

let uid = 0;
const blank = (kind: string, more: Partial<Component> = {}): Row => ({ uid: ++uid, kind, amount: null, percent: null, unit: null, cap: null, label: null, branch_id: null, course_id: null,
    program_id: null, student_id: null, enrollment_id: null, student: null, time_from: null, time_to: null, ...more });
const filled = (r: Row) => Number(PERCENT.includes(r.kind) ? r.percent : r.amount) > 0;
/** "16:30" - "09:00" -> "7.5" */
const span = (a: string | null, b: string | null): string | null => {
    if (!a || !b) return null;
    const m = (x: string) => Number(x.slice(0, 2)) * 60 + Number(x.slice(3, 5));
    const d = (m(b) - m(a) + 1440) % 1440;
    return d ? String(Math.round((d / 60) * 100) / 100) : null;
};

/** Saved rules -> form rows. Only-selected-students setups get one shared percent field when every student has the same. */
function start(components: Component[]): { rows: Row[]; selected: boolean } {
    const rows = components.map((c) => ({ ...blank(c.kind), ...c }));
    const share = rows.filter((r) => r.kind === 'fee_share');
    const selected = share.length > 0 && share.every((r) => r.student_id !== null);
    if (selected) {
        const same = new Set(share.map((r) => Number(r.percent))).size === 1 ? share[0]?.percent ?? null : null;
        if (same) share.forEach((r) => { r.percent = null; });
        rows.push(blank('fee_share', { percent: same }));
    }
    return { rows, selected };
}

export function PaySetup({ profileId, setup, types, options, held }: { profileId: string; setup: Setup; types: ItemType[]; options: Options; held: string }) {
    const { t, locale } = useT();
    const [init] = useState(() => start(setup.components));
    const [rows, setRows] = useState<Row[]>(init.rows);
    const [selected, setSelected] = useState(init.selected);
    const [from, setFrom] = useState(setup.effective_from);
    const [reason, setReason] = useState('');
    const [extras, setExtras] = useState<NewExtra[]>([]);
    const [removed, setRemoved] = useState<string[]>([]);
    const [names, setNames] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sentUids, setSentUids] = useState<number[]>([]);

    const of = (kind: string) => rows.filter((r) => r.kind === kind);
    const has = (kind: string) => rows.some((r) => r.kind === kind);
    const patch = (id: number, p: Partial<Component>) => setRows((c) => c.map((r) => (r.uid === id ? { ...r, ...p } : r)));
    const add = (kind: string, more?: Partial<Component>) => setRows((c) => [...c, blank(kind, more)]);
    const drop = (id: number) => setRows((c) => c.filter((r) => r.uid !== id));
    const toggle = (kind: string, on: boolean, more?: Partial<Component>) => (on ? add(kind, more) : setRows((c) => c.filter((r) => r.kind !== kind)));

    const general = rows.filter((r) => r.kind === 'fee_share' && r.student_id === null);
    const students = rows.filter((r) => r.kind === 'fee_share' && r.student_id !== null);
    const shared = general[0]?.percent ?? null;

    /** What is sent: only-selected mode drops the general share rows; a student without an own percent gets the shared one. */
    const build = useMemo(() => rows
        .filter((r) => !(selected && r.kind === 'fee_share' && r.student_id === null))
        .filter((r) => !(r.kind === 'work_hours' && !r.amount))
        .map((r) => (r.student_id !== null && !r.percent ? { ...r, percent: shared } : r)), [rows, selected, shared]);

    const err = (id: number): string | undefined => {
        const i = sentUids.indexOf(id);
        if (i < 0) return undefined;
        const key = Object.keys(errors).find((k) => k === `components.${i}` || k.startsWith(`components.${i}.`));
        return key ? errors[key] : undefined;
    };

    const save = () => {
        setBusy(true);
        setErrors({});
        setSentUids(build.map((r) => r.uid));
        router.post(`/payroll/staff/${profileId}/setup`, {
            components: build.map(({ uid: _u, student: _s, ...c }) => c), effective_from: from, reason: reason || null, version: setup.version, removed_extras: removed,
            extras: extras.map((x) => ({ direction: x.direction, label: x.label, amount: x.amount, month: x.month, student_id: x.student?.value.split('|')[0] ?? null, reason: x.reason || null })),
        } as never, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onFinish: () => setBusy(false) });
    };

    const loader: AsyncLoader = async (q, signal) => (await api.get<{ data: { student_id: string; enrollment_id: string | null; label: string }[] }>(`/payroll/staff/${profileId}/students`, { q }, signal))
        .data.map((s) => ({ value: `${s.student_id}|${s.enrollment_id ?? ''}`, label: s.label }));
    const pickStudent = (o: { value: string; label: string } | null) => {
        if (!o) return;
        const [student_id = '', enrollment_id = ''] = o.value.split('|');
        if (students.some((s) => s.student_id === student_id && (s.enrollment_id ?? '') === enrollment_id)) return;
        add('fee_share', { student_id, enrollment_id: enrollment_id || null, student: o.label });
    };

    const nameOptions = (direction: 'earning' | 'deduction', current: string | null, none?: string) => {
        const list = types.filter((x) => x.direction === direction && x.is_active).map((x) => ({ value: x.name, label: typeName(x, locale) }));
        if (current && !list.some((x) => x.value === current)) list.unshift({ value: current, label: current });
        return none ? [{ value: '', label: none }, ...list] : list;
    };
    const hours = of('work_hours')[0];
    const setHours = (p: Partial<Component>) => (hours ? patch(hours.uid, p) : add('work_hours', p));
    const absence = of('absence_deduction')[0];
    const security = of('security_retention')[0];
    const anyShare = has('fee_share');
    const months = useMemo(() => openMonths(setup.approved_until), [setup.approved_until]);

    return (
        <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_23rem]">
            <div className="flex min-w-0 flex-col gap-5">
                <Card>
                    <CardHeader title={t('payroll.setup.how')} description={t('payroll.setup.howHint')} />
                    <div className="grid grid-cols-2 gap-2.5 md:grid-cols-3 2xl:grid-cols-5">
                        {TYPES.map(({ kind, icon: Icon }) => {
                            const on = has(kind);
                            return (
                                <button key={kind} type="button" aria-pressed={on} onClick={() => { toggle(kind, !on); if (kind === 'fee_share') setSelected(false); }}
                                    className={cn('flex min-h-16 items-center gap-2.5 rounded-2xl border p-3 text-start transition-colors', on ? 'border-accent bg-accent-soft' : 'border-line bg-surface hover:bg-hover')}>
                                    <Icon className={cn('size-5 shrink-0', on ? 'text-accent' : 'text-ink-3')} aria-hidden />
                                    <span className="min-w-0 text-[14px] font-medium text-ink">{t(`payroll.setup.type.${kind}` as MessageKey)}</span>
                                </button>
                            );
                        })}
                    </div>

                    {anyShare ? (
                        <Section title={t('payroll.setup.share')} hint={t(selected ? 'payroll.setup.share.selectedHint' : 'payroll.setup.share.allHint')}
                            aside={<SegmentedControl size="sm" label={t('payroll.setup.share.who')} value={selected ? 'selected' : 'all'} onChange={(v) => setSelected(v === 'selected')}
                                options={[{ value: 'all', label: t('payroll.setup.share.all') }, { value: 'selected', label: t('payroll.setup.share.selected') }]} />}>
                            {selected ? (
                                <div className="max-w-48"><PercentInput label={t('payroll.setup.share.percent')} value={shared ?? ''} onChange={(v) => (general[0] ? patch(general[0].uid, { percent: v }) : add('fee_share', { percent: v }))} /></div>
                            ) : <ScopedRows rows={general} options={options} patch={patch} drop={drop} err={err} percent onAdd={() => add('fee_share')} />}
                            <div className="mt-4 rounded-2xl bg-surface-2 p-4">
                                <p className="text-[14px] font-medium text-ink">{t(selected ? 'payroll.setup.students.title' : 'payroll.setup.students.other')}</p>
                                <p className="mb-3 text-[12.5px] text-ink-3">{t('payroll.setup.students.hint')}</p>
                                <div className="max-w-xl"><Combobox label={t('payroll.setup.students.add')} value={null} loader={loader} minChars={0} onChange={pickStudent} placeholder={t('payroll.setup.students.search')} /></div>
                                {students.length ? (
                                    <ul className="mt-3 divide-y divide-line/60">
                                        {students.map((s) => (
                                            <li key={s.uid} className="flex items-center gap-3 py-2">
                                                <span className="min-w-0 flex-1 text-[14px]">{s.student}{err(s.uid) ? <span className="block text-[12px] text-danger">{err(s.uid)}</span> : null}</span>
                                                <div className="w-28 shrink-0"><PercentInput label={`${t('payroll.rule.percent')}: ${s.student}`} hideLabel value={s.percent ?? ''} placeholder={shared ?? undefined} onChange={(v) => patch(s.uid, { percent: v })} /></div>
                                                <IconButton label={t('common.remove')} icon={<X className="size-4" aria-hidden />} onClick={() => drop(s.uid)} />
                                            </li>
                                        ))}
                                    </ul>
                                ) : selected ? <p className="mt-3 text-[13px] text-warning">{t('payroll.setup.students.none')}</p> : null}
                            </div>
                        </Section>
                    ) : null}

                    {has('base_salary') ? (
                        <Section title={t('payroll.setup.fixed')} hint={t('payroll.setup.fixedHint')}>
                            {of('base_salary').map((r) => <div key={r.uid} className="max-w-60"><MoneyInput label={t('payroll.setup.perMonth')} value={r.amount ?? ''} onChange={(v) => patch(r.uid, { amount: v })} error={err(r.uid)} /></div>)}
                        </Section>
                    ) : null}
                    {(['per_class', 'per_hour', 'per_student'] as const).filter(has).map((kind) => (
                        <Section key={kind} title={t(`payroll.rule.${kind}` as MessageKey)} hint={kind === 'per_hour' ? t('payroll.setup.hourHint') : undefined}>
                            <ScopedRows rows={of(kind)} options={options} patch={patch} drop={drop} err={err} onAdd={() => add(kind)} />
                        </Section>
                    ))}

                    <Section title={t('payroll.setup.hours')} hint={t('payroll.setup.hoursHint')}>
                        <div className="grid max-w-xl grid-cols-2 gap-3 sm:grid-cols-3">
                            <Input type="number" dir="ltr" min={0} max={24} step="0.5" label={t('payroll.setup.hoursDay')} value={hours?.amount ? String(Number(hours.amount)) : ''} onChange={(e) => setHours({ amount: e.target.value || null })} error={hours ? err(hours.uid) : undefined} fieldClassName="max-sm:col-span-2" />
                            <TimeInput label={t('payroll.setup.timeFrom')} value={hours?.time_from ?? ''} onChange={(v) => setHours({ time_from: v || null, amount: span(v, hours?.time_to ?? null) ?? hours?.amount ?? null })} />
                            <TimeInput label={t('payroll.setup.timeTo')} value={hours?.time_to ?? ''} onChange={(v) => setHours({ time_to: v || null, amount: span(hours?.time_from ?? null, v) ?? hours?.amount ?? null })} />
                        </div>
                    </Section>
                </Card>

                <Card>
                    <CardHeader title={t('payroll.setup.monthly')} description={t('payroll.setup.monthlyHint')}
                        actions={<Button size="sm" variant="ghost" icon={<Settings2 className="size-4" aria-hidden />} onClick={() => setNames(true)}>{t('payroll.types.manage')}</Button>} />
                    <div className="grid gap-5 lg:grid-cols-2">
                        {([['allowance', 'earning', 'payroll.setup.allowances', 'payroll.setup.addAllowance'], ['monthly_fine', 'deduction', 'payroll.setup.cuts', 'payroll.setup.addCut']] as const).map(([kind, dir, title, addLabel]) => (
                            <div key={kind} className="min-w-0">
                                <h3 className="mb-2 text-[14px] font-medium text-ink">{t(title)}</h3>
                                <div className="flex flex-col gap-2.5">
                                    {of(kind).map((r) => (
                                        <div key={r.uid} className="grid grid-cols-[minmax(0,1fr)_7.5rem_auto] items-start gap-2">
                                            <Select label={t('payroll.types.name')} hideLabel value={r.label ?? ''} onChange={(e) => patch(r.uid, { label: e.target.value || null })} options={nameOptions(dir, r.label, itemLabel(t, kind === 'allowance' ? 'allowance' : 'fine'))} />
                                            <MoneyInput label={t('payroll.rule.amount')} hideLabel value={r.amount ?? ''} onChange={(v) => patch(r.uid, { amount: v })} error={err(r.uid)} />
                                            <IconButton label={t('common.remove')} icon={<X className="size-4" aria-hidden />} onClick={() => drop(r.uid)} />
                                        </div>
                                    ))}
                                    <div><Button size="sm" variant="ghost" icon={<Plus className="size-4" aria-hidden />} onClick={() => add(kind)}>{t(addLabel)}</Button></div>
                                </div>
                            </div>
                        ))}
                    </div>
                    <Section>
                        <Switch label={t('payroll.setup.absence')} description={t('payroll.setup.absenceHint')} checked={!!absence} onChange={(v) => toggle('absence_deduction', v, { unit: 'per_day' })} />
                        {absence ? (
                            <div className="mt-3 flex flex-wrap items-end gap-3">
                                <div className="w-40"><MoneyInput label={t('payroll.rule.amount')} value={absence.amount ?? ''} onChange={(v) => patch(absence.uid, { amount: v })} error={err(absence.uid)} /></div>
                                <SegmentedControl label={t('payroll.rule.unit')} value={absence.unit ?? 'per_day'} onChange={(v) => patch(absence.uid, { unit: v })} options={['per_day', 'per_class'].map((u) => ({ value: u, label: t(`payroll.rule.unit.${u}` as MessageKey) }))} />
                            </div>
                        ) : null}
                    </Section>
                    <Section>
                        <Switch label={t('payroll.setup.security')} description={t('payroll.setup.securityHint')} checked={!!security} onChange={(v) => toggle('security_retention', v, { unit: anyShare ? 'share' : 'pay', percent: '10' })} />
                        {security ? (
                            <div className="mt-3 flex flex-wrap items-end gap-3">
                                <div className="w-28"><PercentInput label={t('payroll.rule.percent')} value={security.percent ?? ''} onChange={(v) => patch(security.uid, { percent: v })} error={err(security.uid)} /></div>
                                <SegmentedControl label={t('payroll.rule.unit')} value={security.unit ?? 'pay'} onChange={(v) => patch(security.uid, { unit: v })} options={['share', 'pay'].map((u) => ({ value: u, label: t(`payroll.rule.unit.${u}` as MessageKey) }))} />
                                <div className="w-44"><MoneyInput label={t('payroll.rule.cap')} value={security.cap ?? ''} onChange={(v) => patch(security.uid, { cap: v || null })} /></div>
                            </div>
                        ) : null}
                    </Section>
                </Card>

                <Card>
                    <CardHeader title={t('payroll.setup.once')} description={t('payroll.setup.onceHint')}
                        actions={<Button size="sm" variant="secondary" icon={<Plus className="size-4" aria-hidden />}
                            onClick={() => setExtras((c) => [...c, { uid: ++uid, direction: 'earning', label: nameOptions('earning', null)[0]?.value ?? '', amount: '', month: months[0] ?? '', student: null, reason: '' }])}>{t('payroll.setup.onceAdd')}</Button>} />
                    {setup.extras.length === 0 && extras.length === 0 ? <p className="text-[13.5px] text-ink-3">{t('payroll.setup.onceNone')}</p> : null}
                    <div className="flex flex-col gap-3">
                        {extras.map((x, i) => {
                            const set = (p: Partial<NewExtra>) => setExtras((c) => c.map((y) => (y.uid === x.uid ? { ...y, ...p } : y)));
                            return (
                                <div key={x.uid} className="rounded-2xl bg-surface-2 p-4">
                                    <div className="mb-3 flex items-center justify-between gap-2">
                                        <SegmentedControl size="sm" label={t('payroll.adjust.kind')} value={x.direction} onChange={(d) => set({ direction: d, label: nameOptions(d, null)[0]?.value ?? '' })}
                                            options={[{ value: 'earning', label: t('payroll.setup.earning') }, { value: 'deduction', label: t('payroll.setup.deduction') }]} />
                                        <IconButton label={t('common.remove')} icon={<X className="size-4" aria-hidden />} onClick={() => setExtras((c) => c.filter((y) => y.uid !== x.uid))} />
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <Select label={t('payroll.types.name')} value={x.label} onChange={(e) => set({ label: e.target.value })} options={nameOptions(x.direction, x.label || null)} error={errors[`extras.${i}.label`]} />
                                        <MoneyInput label={t('payroll.rule.amount')} value={x.amount} onChange={(v) => set({ amount: v })} error={errors[`extras.${i}.amount`]} />
                                        <Select label={t('payroll.month')} value={x.month} onChange={(e) => set({ month: e.target.value })} options={months.map((m) => ({ value: m, label: monthName(m, locale) }))} error={errors[`extras.${i}.month`]} />
                                        <Combobox label={t('payroll.setup.forStudent')} value={x.student} loader={loader} minChars={0} onChange={(o) => set({ student: o })} error={errors[`extras.${i}.student_id`]} />
                                        <Input label={t('payroll.advance.reason')} value={x.reason} maxLength={255} onChange={(e) => set({ reason: e.target.value })} fieldClassName="lg:col-span-2" />
                                    </div>
                                </div>
                            );
                        })}
                        {setup.extras.length ? (
                            <ul className="divide-y divide-line/60">
                                {setup.extras.map((x) => (
                                    <li key={x.id} className={cn('flex items-center gap-3 py-2.5', removed.includes(x.id) && 'opacity-50 line-through')}>
                                        <div className="min-w-0 flex-1 text-[14px]">{itemName(t, locale, x.direction === 'earning' ? 'bonus' : 'deduction', x.label)}{x.student ? `: ${x.student}` : ''}<span className="block text-[12.5px] text-ink-3">{monthName(x.month, locale)}{x.reason ? ` · ${x.reason}` : ''}</span></div>
                                        <Money value={x.direction === 'earning' ? x.amount : `-${x.amount}`} />
                                        {x.due ? <Badge tone="warning">{t('payroll.setup.unpaid')}</Badge> : null}
                                        {x.locked ? <Badge>{t('payroll.status.posted')}</Badge> : <IconButton label={t('common.remove')} icon={<Trash2 className="size-4" aria-hidden />} onClick={() => setRemoved((c) => (c.includes(x.id) ? c.filter((y) => y !== x.id) : [...c, x.id]))} />}
                                    </li>
                                ))}
                            </ul>
                        ) : null}
                    </div>
                </Card>

                <FormActions className="sm:items-end sm:justify-between">
                    <div className="grid flex-1 grid-cols-2 gap-3 sm:max-w-xl">
                        <DateInput label={t('payroll.rule.from')} value={from} onChange={setFrom} error={errors.effective_from} />
                        <Input label={t('payroll.rule.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} />
                    </div>
                    <Button variant="primary" loading={busy} disabled={anyShare && selected && students.length === 0} onClick={save}>{t('common.save')}</Button>
                </FormActions>
                <p className="text-[12.5px] text-ink-3">{t('payroll.setup.fromHint')}{setup.approved_until ? ` ${t('payroll.setup.approvedUntil', { month: formatDate(setup.approved_until) })}` : ''}</p>
            </div>

            <ExamplePanel profileId={profileId} components={build} from={from} held={held} types={types} />
            {names ? <ItemTypesModal types={types} onClose={() => setNames(false)} /> : null}
        </div>
    );
}

/** A one-off item is paid by the payroll that holds the last day of its month. */
const monthEnd = (m: string) => `${m}-${new Date(Number(m.slice(0, 4)), Number(m.slice(5)), 0).getDate()}`;

/** Months that can still be changed, this month first. */
function openMonths(approvedUntil: string | null): string[] {
    const now = new Date();
    const list = [0, 1, 2, 3, -1, -2].map((d) => { const x = new Date(now.getFullYear(), now.getMonth() + d, 1); return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}`; });
    return list.filter((m) => approvedUntil === null || monthEnd(m) > approvedUntil);
}

function Section({ title, hint, aside, children }: { title?: string; hint?: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <section className="mt-5 border-t border-line/60 pt-5">
            {title ? (
                <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0"><h3 className="text-[15px] font-semibold text-ink">{title}</h3>{hint ? <p className="mt-0.5 text-[13px] text-ink-3">{hint}</p> : null}</div>
                    {aside}
                </div>
            ) : null}
            {children}
        </section>
    );
}

/** Rate rows with "only for" course / programme / branch. The first row is usually "all classes". */
function ScopedRows({ rows, options, patch, drop, err, percent, onAdd }: { rows: Row[]; options: Options; patch: (id: number, p: Partial<Component>) => void; drop: (id: number) => void; err: (id: number) => string | undefined; percent?: boolean; onAdd: () => void }) {
    const { t } = useT();
    return (
        <div className="flex flex-col gap-3">
            {rows.map((r) => {
                const scoped = rows.length > 1 || r.course_id || r.program_id || r.branch_id;
                return (
                    <div key={r.uid} className="flex flex-wrap items-end gap-3">
                        <div className="w-36">
                            {percent ? <PercentInput label={t('payroll.setup.share.percent')} value={r.percent ?? ''} onChange={(v) => patch(r.uid, { percent: v })} error={err(r.uid)} />
                                : <MoneyInput label={t('payroll.rule.amount')} value={r.amount ?? ''} onChange={(v) => patch(r.uid, { amount: v })} error={err(r.uid)} />}
                        </div>
                        {scoped ? (
                            <>
                                <Select label={t('payroll.rule.course')} value={r.course_id ?? ''} onChange={(e) => patch(r.uid, { course_id: e.target.value || null, program_id: null })} options={[{ value: '', label: t('payroll.rule.anyCourse') }, ...options.courses]} fieldClassName="min-w-40 flex-1" />
                                <Select label={t('payroll.rule.program')} value={r.program_id ?? ''} disabled={!!r.course_id} onChange={(e) => patch(r.uid, { program_id: e.target.value || null })} options={[{ value: '', label: t('payroll.rule.anyProgram') }, ...options.programs]} fieldClassName="min-w-40 flex-1" />
                                {options.branches.length > 1 ? <Select label={t('payroll.branch')} value={r.branch_id ?? ''} onChange={(e) => patch(r.uid, { branch_id: e.target.value || null })} options={[{ value: '', label: t('payroll.rule.anyBranch') }, ...options.branches]} fieldClassName="min-w-40 flex-1" /> : null}
                            </>
                        ) : <span className="flex h-11 items-center text-[14px] text-ink-3 lg:h-9">{t('payroll.rule.everywhere')}</span>}
                        {rows.length > 1 ? <IconButton label={t('common.remove')} icon={<X className="size-4" aria-hidden />} onClick={() => drop(r.uid)} /> : null}
                    </div>
                );
            })}
            <div><Button size="sm" variant="ghost" icon={<Plus className="size-4" aria-hidden />} onClick={onAdd}>{t('payroll.setup.otherRate')}</Button></div>
        </div>
    );
}

/** What the typed setup pays, worked out by the server with the payroll's own rules. */
function ExamplePanel({ profileId, components, from, held, types }: { profileId: string; components: Row[]; from: string; held: string; types: ItemType[] }) {
    const { t, locale } = useT();
    const [fee, setFee] = useState('6000');
    const [classes, setClasses] = useState('26');
    const [students, setStudents] = useState('20');
    const [absent, setAbsent] = useState('0');
    const [focus, setFocus] = useState('');
    const [data, setData] = useState<Example | null>(null);
    const [failed, setFailed] = useState(false);
    const list = useMemo(() => components.filter(filled), [components]);
    const shares = list.map((r, i) => ({ r, i })).filter(({ r }) => r.kind === 'fee_share');
    const focused = shares.find(({ r }) => String(r.uid) === focus) ?? shares.find(({ r }) => !r.student_id && !r.course_id && !r.program_id && !r.branch_id) ?? shares[0];
    const has = (...k: string[]) => list.some((r) => k.includes(r.kind));
    const body = JSON.stringify({ components: list.map(({ uid: _u, student: _s, ...c }) => c), effective_from: from,
        sample: { fee: fee || '0', classes: Number(classes) || 0, students: Number(students) || 0, absent: Math.min(28, Number(absent) || 0), focus: focused?.i ?? null } });
    const last = useRef('');

    useEffect(() => {
        if (!from || last.current === body) return;
        const ac = new AbortController();
        const timer = window.setTimeout(() => {
            api.post<Example>(`/payroll/staff/${profileId}/example`, JSON.parse(body), ac.signal)
                .then((r) => { last.current = body; setData(r); setFailed(false); })
                .catch((e: unknown) => { if (!(e instanceof DOMException && e.name === 'AbortError')) setFailed(true); });
        }, 350);
        return () => { window.clearTimeout(timer); ac.abort(); };
    }, [body, from, profileId]);

    const name = (i: Example['items'][number]) => {
        const type = types.find((x) => x.name === i.label);
        return type ? typeName(type, locale) : ['allowance', 'fine'].includes(i.kind) && i.label && !['Monthly fine', 'Allowance'].includes(i.label) ? i.label : itemLabel(t, i.kind);
    };
    const n = (v: string) => formatMoney(v, { symbol: false });
    const cut = (k: string) => ['absence', 'fine', 'deduction', 'clawback', 'retention'].includes(k);
    const who = focused?.r.student ?? t('payroll.ex.aStudent');
    const lead = focused ? t('payroll.ex.pays', { who, fee: formatMoney(fee || 0) }) : t('payroll.ex.month');
    const plus = data?.items.filter((i) => !cut(i.kind)) ?? [];
    const minus = data?.items.filter((i) => cut(i.kind)) ?? [];

    return (
        <Card className="xl:sticky xl:top-20" aria-live="polite">
            <CardHeader title={t('payroll.ex.title')} description={t('payroll.ex.hint')} />
            <div className="mb-4 grid grid-cols-2 gap-3">
                {focused ? <MoneyInput label={t('payroll.ex.fee')} value={fee} onChange={setFee} /> : null}
                {has('per_class', 'per_hour') ? <Input type="number" dir="ltr" min={0} max={400} label={t('payroll.ex.classes')} value={classes} onChange={(e) => setClasses(e.target.value)} /> : null}
                {has('per_student') ? <Input type="number" dir="ltr" min={0} max={1000} label={t('payroll.ex.students')} value={students} onChange={(e) => setStudents(e.target.value)} /> : null}
                {has('absence_deduction') ? <Input type="number" dir="ltr" min={0} max={28} label={t('payroll.ex.absent')} value={absent} onChange={(e) => setAbsent(e.target.value)} /> : null}
                {shares.length > 1 ? <Select label={t('payroll.ex.which')} value={String(focused?.r.uid ?? '')} onChange={(e) => setFocus(e.target.value)} fieldClassName="col-span-2"
                    options={shares.map(({ r }, k) => ({ value: String(r.uid), label: `${Number(r.percent)}% · ${r.student ?? (r.course_id || r.program_id || r.branch_id ? `${t('payroll.setup.rate')} ${k + 1}` : t('payroll.rule.everywhere'))}` }))} /> : null}
            </div>
            {data?.warnings.map((w) => <p key={w} role="alert" className="mb-3 rounded-[14px] bg-danger-soft px-3.5 py-2.5 text-[13.5px] text-danger">{w}</p>)}
            {failed ? <p className="text-[13px] text-ink-3">{t('payroll.ex.wait')}</p> : !data || data.items.length === 0 ? <p className="text-[13.5px] text-ink-3">{t('payroll.ex.empty')}</p> : (
                <>
                    <p className="rounded-[14px] bg-surface-2 px-3.5 py-3 text-[14.5px] leading-relaxed text-ink">
                        <bdi>{lead}</bdi>: {plus.map((i, k) => <span key={k}>{k ? ' + ' : ''}<bdi>{name(i)}</bdi> <span className="ltr-iso tabular-nums">{n(i.amount)}</span></span>)}
                        {minus.map((i, k) => <span key={k}> − <bdi>{name(i)}</bdi> <span className="ltr-iso tabular-nums">{n(i.amount)}</span></span>)} = <strong className={Number(data.net) < 0 ? 'text-danger' : undefined}>{Number(data.net) < 0 ? t('payroll.ex.owes', { net: formatMoney(data.net.replace('-', '')) }) : t('payroll.ex.gets', { net: formatMoney(data.net) })}</strong>
                    </p>
                    <ul className="mt-3 divide-y divide-line/60 text-[14px]">
                        {data.items.map((i, k) => (
                            <li key={k} className="flex items-start justify-between gap-3 py-2">
                                <span className="min-w-0">{name(i)}{i.how ? <span className="block text-[12.5px] text-ink-3">{i.how}</span> : null}</span>
                                <Money value={cut(i.kind) ? `-${i.amount}` : i.amount} />
                            </li>
                        ))}
                        <li className="flex items-baseline justify-between gap-3 py-2 font-semibold"><span>{t('payroll.line.net')}</span><Money value={data.net} strong /></li>
                    </ul>
                    {data.alone ? <p className="mt-1 text-[12.5px] text-ink-3">{t('payroll.ex.alone')}</p> : null}
                </>
            )}
            <p className="mt-3 border-t border-line/60 pt-3 text-[13px] text-ink-3">{t('payroll.security.held')}: <Money value={held} /></p>
        </Card>
    );
}
