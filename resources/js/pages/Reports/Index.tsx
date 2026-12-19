import { Link } from '@inertiajs/react';
import { Card, EmptyState } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { iconFor } from '@/lib/icons';
import type { I18nLabel } from '@/types/core';

interface ReportItem { key: string; title: I18nLabel; description: I18nLabel; icon: string }

export default function ReportsIndex({ reports }: { reports: ReportItem[] }) {
    const { t, pick } = useT();
    return (
        <AppLayout title={t('reports.title')} subtitle={t('reports.subtitle')}>
            {reports.length === 0 ? (
                <EmptyState title={t('reports.none')} />
            ) : (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="report-list">
                    {reports.map((r) => {
                        const Icon = iconFor(r.icon);
                        return (
                            <Link key={r.key} href={`/reports/${r.key}`} className="block">
                                <Card interactive className="flex h-full items-start gap-3">
                                    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent"><Icon className="size-5" aria-hidden /></span>
                                    <span className="min-w-0">
                                        <span className="block text-[15px] font-semibold text-ink">{pick(r.title)}</span>
                                        <span className="mt-0.5 block text-[13px] text-ink-3">{pick(r.description)}</span>
                                    </span>
                                </Card>
                            </Link>
                        );
                    })}
                </div>
            )}
        </AppLayout>
    );
}
