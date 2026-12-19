import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';

export interface Crumb {
    label: string;
    href?: string;
}

/**
 * `Students / Ali Raza / Edit`. Last crumb = current page. Hidden in print.
 * `min` = fewest crumbs worth showing (in-page: 2; header bar: 1). `className` for placement.
 */
export function Breadcrumbs({ crumbs, min = 2, className }: { crumbs: ReadonlyArray<Crumb>; min?: number; className?: string }) {
    if (crumbs.length < min) return null;
    return (
        <nav aria-label={t('shell.breadcrumb')} className={cn('no-print mb-1 min-w-0', className)} data-testid="breadcrumb">
            <ol className="flex min-w-0 items-center gap-1 text-[13px] text-ink-3">
                {crumbs.map((c, i) => {
                    const last = i === crumbs.length - 1;
                    return (
                        <li key={`${i}-${c.label}`} className={cn('inline-flex min-w-0 items-center gap-1', last ? 'shrink' : 'shrink-0 max-lg:[&:not(:nth-last-child(2))]:hidden')}>
                            {i > 0 ? <ChevronRight className="size-3.5 shrink-0 opacity-60 rtl:rotate-180" aria-hidden /> : null}
                            {c.href && !last ? (
                                <Link href={c.href} className="truncate rounded hover:text-ink">{c.label}</Link>
                            ) : (
                                <span aria-current={last ? 'page' : undefined} className={cn('truncate', last && 'font-medium text-ink')}>{c.label}</span>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
