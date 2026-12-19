import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { t } from '@/lib/i18n';

export interface Crumb {
    label: string;
    href?: string;
}

/** `Students / Ali Raza / Edit`. Last crumb = current page. Hidden in print and when there is only one level. */
export function Breadcrumbs({ crumbs }: { crumbs: ReadonlyArray<Crumb> }) {
    if (crumbs.length < 2) return null;
    return (
        <nav aria-label={t('shell.breadcrumb')} className="no-print mb-1" data-testid="breadcrumb">
            <ol className="flex flex-wrap items-center gap-1 text-[13px] text-ink-3">
                {crumbs.map((c, i) => (
                    <li key={`${i}-${c.label}`} className="inline-flex items-center gap-1">
                        {i > 0 ? <ChevronRight className="size-3.5 opacity-60 rtl:rotate-180" aria-hidden /> : null}
                        {c.href && i < crumbs.length - 1 ? (
                            <Link href={c.href} className="rounded hover:text-ink">{c.label}</Link>
                        ) : (
                            <span aria-current={i === crumbs.length - 1 ? 'page' : undefined}>{c.label}</span>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
