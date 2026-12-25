import { usePermission } from '@/lib/permissions';
import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { Card, CardHeader } from '@/components/ui';
import { cn } from '@/lib/cn';

/** The link of a card, or none when it is a report this user may not open. */
export function useReportHref(href?: string): string | undefined {
    const { can } = usePermission();
    if (!href?.startsWith('/reports/')) return href;
    return can('reports.view') && (!href.startsWith('/reports/branch-comparison') || can('reports.branch_comparison')) ? href : undefined;
}

/** Card with a title, optional drill-down link and a body for a chart or list. */
export function ChartCard({ title, description, href: wanted, hrefLabel, actions, className, children }: { title: string; description?: string; href?: string; hrefLabel?: string; actions?: ReactNode; className?: string; children: ReactNode }) {
    const href = useReportHref(wanted);
    return (
        <Card className={cn('min-w-0', className)}>
            <CardHeader
                title={title}
                description={description}
                actions={
                    <>
                        {actions}
                        {href ? (
                            <Link href={href} aria-label={hrefLabel ?? title} className="grid size-9 place-items-center rounded-full text-ink-3 transition hover:bg-hover hover:text-accent lg:size-8">
                                <ArrowUpRight className="size-4 rtl:-scale-x-100" aria-hidden />
                            </Link>
                        ) : null}
                    </>
                }
            />
            {children}
        </Card>
    );
}
