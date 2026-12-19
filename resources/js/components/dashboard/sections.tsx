import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Phone, Sparkles } from 'lucide-react';
import { Badge, Card, CardHeader, EmptyState, SegmentedControl, Skeleton } from '@/components/ui';
import { formatMoney, formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { api } from '@/lib/http';
import { ChartCard } from '@/components/dashboard/ChartCard';
import { AreaChart } from '@/components/dashboard/charts/AreaChart';
import { BarChart } from '@/components/dashboard/charts/BarChart';
import { DonutChart, type Slice } from '@/components/dashboard/charts/DonutChart';
import { HBarChart } from '@/components/dashboard/charts/HBarChart';
import { HeatMap } from '@/components/dashboard/charts/HeatMap';
import type { ChartTone } from '@/components/dashboard/charts/palette';
import { compactMoney, dayShort, monthShort, pct } from '@/components/dashboard/format';
import type { BranchRow, ClassRow, DashboardData, DueRow, MethodRow } from '@/components/dashboard/types';
import { useEffect } from 'react';

const num = (v: string | number | undefined) => Number(v ?? 0);
const monthStart = (today: string) => `${today.slice(0, 8)}01`;
const rq = (key: string, filter: Record<string, string>) => `/reports/${key}?${new URLSearchParams(Object.entries(filter).map(([k, v]) => [`filter[${k}]`, v])).toString()}`;

const STATUS_TONE: Record<string, ChartTone> = { active: 'success', applicant: 'info', completed: 'accent', frozen: 'warning', dropped: 'danger', transferred: 'neutral', expelled: 'danger' };
const METHOD_TONE: Record<string, ChartTone> = { cash: 'success', bank: 'accent', cheque: 'info', jazzcash: 'warning', easypaisa: 'danger', card: 'neutral' };

export function useMethodLabel() {
    const { t } = useT();
    return (m: string) => {
        const key = `dashboard.method.${m}` as const;
        return ['cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card'].includes(m) ? t(key as 'dashboard.method.cash') : m;
    };
}

// ------------------------------------------------------------------ charts and lists

export function AdmissionsTrend({ data }: { data: NonNullable<DashboardData['admissions']> }) {
    const { t } = useT();
    const [range, setRange] = useState<'12m' | '30d'>('12m');
    const months = range === '12m';
    const labels = months ? data.months.map((m) => monthShort(m.month)) : data.days.map((d) => dayShort(d.date));
    const values = months ? data.months.map((m) => m.n) : data.days.map((d) => d.n);
    return (
        <ChartCard
            title={t('dashboard.admissions.title')}
            description={t('dashboard.admissions.subtitle')}
            href="/reports/admissions"
            actions={<SegmentedControl size="sm" label={t('dashboard.range')} value={range} onChange={setRange} options={[{ value: '12m', label: t('dashboard.range.12m') }, { value: '30d', label: t('dashboard.range.30d') }]} />}
        >
            <AreaChart labels={labels} labelEvery={months ? 1 : 5} label={t('dashboard.admissions.title')} series={[{ key: 'n', label: t('dashboard.admissions.series'), values, tone: 'accent' }]} format={(n) => formatNumber(n)} />
        </ChartCard>
    );
}

export function FeesChart({ months, href }: { months: NonNullable<DashboardData['fees']>['months']; href?: string }) {
    const { t } = useT();
    return (
        <ChartCard title={t('dashboard.fees.title')} description={t('dashboard.fees.subtitle')} href={href ?? '/reports/fee-collection'}>
            <BarChart
                labels={months.map((m) => monthShort(m.month))}
                label={t('dashboard.fees.title')}
                format={(n) => compactMoney(n)}
                series={[
                    { key: 'due', label: t('dashboard.fees.due'), values: months.map((m) => num(m.due)), tone: 'accent' },
                    { key: 'collected', label: t('dashboard.fees.collected'), values: months.map((m) => num(m.collected)), tone: 'success' },
                ]}
            />
            <Legend items={[{ label: t('dashboard.fees.due'), tone: 'accent' }, { label: t('dashboard.fees.collected'), tone: 'success' }]} />
        </ChartCard>
    );
}

function Legend({ items }: { items: { label: string; tone: ChartTone }[] }) {
    const dot: Record<ChartTone, string> = { accent: 'bg-accent-solid', success: 'bg-success-solid', warning: 'bg-warning-solid', danger: 'bg-danger-solid', info: 'bg-info', neutral: 'bg-ink-3' };
    return (
        <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[12px] text-ink-3">
            {items.map((i) => (
                <span key={i.label} className="inline-flex items-center gap-1.5">
                    <span className={`size-2.5 rounded-full ${dot[i.tone]}`} aria-hidden />
                    {i.label}
                </span>
            ))}
        </p>
    );
}

export function AgeingCard({ buckets, total }: { buckets: NonNullable<DashboardData['ageing']>; total?: string }) {
    const { t } = useT();
    const tone = (k: string): ChartTone => (k === 'current' ? 'success' : k === '1-30' ? 'accent' : k === '31-60' ? 'warning' : 'danger');
    return (
        <ChartCard title={t('dashboard.ageing.title')} description={total ? `${t('dashboard.ageing.receivable')}: ${compactMoney(total)}` : undefined} href="/reports/defaulters">
            <HBarChart
                label={t('dashboard.ageing.title')}
                rows={buckets.map((b) => ({
                    key: b.key,
                    label: b.key === 'current' ? t('dashboard.ageing.current') : t('dashboard.ageing.days', { range: b.key }),
                    value: num(b.amount),
                    display: `${compactMoney(b.amount)} · ${formatNumber(b.n)}`,
                    tone: tone(b.key),
                    href: b.key === 'current' ? undefined : rq('defaulters', { bucket: b.key }),
                }))}
            />
        </ChartCard>
    );
}

export function MethodCard({ rows, title }: { rows: MethodRow[]; title: string }) {
    const { t } = useT();
    const label = useMethodLabel();
    const total = rows.reduce((a, r) => a + num(r.amount), 0);
    return (
        <ChartCard title={title} href="/reports/fee-collection">
            {rows.length === 0 ? (
                <p className="py-8 text-center text-[13px] text-ink-3">{t('dashboard.collection.none')}</p>
            ) : (
                <DonutChart
                    label={title}
                    center={compactMoney(total)}
                    centerCaption={t('dashboard.collection.total')}
                    slices={rows.map<Slice>((r) => ({ key: r.method, label: label(r.method), value: num(r.amount), tone: METHOD_TONE[r.method], display: compactMoney(r.amount) }))}
                />
            )}
        </ChartCard>
    );
}

export function StudentsStatusCard({ s }: { s: NonNullable<DashboardData['students']> }) {
    const { t, locale } = useT();
    return (
        <ChartCard title={t('dashboard.students.status')} href="/students">
            <DonutChart
                label={t('dashboard.students.status')}
                centerCaption={t('dashboard.students.total')}
                slices={Object.entries(s.status).map<Slice>(([code, n]) => ({ key: code, label: s.status_labels[code]?.[locale] ?? code, value: n, tone: STATUS_TONE[code] ?? 'neutral' }))}
            />
        </ChartCard>
    );
}

export function GenderAgeCard({ s }: { s: NonNullable<DashboardData['students']> }) {
    const { t } = useT();
    const order = ['u15', '15-17', '18-24', '25-34', '35+', 'unknown'];
    const ages = order.filter((k) => (s.age[k] ?? 0) > 0);
    const gender = (g: string) => (g === 'male' ? t('dashboard.gender.male') : g === 'female' ? t('dashboard.gender.female') : t('dashboard.gender.other'));
    return (
        <ChartCard title={t('dashboard.students.demographics')}>
            <DonutChart label={t('dashboard.students.gender')} size={120} slices={Object.entries(s.gender).map<Slice>(([g, n]) => ({ key: g, label: gender(g), value: n, tone: g === 'male' ? 'accent' : g === 'female' ? 'warning' : 'neutral' }))} />
            <p className="mt-5 mb-2 text-[12px] font-semibold tracking-wide text-ink-3 uppercase">{t('dashboard.students.age')}</p>
            <HBarChart label={t('dashboard.students.age')} tone="info" rows={ages.map((k) => ({ key: k, label: k === 'u15' ? t('dashboard.age.under15') : k === 'unknown' ? t('dashboard.age.unknown') : k, value: s.age[k] ?? 0 }))} />
        </ChartCard>
    );
}

export function DistrictCard({ s }: { s: NonNullable<DashboardData['students']> }) {
    const { t, locale } = useT();
    return (
        <ChartCard title={t('dashboard.students.district')} description={t('dashboard.students.districtHint')}>
            <HBarChart label={t('dashboard.students.district')} empty={t('dashboard.noData')} rows={s.district.map((d) => ({ key: d.id ?? d.name, label: locale === 'ur' ? d.name_ur : d.name, value: d.n }))} />
        </ChartCard>
    );
}

export function TopCard({ title, rows }: { title: string; rows: { id: string; name: string; name_ur: string; n: number }[] }) {
    const { t, locale } = useT();
    return (
        <ChartCard title={title} description={t('dashboard.top.period')}>
            <HBarChart label={title} tone="success" empty={t('dashboard.noData')} rows={rows.map((r) => ({ key: r.id, label: locale === 'ur' ? r.name_ur : r.name, value: r.n }))} />
        </ChartCard>
    );
}

export function NewReturningCard({ nr }: { nr: NonNullable<DashboardData['new_returning']> }) {
    const { t } = useT();
    const total = nr.new_year + nr.returning_year;
    return (
        <ChartCard title={t('dashboard.nr.title')} description={t('dashboard.nr.subtitle')}>
            <DonutChart
                label={t('dashboard.nr.title')}
                size={120}
                centerCaption={`${pct(nr.returning_year, total)}% ${t('dashboard.nr.returning')}`}
                slices={[
                    { key: 'new', label: t('dashboard.nr.new'), value: nr.new_year, tone: 'accent' },
                    { key: 'ret', label: t('dashboard.nr.returning'), value: nr.returning_year, tone: 'success' },
                ]}
            />
            <p className="mt-3 text-[12px] text-ink-3">
                {t('dashboard.nr.month', { new: nr.new_month, returning: nr.returning_month })}
            </p>
        </ChartCard>
    );
}

export function OccupancyCard({ occ }: { occ: NonNullable<DashboardData['occupancy']> }) {
    const { t } = useT();
    const rows = occ.rooms.map((r) => ({ key: r.id, label: r.name, sub: r.branch, capacity: r.capacity, cells: occ.slots.map((s) => r.cells[s.label] ?? 0) }));
    return (
        <ChartCard title={t('dashboard.occupancy.title')} description={t('dashboard.occupancy.subtitle')} href="/reports/occupancy" className="lg:col-span-2">
            {rows.length === 0 ? (
                <p className="py-8 text-center text-[13px] text-ink-3">{t('dashboard.noData')}</p>
            ) : (
                <>
                    <HeatMap columns={occ.slots.map((s) => s.label)} rows={rows} label={t('dashboard.occupancy.title')} describe={(r, c, used) => t('dashboard.occupancy.cell', { room: r.label, slot: c, used, capacity: r.capacity })} />
                    <p className="mt-3 flex items-center gap-2 text-[12px] text-ink-3">
                        <span>{t('dashboard.occupancy.empty')}</span>
                        <span className="h-2.5 w-24 rounded-full bg-gradient-to-r from-accent-solid/20 to-accent-solid" aria-hidden />
                        <span>{t('dashboard.occupancy.full')}</span>
                    </p>
                </>
            )}
        </ChartCard>
    );
}

export function UpcomingCard({ up }: { up: NonNullable<DashboardData['upcoming']> }) {
    const { t, locale } = useT();
    return (
        <ChartCard title={t('dashboard.upcoming.title')} description={t('dashboard.upcoming.subtitle', { n: up.total })}>
            {up.items.length === 0 ? (
                <p className="py-8 text-center text-[13px] text-ink-3">{t('dashboard.upcoming.none')}</p>
            ) : (
                <ul className="divide-y divide-line">
                    {up.items.map((u, i) => (
                        <li key={i} className="flex items-center gap-3 py-2.5">
                            <div className="grid w-12 shrink-0 place-items-center rounded-xl bg-accent-soft py-1 text-accent">
                                <span className="text-[16px] leading-none font-semibold tabular-nums">{dayShort(u.starts_on)}</span>
                                <span className="text-[10px] uppercase">{monthShort(u.starts_on)}</span>
                            </div>
                            <div className="min-w-0 flex-1">
                                <Link href={`/students/${u.student_id}`} className="block truncate text-[14px] font-medium text-ink hover:text-accent">{u.student}</Link>
                                <p className="truncate text-[12px] text-ink-3">{locale === 'ur' ? u.course_ur : u.course}{u.slot ? ` · ${u.slot}` : ''}</p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </ChartCard>
    );
}

export function DuesCard({ rows, title }: { rows: DueRow[]; title: string }) {
    const { t } = useT();
    return (
        <ChartCard title={title} description={t('dashboard.dues.subtitle')} href="/reports/defaulters">
            {rows.length === 0 ? (
                <p className="py-8 text-center text-[13px] text-ink-3">{t('dashboard.dues.none')}</p>
            ) : (
                <ul className="divide-y divide-line">
                    {rows.map((r) => (
                        <li key={r.id} className="flex items-center gap-3 py-2.5">
                            <div className="min-w-0 flex-1">
                                <Link href={`/students/${r.student_id}`} className="block truncate text-[14px] font-medium text-ink hover:text-accent">{r.student}</Link>
                                <p className="truncate text-[12px] text-ink-3">{r.number} · {t('dashboard.dues.days', { n: r.days })}</p>
                            </div>
                            <div className="text-end">
                                <p className="text-[14px] font-semibold text-danger tabular-nums">{formatMoney(r.balance)}</p>
                                {r.phone ? (
                                    <a href={`tel:${r.phone}`} className="inline-flex items-center gap-1 text-[12px] text-accent" dir="ltr">
                                        <Phone className="size-3" aria-hidden />
                                        {r.phone}
                                    </a>
                                ) : null}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </ChartCard>
    );
}

export function ClassesCard({ rows, title, description }: { rows: ClassRow[]; title: string; description?: string }) {
    const { t, locale } = useT();
    return (
        <ChartCard title={title} description={description}>
            {rows.length === 0 ? (
                <EmptyState title={t('dashboard.classes.none')} />
            ) : (
                <ul className="divide-y divide-line">
                    {rows.map((c, i) => (
                        <li key={i} className="flex items-start gap-3 py-3">
                            <div className="w-24 shrink-0 text-[13px] font-semibold text-accent tabular-nums" dir="ltr">{c.starts_at && c.ends_at ? `${c.starts_at}–${c.ends_at}` : (c.slot ?? '—')}</div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-[14px] font-medium text-ink">{locale === 'ur' ? c.course_ur : c.course}</p>
                                <p className="truncate text-[12px] text-ink-3">{[c.room, c.sample.join(', ')].filter(Boolean).join(' · ')}</p>
                            </div>
                            <Badge tone="accent">{t('dashboard.classes.students', { n: c.students })}</Badge>
                        </li>
                    ))}
                </ul>
            )}
        </ChartCard>
    );
}

export function BranchTable({ rows }: { rows: BranchRow[] }) {
    const { t } = useT();
    const totals = rows.reduce((a, r) => ({ active: a.active + r.active, admitted: a.admitted + r.admitted, due: a.due + num(r.due), collected: a.collected + num(r.collected), overdue: a.overdue + num(r.overdue) }), { active: 0, admitted: 0, due: 0, collected: 0, overdue: 0 });
    const th = 'px-3 py-2 text-start text-[12px] font-semibold text-ink-3';
    const td = 'px-3 py-2.5 text-[14px] tabular-nums';
    return (
        <ChartCard title={t('dashboard.branches.title')} description={t('dashboard.branches.subtitle')} href="/reports/branch-comparison" className="lg:col-span-2">
            <div className="-mx-2 overflow-x-auto">
                <table className="w-full min-w-[640px] border-collapse">
                    <thead>
                        <tr className="border-b border-line">
                            <th className={th}>{t('dashboard.branches.branch')}</th>
                            <th className={th}>{t('dashboard.branches.active')}</th>
                            <th className={th}>{t('dashboard.branches.admitted')}</th>
                            <th className={th}>{t('dashboard.fees.due')}</th>
                            <th className={th}>{t('dashboard.fees.collected')}</th>
                            <th className={th}>{t('dashboard.branches.rate')}</th>
                            <th className={th}>{t('dashboard.branches.overdue')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.id} className="border-b border-line last:border-0">
                                <td className={`${td} font-medium`}>{r.name}</td>
                                <td className={td}>{formatNumber(r.active)}</td>
                                <td className={td}>{formatNumber(r.admitted)}</td>
                                <td className={td}>{compactMoney(r.due)}</td>
                                <td className={td}>{compactMoney(r.collected)}</td>
                                <td className={td}>{formatNumber(pct(num(r.collected), num(r.due)))}%</td>
                                <td className={`${td} text-danger`}>{compactMoney(r.overdue)}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr className="border-t border-line-strong font-semibold">
                            <td className={td}>{t('dashboard.total')}</td>
                            <td className={td}>{formatNumber(totals.active)}</td>
                            <td className={td}>{formatNumber(totals.admitted)}</td>
                            <td className={td}>{compactMoney(totals.due)}</td>
                            <td className={td}>{compactMoney(totals.collected)}</td>
                            <td className={td}>{formatNumber(pct(totals.collected, totals.due))}%</td>
                            <td className={`${td} text-danger`}>{compactMoney(totals.overdue)}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </ChartCard>
    );
}

/** Optional AI card: the server only sets `ai` when the messaging module provides an enabled insight writer. Lines load lazily. */
export function AiInsightsCard() {
    const { t } = useT();
    const [lines, setLines] = useState<string[] | null>(null);
    useEffect(() => {
        let live = true;
        api.get<{ lines: string[] }>('/dashboard/insights').then((r) => live && setLines(r.lines)).catch(() => live && setLines([]));
        return () => {
            live = false;
        };
    }, []);
    if (lines !== null && lines.length === 0) return null;
    return (
        <Card className="lg:col-span-2" data-testid="ai-insights">
            <CardHeader title={t('dashboard.ai.title')} description={t('dashboard.ai.subtitle')} icon={<Sparkles className="size-4" aria-hidden />} />
            {lines === null ? <Skeleton className="h-16 w-full" /> : <ul className="list-disc space-y-1.5 ps-5 text-[14px] text-ink-2">{lines.map((l, i) => <li key={i}>{l}</li>)}</ul>}
        </Card>
    );
}

export { monthStart, rq, num };
