import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Bell, CalendarDays, CheckCircle2, School, UserPlus } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, SegmentedControl, Select, buttonClass } from '@/components/ui';
import { Money } from '@/components/billing/parts';
import { HeatStrip, PromiseModal, RemindModal, Ring, SheetMenu, StudentCard } from '@/components/collections/parts';
import type { Admission, ClassRow, DayCell, DeskCan, DeskRow, Group, GroupKind, Paged } from '@/components/collections/types';
import { FilterBar, type FilterDef } from '@/components/datalist';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Totals {
    remaining: string; due_today: string; overdue: string; students: number; invoices: number; promised_amount: string; promised_students: number;
    collected: { amount: string; receipts: number; mine: string };
}
interface Filters { group: GroupKind; key: string | null; view: 'all' | 'today' | 'overdue'; scope: 'open' | 'promised'; q: string; sort: 'oldest' | 'amount' | 'name'; only: Record<string, string> }
interface Props {
    today: string; all_branches: boolean; filters: Filters; totals: Totals; shown: { amount: string; students: number }; choices: Record<GroupKind, { value: string; label: string }[]>; groups: Group[]; rows: Paged<DeskRow>;
    classes: ClassRow[]; admissions: { count: number; rows: Admission[] }; strip: DayCell[]; can: DeskCan; channels: { messaging: boolean };
}

