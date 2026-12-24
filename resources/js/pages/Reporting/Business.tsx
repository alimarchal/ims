import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowUpRight, BookOpen, FileText } from 'lucide-react';
import { PrintMenu } from '@/components/print';
import { Button, Card, SegmentedControl, Select } from '@/components/ui';
import { DateInput } from '@/components/form';
import { Kpis } from '@/components/reporting/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Preset = 'month' | 'last_month' | 'quarter' | 'fiscal_year' | 'custom';
interface Share { code: string; account: string; amount: string; share: number }
interface Data {
    period: { from: string; to: string; preset: Preset };
    profit: { income: string; expense: string; net: string; margin: number | null };
    money: { cash: string; bank: string; cash_in: string; cash_out: string };
    expenses: Share[]; income: Share[];
    trend: { month: string; income: string; expense: string; net: string }[];
    branches: { id: string; name: string; income: string; expense: string; net: string; margin: number | null }[];
    ageing: Record<string, string>;
    fees: { billed: string; collected: string; outstanding: string; overdue: string; efficiency: number | null };
}
interface Props {
    data: Data; selection: string; branches: { id: string; name: string; code: string }[]; can_consolidate: boolean;
    statements: string[]; analysis: { key: string; title: { en: string; ur: string }; description: { en: string; ur: string } }[];
}

const AGEING = ['not_due', 'days_1_30', 'days_31_60', 'days_61_90', 'over_90'] as const;

