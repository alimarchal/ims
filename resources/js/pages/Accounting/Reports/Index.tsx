import { Link } from '@inertiajs/react';
import { ChevronRight, FileSpreadsheet } from 'lucide-react';
import { Card } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

export default function ReportsIndex({ reports }: { reports: string[] }) {
    const { t } = useT();
    return (
        <AppLayout title={t('accounting.reports')} subtitle={t('accounting.reports.subtitle')}>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="report-list">
                {reports.map((r) => (
                    <Link key={r} href={`/accounting/reports/${r}`}>
                        <Card interactive className="flex h-full items-center gap-3">
                            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-accent/10 text-accent"><FileSpreadsheet className="size-5" aria-hidden /></span>
                            <span className="min-w-0 flex-1">
                                <span className="block font-semibold text-ink">{t(`accounting.report.${r}` as MessageKey)}</span>
                                <span className="block text-[13px] text-ink-3">{t(`accounting.reportHint.${r}` as MessageKey)}</span>
                            </span>
                            <ChevronRight className="size-4 text-ink-3 rtl:rotate-180" aria-hidden />
                        </Card>
                    </Link>
                ))}
            </div>
        </AppLayout>
    );
}
