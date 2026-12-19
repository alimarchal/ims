import { ArrowDownLeft, ArrowLeftRight, ArrowUpRight, Banknote, Landmark, NotebookPen, Receipt, TrendingDown, TrendingUp, Wallet } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { Badge, Card, CardHeader, EmptyState, LinkButton, Stat } from '@/components/ui';
import { Amount, ScopePicker, scopeName, voucherLabel, type Can, type ScopeProps, type VoucherRow } from '@/components/accounting/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Kpis { cash: string; bank: string; receivable: string; income: string; expense: string; net: string }
interface Props extends ScopeProps {
    kpis: Kpis;
    trend: { month: string; income: string; expense: string }[];
    comparison: (Kpis & { branch: string; code: string })[];
    recent: VoucherRow[];
    can: Can;
}

export default function AccountingHome({ kpis, trend, comparison, recent, can, ...scope }: Props) {
    const { t, locale } = useT();
    const q = scope.selection ? `?branch=${scope.selection}` : '';
    const max = Math.max(1, ...trend.flatMap((m) => [Number(m.income), Number(m.expense)]));
    const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString(locale === 'ur' ? 'ur-PK' : 'en-GB', { month: 'short' });

    return (
        <AppLayout title={t('accounting.title')} subtitle={scopeName(t, scope) || t('accounting.subtitle')} wide actions={<ScopePicker scope={scope} path="/accounting" />}>
            {can.entries || can.journal ? (
                <div className="mb-5 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap" data-testid="quick-actions">
                    {can.entries ? <LinkButton href="/accounting/money-in/create" variant="primary" icon={<ArrowDownLeft className="size-4" aria-hidden />}>{t('accounting.moneyIn')}</LinkButton> : null}
                    {can.entries ? <LinkButton href="/accounting/money-out/create" variant="tinted" icon={<ArrowUpRight className="size-4" aria-hidden />}>{t('accounting.moneyOut')}</LinkButton> : null}
                    {can.entries ? <LinkButton href="/accounting/transfers/create" icon={<ArrowLeftRight className="size-4" aria-hidden />}>{t('accounting.transfer')}</LinkButton> : null}
                    {can.journal ? <LinkButton href="/accounting/journals/create" variant="ghost" icon={<NotebookPen className="size-4" aria-hidden />}>{t('accounting.journal')}</LinkButton> : null}
                </div>
            ) : null}

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3" data-testid="kpis">
                <Stat label={t('accounting.kpi.cash')} value={<Amount value={kpis.cash} decimals={0} className="max-sm:text-[19px]" />} icon={<Banknote className="size-5" aria-hidden />} href={can.reports ? `/accounting/reports/cash-book${q}` : undefined} />
                <Stat label={t('accounting.kpi.bank')} value={<Amount value={kpis.bank} decimals={0} className="max-sm:text-[19px]" />} icon={<Landmark className="size-5" aria-hidden />} tone="info" href={can.reports ? `/accounting/reports/bank-book${q}` : undefined} />
                <Stat label={t('accounting.kpi.receivable')} value={<Amount value={kpis.receivable} decimals={0} className="max-sm:text-[19px]" />} icon={<Receipt className="size-5" aria-hidden />} tone="warning" href={can.reports ? `/accounting/reports/receivables${q}` : undefined} />
                <Stat label={t('accounting.kpi.income')} value={<Amount value={kpis.income} decimals={0} className="max-sm:text-[19px]" />} icon={<TrendingUp className="size-5" aria-hidden />} tone="success" />
                <Stat label={t('accounting.kpi.expense')} value={<Amount value={kpis.expense} decimals={0} className="max-sm:text-[19px]" />} icon={<TrendingDown className="size-5" aria-hidden />} tone="danger" />
                <Stat label={t('accounting.kpi.net')} value={<Amount value={kpis.net} decimals={0} className="max-sm:text-[19px]" />} icon={<Wallet className="size-5" aria-hidden />} tone={Number(kpis.net) >= 0 ? 'success' : 'danger'} href={can.reports ? `/accounting/reports/income-statement${q}` : undefined} />
            </div>

            <div className="mt-5 grid gap-5 lg:grid-cols-5">
                <Card className="min-w-0 lg:col-span-3">
                    <CardHeader title={t('accounting.trend')} />
                    <div className="mt-4 flex h-44 items-end gap-3" role="img" aria-label={t('accounting.trend')}>
                        {trend.map((m) => (
                            <div key={m.month} className="flex flex-1 flex-col items-center gap-1">
                                <div className="flex h-36 w-full items-end justify-center gap-1">
                                    <div className="w-1/3 max-w-5 rounded-t bg-success/80" style={{ height: `${(Number(m.income) / max) * 100}%` }} title={`${t('accounting.income')}: ${formatMoney(m.income)}`} />
                                    <div className="w-1/3 max-w-5 rounded-t bg-danger/70" style={{ height: `${(Number(m.expense) / max) * 100}%` }} title={`${t('accounting.expense')}: ${formatMoney(m.expense)}`} />
                                </div>
                                <span className="text-[11px] text-ink-3">{monthLabel(m.month)}</span>
                            </div>
                        ))}
                    </div>
                    <div className="mt-3 flex gap-4 text-[12px] text-ink-3">
                        <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm bg-success/80" />{t('accounting.income')}</span>
                        <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm bg-danger/70" />{t('accounting.expense')}</span>
                    </div>
                </Card>

                <Card flush className="min-w-0 lg:col-span-2">
                    <div className="p-5 pb-2 sm:p-6 sm:pb-2"><CardHeader title={t('accounting.recent')} actions={<Link href={`/accounting/vouchers${q}`} className="text-[13px] font-medium text-accent">{t('accounting.viewAll')}</Link>} /></div>
                    {recent.length === 0 ? <EmptyState title={t('accounting.vouchers.empty')} compact /> : (
                        <ul className="divide-y divide-line" data-testid="recent">
                            {recent.map((v) => (
                                <li key={v.number}>
                                    <Link href={`/accounting/vouchers/${v.number}`} className="flex items-center gap-3 px-5 py-2.5 hover:bg-hover sm:px-6">
                                        <div className="min-w-0 flex-1">
                                            <div className="truncate text-[13px] font-medium text-ink">{v.description}</div>
                                            <div className="flex items-center gap-2 text-[12px] text-ink-3"><span className="ltr-iso" dir="ltr">{v.number}</span>·<span>{formatDate(v.date)}</span></div>
                                        </div>
                                        <div className="text-end">
                                            <Amount value={v.amount} strong />
                                            <div><Badge tone={v.origin === 'fees' ? 'info' : 'neutral'}>{voucherLabel(t, v)}</Badge></div>
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            {comparison.length > 1 ? (
                <Card flush className="mt-5 overflow-hidden" data-testid="comparison">
                    <div className="p-5 pb-3 sm:p-6 sm:pb-3"><CardHeader title={t('accounting.comparison')} /></div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-[13px]">
                            <thead className="bg-surface-2 text-ink-3">
                                <tr>
                                    <th className="px-5 py-2 text-start font-medium sm:px-6">{t('accounting.col.branch')}</th>
                                    {(['cash', 'bank', 'receivable', 'income', 'expense', 'net'] as const).map((k) => <th key={k} className="px-3 py-2 text-end font-medium">{t(`accounting.kpi.${k}`)}</th>)}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {comparison.map((c) => (
                                    <tr key={c.code}>
                                        <td className="px-5 py-2.5 font-medium text-ink sm:px-6">{c.branch}</td>
                                        {(['cash', 'bank', 'receivable', 'income', 'expense', 'net'] as const).map((k) => <td key={k} className="px-3 py-2.5 text-end"><Amount value={c[k]} /></td>)}
                                    </tr>
                                ))}
                                <tr className="bg-surface-2 font-semibold">
                                    <td className="px-5 py-2.5 sm:px-6">{t('accounting.total')}</td>
                                    {(['cash', 'bank', 'receivable', 'income', 'expense', 'net'] as const).map((k) => <td key={k} className="px-3 py-2.5 text-end"><Amount value={kpis[k]} strong /></td>)}
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Card>
            ) : null}
        </AppLayout>
    );
}
