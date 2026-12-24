import { useMemo, useState } from 'react';
import { BookOpen, Landmark, ListOrdered, Printer, Scale, TrendingUp, Users, Wallet, type LucideIcon } from 'lucide-react';
import { Button, Card, LinkButton, SegmentedControl } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

const ICON: Record<string, LucideIcon> = { 'trial-balance': Scale, 'income-statement': TrendingUp, 'balance-sheet': Landmark, 'cash-book': Wallet, 'bank-book': Landmark, 'general-ledger': ListOrdered, receivables: Users };
const STATEMENTS = ['income-statement', 'balance-sheet', 'trial-balance'];
type Preset = 'month' | 'last' | 'year';

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
/** `fiscal` = first month of the institute's financial year (setting, July by default). */
function range(p: Preset, fiscal: number): { from: string; to: string } {
    const n = new Date();
    if (p === 'last') return { from: iso(new Date(n.getFullYear(), n.getMonth() - 1, 1)), to: iso(new Date(n.getFullYear(), n.getMonth(), 0)) };
    if (p === 'year') return { from: iso(new Date(n.getMonth() + 1 >= fiscal ? n.getFullYear() : n.getFullYear() - 1, fiscal - 1, 1)), to: iso(n) };
    return { from: iso(new Date(n.getFullYear(), n.getMonth(), 1)), to: iso(n) };
}

export default function ReportsIndex({ reports, fiscal_start }: { reports: string[]; fiscal_start: number }) {
    const { t } = useT();
    const [preset, setPreset] = useState<Preset>('month');
    const [pdf, setPdf] = useState<string | null>(null);
    const period = useMemo(() => range(preset, fiscal_start), [preset, fiscal_start]);
    const qs = `filter[from]=${period.from}&filter[to]=${period.to}`;
    const groups = [
        { key: 'statements', hint: 'statementsHint', items: STATEMENTS.filter((r) => reports.includes(r)) },
        { key: 'books', hint: 'booksHint', items: reports.filter((r) => !STATEMENTS.includes(r)) },
    ];

    return (
        <AppLayout title={t('accounting.reports')} subtitle={t('accounting.reports.subtitle')}>
            <Card flush className="mb-6 flex flex-wrap items-center gap-3 px-4 py-4 sm:px-6">
                <SegmentedControl<Preset> label={t('accounting.reports.period')} value={preset} onChange={setPreset}
                    options={[{ value: 'month', label: t('accounting.reports.thisMonth') }, { value: 'last', label: t('accounting.reports.lastMonth') }, { value: 'year', label: t('accounting.reports.fiscal') }]} />
                <span className="text-[13.5px] text-ink-2">{t('accounting.period', { from: formatDate(period.from), to: formatDate(period.to) })}</span>
            </Card>
            <div className="grid gap-8" data-testid="report-list">
                {groups.map((g) => (
                    <section key={g.key} aria-label={t(`accounting.reports.${g.key}` as MessageKey)}>
                        <h2 className="text-[17px] font-semibold text-ink">{t(`accounting.reports.${g.key}` as MessageKey)}</h2>
                        <p className="mb-3 text-[13px] text-ink-3">{t(`accounting.reports.${g.hint}` as MessageKey)}</p>
                        <div className={g.key === 'statements' ? 'grid gap-4 md:grid-cols-2 xl:grid-cols-3' : 'grid gap-4 md:grid-cols-2 xl:grid-cols-4'}>
                            {g.items.map((r) => {
                                const Icon = ICON[r] ?? BookOpen;
                                const name = t(`accounting.report.${r}` as MessageKey);
                                return (
                                    <Card key={r} className="flex h-full flex-col gap-4">
                                        <div className="flex items-start gap-3">
                                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent"><Icon className="size-5" aria-hidden /></span>
                                            <div className="min-w-0">
                                                <h3 className="text-[15.5px] font-semibold text-ink">{name}</h3>
                                                <p className="text-[13px] text-ink-3">{t(`accounting.reportHint.${r}` as MessageKey)}</p>
                                            </div>
                                        </div>
                                        <div className="mt-auto flex gap-2">
                                            <LinkButton href={`/accounting/reports/${r}?${qs}`} variant="tinted" className="flex-1" aria-label={`${t('accounting.reports.open')}: ${name}`} data-testid={`open-${r}`}>{t('accounting.reports.open')}</LinkButton>
                                            {r !== 'general-ledger' ? <Button icon={<Printer className="size-4" aria-hidden />} onClick={() => setPdf(`/accounting/reports/${r}/export.pdf?${qs}`)} aria-label={`${t('accounting.reports.print')}: ${name}`}>{t('accounting.reports.print')}</Button> : null}
                                        </div>
                                    </Card>
                                );
                            })}
                        </div>
                    </section>
                ))}
            </div>
            <PdfPreview open={pdf !== null} onClose={() => setPdf(null)} title={t('accounting.reports')} src={pdf} />
        </AppLayout>
    );
}