export default function Desk({ today, all_branches, filters, totals, shown, choices, groups, rows, classes, admissions, strip, can, channels }: Props) {
    const { t } = useT();
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [remind, setRemind] = useState<DeskRow[] | null>(null);
    const [promise, setPromise] = useState<DeskRow | null>(null);
    const onlyKey = JSON.stringify(filters.only);
    const [allClasses, setAllClasses] = useState(false);

    const go = (patch: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, ...patch };
        const query: Record<string, string | number> = { group: next.group, view: next.view, scope: next.scope, sort: next.sort };
        if (next.key) query.key = next.key;
        if (next.q) query.q = next.q;
        Object.entries(next.only).forEach(([k, v]) => { if (v) query[`filter[${k}]`] = v; });
        if (patch.page && patch.page > 1) query.page = patch.page;
        router.get('/collections', query, { preserveState: true, preserveScroll: true, replace: true, only: ['filters', 'groups', 'rows', 'totals', 'shown'] });
    };
    useEffect(() => { setSelected(new Set()); }, [filters.group, filters.key, filters.view, filters.scope, filters.q, onlyKey, rows.meta.current_page]);

    const status = filters.scope === 'promised' ? 'promised' : filters.view === 'all' ? '' : filters.view;
    const values: Record<string, string> = { ...filters.only, ...(filters.q ? { q: filters.q } : {}), ...(status ? { status } : {}) };
    const applyFilters = ({ q = '', status: s = '', ...only }: Record<string, string>) =>
        go({ q, only, key: q === filters.q && JSON.stringify(only) === onlyKey ? filters.key : null, scope: s === 'promised' ? 'promised' : 'open', view: s === 'today' || s === 'overdue' ? s : 'all' });

    const collected = Number(totals.collected.amount);
    const remaining = Number(totals.remaining);
    const expected = collected + remaining;
    const pct = expected > 0 ? (collected / expected) * 100 : 100;
    const picked = rows.data.filter((r) => selected.has(r.student_id));
    const allOnPage = rows.data.length > 0 && picked.length === rows.data.length;
    const groupOptions: Array<{ value: GroupKind; label: string }> = [
        { value: 'teacher', label: t('collections.group.teacher') }, { value: 'room', label: t('collections.group.room') },
        { value: 'slot', label: t('collections.group.slot') }, { value: 'program', label: t('collections.group.program') },
        ...(all_branches ? [{ value: 'branch' as GroupKind, label: t('collections.group.branch') }] : []),
    ];
    const defs: FilterDef[] = [
        { key: 'q', label: t('collections.search'), type: 'text' },
        { key: 'status', label: t('reporting.rem.status'), type: 'select', options: [{ value: 'today', label: t('collections.view.today') }, { value: 'overdue', label: t('collections.view.overdue') },
            { value: 'promised', label: `${t('collections.view.promised')}${totals.promised_students ? ` (${totals.promised_students})` : ''}` }] },
        ...groupOptions.map((g): FilterDef => ({ key: g.value, label: g.label, type: 'multiselect', options: choices[g.value] })),
    ];
    const toggle = (id: string, on: boolean) => setSelected((s) => { const n = new Set(s); if (on) n.add(id); else n.delete(id); return n; });
    const groupLabel = (g: Group) => (g.label || t('collections.group.none')) + (all_branches && g.branch && filters.group !== 'branch' && (filters.group === 'room' || filters.group === 'slot') ? ` · ${g.branch}` : '');

    return (
        <AppLayout title={t('collections.title')} subtitle={`${formatDate(today)} · ${t('collections.subtitle')}`}
            actions={<>
                <Link href="/collections/upcoming" className={buttonClass('secondary', 'md')}><CalendarDays className="size-4" aria-hidden />{t('collections.upcoming')}</Link>
                <SheetMenu group={filters.group} keyValue={filters.key} only={filters.only} />
            </>}>

            <Card className="mb-5 !p-4 sm:!p-5">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6">
                    <div className="flex items-center gap-4">
                        <Ring pct={pct} />
                    </div>
                    <dl className="grid flex-1 grid-cols-2 gap-x-4 gap-y-3 lg:grid-cols-4">
                        <Figure label={t('collections.expected')} value={<Money value={expected} />} />
                        <Figure label={t('collections.collected')} value={<Money value={totals.collected.amount} />} tone="success"
                            hint={`${t('collections.receipts', { n: totals.collected.receipts })} · ${t('collections.mine', { amount: formatNumber(Number(totals.collected.mine)) })}`} />
                        <Figure label={t('collections.remaining')} value={<Money value={totals.remaining} />} tone="danger" hint={t('collections.students', { n: totals.students })} />
                        <Figure label={`${t('collections.dueToday')} / ${t('collections.overdue')}`} value={<><Money value={totals.due_today} /> <span className="text-ink-3">/</span> <Money value={totals.overdue} /></>} />
                    </dl>
                </div>
            </Card>

            <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="min-w-0 space-y-4">
                    <Card flush className="px-4 py-4 sm:px-6">
                        <FilterBar id="collections" values={values} filters={defs} searchKey="q" searchPlaceholder={t('collections.search')} quickKey="status" onChange={applyFilters} />
                    </Card>
                    <div className="flex flex-col gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="overflow-x-auto max-w-full"><SegmentedControl label={t('collections.group.by')} value={filters.group} options={groupOptions} onChange={(g) => go({ group: g, key: null })} /></div>
                            <Select label={t('collections.sort')} hideLabel value={filters.sort} fieldClassName="w-44 max-sm:w-full" onChange={(e) => go({ sort: e.target.value as Filters['sort'] })}
                                options={(['oldest', 'amount', 'name'] as const).map((v) => ({ value: v, label: t(`collections.sort.${v}`) }))} />
                        </div>
                    </div>

                    <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1" role="list" aria-label={t('collections.group.by')}>
                        <GroupChip on={!filters.key} onClick={() => go({ key: null })} label={t('collections.group.all')} amount={shown.amount} students={shown.students} />
                        {groups.map((g) => <GroupChip key={g.key} on={filters.key === g.key} onClick={() => go({ key: g.key })} label={groupLabel(g)} amount={g.amount} students={g.students} />)}
                    </div>

                    {rows.data.length > 0 ? (
                        <label className="flex min-h-9 cursor-pointer items-center gap-3 px-1 text-[14px] text-ink-2">
                            <input type="checkbox" className="size-5" checked={allOnPage} onChange={(e) => setSelected(e.target.checked ? new Set(rows.data.map((r) => r.student_id)) : new Set())} />
                            {t('collections.selectAll')}
                            <span className="ms-auto text-[12px] text-ink-3">{t('collections.rowsOf', { from: rows.meta.from ?? 0, to: rows.meta.to ?? 0, total: rows.meta.total })}</span>
                        </label>
                    ) : null}

                    <div className="space-y-3" data-testid="desk-list">
                        {rows.data.map((r) => (
                            <StudentCard key={r.student_id} row={r} can={can} selected={selected.has(r.student_id)} onSelect={can.remind ? (on) => toggle(r.student_id, on) : undefined}
                                onRemind={(x) => setRemind([x])} onPromise={setPromise} showTeacher={filters.group !== 'teacher' || !filters.key} />
                        ))}
                        {rows.data.length === 0 ? (
                            <Card><EmptyState icon={CheckCircle2} title={t('collections.empty')} description={filters.scope === 'promised' ? t('collections.emptyPromised') : t('collections.emptyHint')} /></Card>
                        ) : null}
                    </div>

                    {rows.meta.last_page > 1 ? (
                        <div className="flex items-center justify-between gap-2">
                            <Button disabled={rows.meta.current_page <= 1} onClick={() => go({ page: rows.meta.current_page - 1 })}>{t('collections.prev')}</Button>
                            <span className="text-[13px] text-ink-3 tabular-nums">{rows.meta.current_page} / {rows.meta.last_page}</span>
                            <Button disabled={rows.meta.current_page >= rows.meta.last_page} onClick={() => go({ page: rows.meta.current_page + 1 })}>{t('collections.next')}</Button>
                        </div>
                    ) : null}
                </div>

                <aside className="min-w-0 space-y-5">
                    <Card>
                        <CardHeader icon={<UserPlus className="size-5" aria-hidden />} title={t('collections.admissions')} description={t('collections.admissions.hint')} />
                        {admissions.rows.length === 0 ? <p className="text-[14px] text-ink-3">{t('collections.admissions.none')}</p> : (
                            <ul className="divide-y divide-line/60">
                                {admissions.rows.map((a) => (
                                    <li key={a.student_id} className="flex items-center gap-3 py-2.5">
                                        <div className="min-w-0 flex-1">
                                            <Link href={`/billing/students/${a.student_id}/statement`} className="block truncate text-[15px] font-medium text-ink hover:underline">{a.name}</Link>
                                            <p className="text-[12px] text-ink-3">{t('collections.admissions.since', { n: a.days_since })} · <span className={a.overdue ? 'text-danger' : ''}>{t('collections.admissions.due', { date: formatDate(a.due_date) })}</span></p>
                                        </div>
                                        <div className="text-end"><Money value={a.amount} strong />
                                            {can.collect ? <Link href={`/payments/collect?student=${a.student_id}`} className="block text-[12px] font-medium text-accent hover:underline">{t('collections.collect')}</Link> : null}
                                        </div>
                                    </li>
                                ))}
                                {admissions.count > admissions.rows.length ? <li className="pt-2 text-[12px] text-ink-3">{t('collections.admissions.more', { n: admissions.count - admissions.rows.length })}</li> : null}
                            </ul>
                        )}
                    </Card>

                    <Card>
                        <CardHeader icon={<School className="size-5" aria-hidden />} title={t('collections.classes')} description={t('collections.classes.hint')} />
                        {classes.length === 0 ? <p className="text-[14px] text-ink-3">{t('collections.classes.none')}</p> : (
                            <ul className="space-y-2.5">
                                {(allClasses ? classes : classes.slice(0, 5)).map((c) => (
                                    <li key={`${c.room_id}-${c.starts_at}`} className="rounded-[14px] bg-surface-2 p-3">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="ltr-iso text-[14px] font-semibold text-ink">{c.starts_at}-{c.ends_at}</p>
                                            <Badge tone={c.free === 0 ? 'danger' : c.free <= 2 ? 'warning' : 'success'}>{c.free === 0 ? t('collections.classes.full') : t('collections.classes.free', { n: c.free })}</Badge>
                                        </div>
                                        <p className="text-[14px] text-ink">{c.room}{all_branches ? <span className="text-ink-3"> · {c.branch}</span> : null} <span className="text-ink-3">· {t('collections.classes.students', { n: c.students })}</span></p>
                                        <p className="truncate text-[12px] text-ink-3">{c.teachers}{c.courses ? ` · ${c.courses}` : ''}</p>
                                        {c.starting || c.ending ? <p className="mt-1 flex gap-1.5">{c.starting ? <Badge tone="accent">{t('collections.classes.starting', { n: c.starting })}</Badge> : null}{c.ending ? <Badge tone="info">{t('collections.classes.ending', { n: c.ending })}</Badge> : null}</p> : null}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {classes.length > 5 ? <Button variant="ghost" block className="mt-2" onClick={() => setAllClasses((v) => !v)}>{allClasses ? t('collections.clear') : t('collections.admissions.more', { n: classes.length - 5 })}</Button> : null}
                    </Card>

                    <Card>
                        <CardHeader icon={<CalendarDays className="size-5" aria-hidden />} title={t('collections.strip')} actions={<Link href="/collections/upcoming" className="text-[13px] font-medium text-accent hover:underline">{t('collections.strip.open')}</Link>} />
                        <HeatStrip days={strip} compact onPick={(d) => router.get('/collections/upcoming', { date: d })} />
                    </Card>
                </aside>
            </div>

            {can.remind && channels.messaging && picked.length > 0 ? (
                <div className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 px-4 py-3 backdrop-blur" style={{ paddingBottom: 'max(0.75rem, env(safe-area-inset-bottom))' }}>
                    <div className="mx-auto flex max-w-5xl items-center gap-3">
                        <p className="min-w-0 flex-1 truncate text-[15px] font-medium text-ink">{t('collections.selected', { n: picked.length })}</p>
                        <Button variant="ghost" onClick={() => setSelected(new Set())}>{t('collections.clear')}</Button>
                        <Button variant="primary" icon={<Bell className="size-4" aria-hidden />} onClick={() => setRemind(picked)}>{t('collections.remindSelected')}</Button>
                    </div>
                </div>
            ) : null}
            {picked.length > 0 ? <div className="h-20" aria-hidden /> : null}

            <RemindModal rows={remind ?? []} open={remind !== null} onClose={() => setRemind(null)} onDone={() => setSelected(new Set())} />
            <PromiseModal key={promise?.student_id} row={promise} open={promise !== null} onClose={() => setPromise(null)} />
        </AppLayout>
    );
}

function Figure({ label, value, hint, tone }: { label: string; value: React.ReactNode; hint?: string; tone?: 'success' | 'danger' }) {
    return (
        <div className="min-w-0">
            <dt className="text-[12px] text-ink-3">{label}</dt>
            <dd className={cn('text-[19px] leading-tight font-semibold text-ink', tone === 'success' && 'text-success', tone === 'danger' && 'text-danger')}>{value}</dd>
            {hint ? <p className="mt-0.5 text-[11.5px] text-ink-3">{hint}</p> : null}
        </div>
    );
}

function GroupChip({ on, onClick, label, amount, students }: { on: boolean; onClick: () => void; label: string; amount: string; students: number }) {
    const { t } = useT();
    return (
        <button type="button" role="listitem" onClick={onClick} aria-pressed={on}
            className={cn('flex min-h-[3.75rem] min-w-32 shrink-0 flex-col justify-center rounded-[14px] px-3.5 py-2 text-start transition', on ? 'bg-accent-solid text-white' : 'bg-surface text-ink shadow-[var(--shadow-sm)] hover:bg-hover')}>
            <span className="max-w-44 truncate text-[14px] font-semibold">{label}</span>
            <span className={cn('text-[12px] tabular-nums', on ? 'text-white/85' : 'text-ink-3')}>
                <span className="ltr-iso">{formatNumber(Number(amount))}</span> · {students === 1 ? t('collections.student1') : t('collections.students', { n: students })}
            </span>
        </button>
    );
}