export default function BusinessPage({ data, selection, branches, can_consolidate, statements, analysis }: Props) {
    const { t, pick } = useT();
    const [custom, setCustom] = useState({ from: data.period.from, to: data.period.to });
    const params = (next: Record<string, string>) => ({ preset: data.period.preset, branch: selection, ...(data.period.preset === 'custom' ? { from: data.period.from, to: data.period.to } : {}), ...next });
    const go = (next: Record<string, string>) => router.get('/reporting/business', params(next), { preserveScroll: true });
    const qs = new URLSearchParams(params({})).toString();
    const period = `from=${data.period.from}&to=${data.period.to}`;
    const branchQs = `branch=${selection}`;
    const net = Number(data.profit.net);

    return (
        <AppLayout title={t('reporting.biz.title')} subtitle={t('reporting.biz.sub', { from: formatDate(data.period.from), to: formatDate(data.period.to) })}
            actions={<PrintMenu url={`/reporting/business/pdf?${qs}`} title={t('reporting.biz.title')} thermal={false} color={false} variant="primary" />}>
            <div className="mb-4 flex flex-wrap items-end gap-3">
                <div className="max-w-full overflow-x-auto [scrollbar-width:none]">
                    <SegmentedControl<Preset> label={t('reporting.biz.period')} value={data.period.preset} onChange={(v) => (v === 'custom' ? go({ preset: v, ...custom }) : go({ preset: v }))} className="whitespace-nowrap"
                        options={(['month', 'last_month', 'quarter', 'fiscal_year', 'custom'] as Preset[]).map((p) => ({ value: p, label: t(`reporting.biz.p.${p}` as MessageKey) }))} />
                </div>
                {data.period.preset === 'custom' ? (
                    <div className="flex items-end gap-2">
                        <DateInput label={t('reporting.biz.from')} value={custom.from} onChange={(v) => setCustom({ ...custom, from: v })} />
                        <DateInput label={t('reporting.biz.to')} value={custom.to} onChange={(v) => setCustom({ ...custom, to: v })} />
                        <Button variant="secondary" onClick={() => go({ preset: 'custom', ...custom })}>{t('reporting.apply')}</Button>
                    </div>
                ) : null}
                {branches.length > 1 || can_consolidate ? (
                    <div className="w-full sm:ms-auto sm:w-56"><Select label={t('reporting.branch')} value={selection} onChange={(e) => go({ branch: e.target.value })}
                        options={[...(can_consolidate ? [{ value: 'all', label: t('reporting.biz.allBranches') }] : []), ...branches.map((b) => ({ value: b.id, label: b.name }))]} /></div>
                ) : null}
            </div>

            <Kpis items={[
                { label: t('reporting.biz.k.income'), value: formatMoney(data.profit.income) },
                { label: t('reporting.biz.k.expense'), value: formatMoney(data.profit.expense) },
                { label: t('reporting.biz.k.net'), value: <>{formatMoney(data.profit.net)}{data.profit.margin !== null ? <span className="ms-1.5 text-[12px] font-normal text-ink-3">{data.profit.margin}%</span> : null}</>, tone: net < 0 ? 'danger' : 'success' },
                { label: t('reporting.biz.k.cashBank'), value: formatMoney(Number(data.money.cash) + Number(data.money.bank)) },
                { label: t('reporting.biz.k.collected'), value: data.fees.efficiency === null ? '—' : `${data.fees.efficiency}%`, tone: (data.fees.efficiency ?? 100) < 80 ? 'warning' : undefined },
            ]} />

            <div className="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
                <Card className="xl:col-span-2">
                    <h2 className="mb-1 text-[15px] font-semibold">{t('reporting.biz.trend')}</h2>
                    <TrendChart trend={data.trend} />
                </Card>
                <Card>
                    <h2 className="mb-3 text-[15px] font-semibold">{t('reporting.biz.whereMoneyGoes')}</h2>
                    <ShareBars rows={data.expenses} empty={t('reporting.biz.noExpenses')} />
                </Card>
            </div>

            <div className="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-3">
                <Card>
                    <h2 className="mb-3 text-[15px] font-semibold">{t('reporting.biz.fees')}</h2>
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-[13px]">
                        <dt className="text-ink-3">{t('reporting.biz.f.billed')}</dt><dd className="text-end tabular-nums">{formatMoney(data.fees.billed)}</dd>
                        <dt className="text-ink-3">{t('reporting.biz.f.collected')}</dt><dd className="text-end tabular-nums">{formatMoney(data.fees.collected)}</dd>
                        <dt className="text-ink-3">{t('reporting.biz.f.outstanding')}</dt><dd className="text-end tabular-nums">{formatMoney(data.fees.outstanding)}</dd>
                        <dt className="text-ink-3">{t('reporting.biz.f.overdue')}</dt><dd className="text-end font-medium tabular-nums text-danger">{formatMoney(data.fees.overdue)}</dd>
                    </dl>
                    <Meter value={data.fees.efficiency ?? 0} label={t('reporting.biz.k.collected')} />
                </Card>
                <Card>
                    <h2 className="mb-3 flex items-baseline justify-between gap-2 text-[15px] font-semibold">{t('reporting.biz.ageing')}<span className="text-[13px] font-medium tabular-nums text-ink-2">{formatMoney(data.ageing.total ?? '0')}</span></h2>
                    <ul className="flex flex-col gap-1.5 text-[13px]">
                        {AGEING.map((k) => {
                            const v = Number(data.ageing[k] ?? 0);
                            const max = Math.max(1, ...AGEING.map((x) => Number(data.ageing[x] ?? 0)));
                            return (
                                <li key={k} className="grid grid-cols-[7.5rem_1fr_auto] items-center gap-2" title={formatMoney(v)}>
                                    <span className="text-ink-3">{t(`reporting.biz.age.${k}` as MessageKey)}</span>
                                    <span className="h-2 rounded-full bg-active"><span className={cn('block h-2 rounded-full', k === 'over_90' ? 'bg-danger' : k === 'not_due' ? 'bg-ink-3' : 'bg-warning')} style={{ width: `${(100 * v) / max}%` }} /></span>
                                    <span className="tabular-nums">{formatMoney(v)}</span>
                                </li>
                            );
                        })}
                        {Number(data.ageing.unapplied ?? 0) !== 0 ? (
                            <li className="mt-1 flex justify-between border-t border-line pt-1.5"><span className="text-ink-3">{t('accounting.totals.unapplied')}</span><span className="tabular-nums">{formatMoney(data.ageing.unapplied!)}</span></li>
                        ) : null}
                    </ul>
                </Card>
                <Card>
                    <h2 className="mb-3 text-[15px] font-semibold">{t('reporting.biz.income')}</h2>
                    <ShareBars rows={data.income} empty="—" />
                </Card>
            </div>

            {data.branches.length ? (
                <Card flush className="mt-4 overflow-x-auto">
                    <h2 className="px-4 pt-4 pb-2 text-[15px] font-semibold">{t('reporting.biz.branches')}</h2>
                    <table className="w-full text-[13px]">
                        <thead className="text-[12px] text-ink-3"><tr className="border-b border-line">
                            <th className="px-4 py-2 text-start font-medium">{t('reporting.branch')}</th>
                            <th className="px-3 py-2 text-end font-medium">{t('reporting.biz.k.income')}</th>
                            <th className="px-3 py-2 text-end font-medium">{t('reporting.biz.k.expense')}</th>
                            <th className="px-3 py-2 text-end font-medium">{t('reporting.biz.k.net')}</th>
                            <th className="px-4 py-2 text-end font-medium">{t('reporting.biz.margin')}</th>
                        </tr></thead>
                        <tbody>{data.branches.map((b) => (
                            <tr key={b.id} className="border-b border-line/70 last:border-0">
                                <td className="px-4 py-2 font-medium">{b.name}</td>
                                <td className="px-3 py-2 text-end tabular-nums">{formatMoney(b.income)}</td>
                                <td className="px-3 py-2 text-end tabular-nums">{formatMoney(b.expense)}</td>
                                <td className={cn('px-3 py-2 text-end font-medium tabular-nums', Number(b.net) < 0 && 'text-danger')}>{formatMoney(b.net)}</td>
                                <td className="px-4 py-2 text-end tabular-nums">{b.margin === null ? '—' : `${b.margin}%`}</td>
                            </tr>
                        ))}</tbody>
                    </table>
                </Card>
            ) : null}

            <div className="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-3">
                {statements.length ? (
                    <Card>
                        <h2 className="mb-2 flex items-center gap-2 text-[15px] font-semibold"><BookOpen className="size-4 text-ink-3" aria-hidden />{t('reporting.biz.statements')}</h2>
                        <ul className="divide-y divide-line text-[13px]">
                            {statements.map((s) => (
                                <li key={s} className="flex items-center gap-2 py-1.5">
                                    <Link href={`/accounting/reports/${s}?${period}&${branchQs}`} className="flex-1 hover:underline">{t(`reporting.biz.st.${s}` as MessageKey)}</Link>
                                    <a href={`/accounting/reports/${s}/export.pdf?${period}&${branchQs}`} target="_blank" rel="noreferrer" className="text-[12px] text-accent hover:underline">PDF</a>
                                    <a href={`/accounting/reports/${s}/export.csv?${period}&${branchQs}`} className="text-[12px] text-accent hover:underline">CSV</a>
                                </li>
                            ))}
                        </ul>
                    </Card>
                ) : null}
                <Card className={statements.length ? 'lg:col-span-2' : 'lg:col-span-3'}>
                    <h2 className="mb-2 flex items-center gap-2 text-[15px] font-semibold"><FileText className="size-4 text-ink-3" aria-hidden />{t('reporting.biz.analysis')}</h2>
                    <ul className="grid gap-x-6 sm:grid-cols-2">
                        {analysis.map((r) => (
                            <li key={r.key} className="border-b border-line py-2 last:border-0">
                                <Link href={`/reports/${r.key}?filter[from]=${data.period.from}&filter[to]=${data.period.to}`} className="group flex items-start gap-1 text-[13px] font-medium hover:underline">
                                    {pick(r.title)}<ArrowUpRight className="mt-0.5 size-3.5 text-ink-3 group-hover:text-accent" aria-hidden />
                                </Link>
                                <p className="text-[12px] text-ink-3">{pick(r.description)}</p>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>

        </AppLayout>
    );
}

/** Grouped bars, one axis: income (accent) vs expenses (neutral) per month; native tooltip per bar group. */
function TrendChart({ trend }: { trend: Data['trend'] }) {
    const { t } = useT();
    const max = Math.max(1, ...trend.flatMap((m) => [Number(m.income), Number(m.expense)]));
    const month = (ym: string) => new Date(`${ym}-01T00:00:00`).toLocaleDateString(undefined, { month: 'short' });
    return (
        <figure>
            <div className="mb-3 flex gap-4 text-[12px] text-ink-2" aria-hidden>
                <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm bg-accent" />{t('reporting.biz.k.income')}</span>
                <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm bg-ink-3/60" />{t('reporting.biz.k.expense')}</span>
            </div>
            <div className="flex h-44 items-end gap-3 border-b border-line" role="img" aria-label={t('reporting.biz.trend')}>
                {trend.map((m) => (
                    <div key={m.month} className="flex h-full flex-1 flex-col justify-end" title={`${month(m.month)} · ${t('reporting.biz.k.income')} ${formatMoney(m.income)} · ${t('reporting.biz.k.expense')} ${formatMoney(m.expense)} · ${t('reporting.biz.k.net')} ${formatMoney(m.net)}`}>
                        <div className="flex h-full items-end justify-center gap-0.5">
                            <span className="w-1/3 max-w-7 rounded-t bg-accent" style={{ height: `${(100 * Number(m.income)) / max}%` }} />
                            <span className="w-1/3 max-w-7 rounded-t bg-ink-3/60" style={{ height: `${(100 * Number(m.expense)) / max}%` }} />
                        </div>
                    </div>
                ))}
            </div>
            <div className="mt-1 flex gap-3 text-[12px] text-ink-3">
                {trend.map((m) => (
                    <div key={m.month} className="flex-1 text-center">
                        <span className="block">{month(m.month)}</span>
                        <span className={cn('block tabular-nums', Number(m.net) < 0 ? 'text-danger' : 'text-ink-2')}>{formatMoney(m.net)}</span>
                    </div>
                ))}
            </div>
            <figcaption className="sr-only">
                <table><tbody>{trend.map((m) => <tr key={m.month}><th>{m.month}</th><td>{m.income}</td><td>{m.expense}</td><td>{m.net}</td></tr>)}</tbody></table>
            </figcaption>
        </figure>
    );
}

function ShareBars({ rows, empty }: { rows: Share[]; empty: string }) {
    if (rows.length === 0) return <p className="text-[13px] text-ink-3">{empty}</p>;
    return (
        <ul className="flex flex-col gap-2 text-[13px]">
            {rows.map((r) => (
                <li key={`${r.code}${r.account}`} title={`${r.code} ${r.account}`}>
                    <div className="flex justify-between gap-2"><span className="truncate">{r.account}</span><span className="shrink-0 tabular-nums">{formatMoney(r.amount)} <span className="text-[12px] text-ink-3">{r.share}%</span></span></div>
                    <span className="mt-1 block h-1.5 rounded-full bg-active"><span className="block h-1.5 rounded-full bg-accent" style={{ width: `${Math.min(100, r.share)}%` }} /></span>
                </li>
            ))}
        </ul>
    );
}

function Meter({ value, label }: { value: number; label: string }) {
    return (
        <div className="mt-4" role="meter" aria-valuenow={value} aria-valuemin={0} aria-valuemax={100} aria-label={label}>
            <div className="flex justify-between text-[12px] text-ink-3"><span>{label}</span><span className="font-medium text-ink">{value}%</span></div>
            <span className="mt-1 block h-2 rounded-full bg-active"><span className={cn('block h-2 rounded-full', value >= 90 ? 'bg-success' : value >= 75 ? 'bg-warning' : 'bg-danger')} style={{ width: `${Math.min(100, value)}%` }} /></span>
        </div>
    );
}
